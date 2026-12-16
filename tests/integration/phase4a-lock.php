<?php

declare(strict_types=1);

/**
 * Destructive integration test for the Phase 4A transaction mutex.
 * Use only a dedicated disposable database named gisoo_phase4a_test_*.
 * Required environment: PHASE4A_MYSQL_DSN, PHASE4A_MYSQL_USER,
 * PHASE4A_MYSQL_PASSWORD. No credential values are accepted on the command line.
 */

$dsn = getenv('PHASE4A_MYSQL_DSN');
$user = getenv('PHASE4A_MYSQL_USER');
$password = getenv('PHASE4A_MYSQL_PASSWORD');
$destructiveConfirmation = getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE');
if ($destructiveConfirmation !== 'YES') {
    fwrite(STDERR, "Set PHASE4A_TEST_ALLOW_DESTRUCTIVE=YES only for a disposable test database.\n");
    exit(2);
}
if (!is_string($dsn) || !str_starts_with($dsn, 'mysql:') || !is_string($user) || !is_string($password)) {
    fwrite(STDERR, "Set PHASE4A_MYSQL_DSN, PHASE4A_MYSQL_USER, and PHASE4A_MYSQL_PASSWORD in the test environment.\n");
    exit(2);
}
if (!preg_match('/(?:^|;)dbname=(gisoo_phase4a_test_[A-Za-z0-9_]+)(?:;|$)/', $dsn, $match)) {
    fwrite(STDERR, "Refusing to run: DSN database must start with gisoo_phase4a_test_.\n");
    exit(2);
}
if (!function_exists('pcntl_fork') || !function_exists('stream_socket_pair')) {
    fwrite(STDERR, "This integration test requires pcntl and Unix stream socket support.\n");
    exit(2);
}

final class Database
{
    public static ?PDO $testConnection = null;

    public static function connection(): ?PDO
    {
        return self::$testConnection;
    }
}

function config(string $key, mixed $default = null): mixed
{
    return match ($key) {
        'shipping.ahvaz_cost' => 140000,
        'shipping.post_cost' => 230000,
        default => $default,
    };
}

require dirname(__DIR__, 2) . '/src/models/SettingsOrderLock.php';
require dirname(__DIR__, 2) . '/src/models/Setting.php';
require dirname(__DIR__, 2) . '/src/models/Checkout.php';
require dirname(__DIR__, 2) . '/src/sample_data.php';

$readiness = Checkout::cardTransferReady();
if (Checkout::salesEnabled() || $readiness['ready'] !== false || $readiness['card_number'] !== '' || $readiness['card_owner'] !== '') {
    fwrite(STDERR, "Fail-closed checkout gate exposed readiness or card data.\n");
    exit(1);
}

function testPdo(string $dsn, string $user, string $password, string $isolation): PDO
{
    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if (!in_array($isolation, ['READ COMMITTED', 'REPEATABLE READ'], true)) {
        throw new InvalidArgumentException('Unsupported isolation level.');
    }
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL ' . $isolation);
    return $pdo;
}

function ensure(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return array{0:resource,1:resource} */
function socketPair(): array
{
    $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    if (!is_array($pair)) {
        throw new RuntimeException('Could not create a test coordination socket.');
    }
    return $pair;
}

/** Wait for MySQL itself to report the independent worker in LOCK WAIT state. */
function assertWorkerBlocked($parentSocket, PDO $observer): void
{
    $attempt = trim((string) fgets($parentSocket));
    if (preg_match('/^attempting:([0-9]+)$/D', $attempt, $match) !== 1) {
        throw new RuntimeException('Concurrent worker did not report its MySQL connection before lock acquisition.');
    }
    $threadId = (int) $match[1];
    $waitQuery = $observer->prepare(
        'SELECT `requesting`.`trx_state`, `requesting`.`trx_query`, `waits`.`requested_lock_id`
         FROM `information_schema`.`INNODB_LOCK_WAITS` AS `waits`
         JOIN `information_schema`.`INNODB_TRX` AS `requesting`
           ON `requesting`.`trx_id` = `waits`.`requesting_trx_id`
         WHERE `requesting`.`trx_mysql_thread_id` = :thread_id'
    );
    $transactionQuery = $observer->prepare(
        'SELECT `trx_state`, `trx_query`, `trx_wait_started`, `trx_requested_lock_id`
         FROM `information_schema`.`INNODB_TRX` WHERE `trx_mysql_thread_id` = :thread_id'
    );
    $lastObserved = 'not registered';
    $deadline = microtime(true) + 30.0;
    do {
        // MySQL 5.7 caches these INFORMATION_SCHEMA views for roughly 100 ms.
        // Polling faster can repeatedly observe stale thread IDs from the prior race.
        usleep(250000);
        $waitQuery->execute([':thread_id' => $threadId]);
        $wait = $waitQuery->fetch();
        if (is_array($wait)) {
            return;
        }
        $transactionQuery->execute([':thread_id' => $threadId]);
        $transaction = $transactionQuery->fetch();
        $state = is_array($transaction) ? (string) $transaction['trx_state'] : false;
        $lastObserved = is_array($transaction)
            ? $state . '; query=' . (string) ($transaction['trx_query'] ?? '')
                . '; wait_started=' . (string) ($transaction['trx_wait_started'] ?? '')
                . '; lock_id=' . (string) ($transaction['trx_requested_lock_id'] ?? '')
            : 'transaction not registered';
        if ($state === 'LOCK WAIT') {
            return;
        }
        if ($state === false) {
            // A PHP worker can signal immediately before its first InnoDB statement; poll
            // until MySQL registers it rather than treating that scheduling gap as failure.
            $read = [$parentSocket];
            $write = null;
            $except = null;
            $completed = stream_select($read, $write, $except, 0, 0);
            if ($completed === 1) {
                $result = trim((string) fgets($parentSocket));
                throw new RuntimeException('Worker completed before MySQL showed a lock wait: ' . $result);
            }
        }
    } while (microtime(true) < $deadline);
    $process = $observer->prepare(
        'SELECT `COMMAND`, `STATE`, `INFO` FROM `information_schema`.`PROCESSLIST` WHERE `ID` = :thread_id'
    );
    $process->execute([':thread_id' => $threadId]);
    $processRow = $process->fetch();
    $allTransactions = $observer->query(
        'SELECT `trx_mysql_thread_id`, `trx_state`, `trx_query` FROM `information_schema`.`INNODB_TRX`'
    )->fetchAll();
    $lockWaits = $observer->query(
        'SELECT `requesting`.`trx_mysql_thread_id` AS `requesting_thread`,
                `blocking`.`trx_mysql_thread_id` AS `blocking_thread`,
                `requested`.`lock_table`, `requested`.`lock_index`
         FROM `information_schema`.`INNODB_LOCK_WAITS` AS `waits`
         JOIN `information_schema`.`INNODB_TRX` AS `requesting`
           ON `requesting`.`trx_id` = `waits`.`requesting_trx_id`
         JOIN `information_schema`.`INNODB_TRX` AS `blocking`
           ON `blocking`.`trx_id` = `waits`.`blocking_trx_id`
         JOIN `information_schema`.`INNODB_LOCKS` AS `requested`
           ON `requested`.`lock_id` = `waits`.`requested_lock_id`'
    )->fetchAll();
    $diagnostics = 'process=' . json_encode($processRow, JSON_UNESCAPED_SLASHES)
        . '; all_trx=' . json_encode($allTransactions, JSON_UNESCAPED_SLASHES)
        . '; waits=' . json_encode($lockWaits, JSON_UNESCAPED_SLASHES);
    throw new RuntimeException('MySQL did not report worker thread ' . $threadId . ' waiting on the sentinel lock; last observation: ' . $lastObserved . '; ' . $diagnostics);
}

function childWrite($socket, string $message): never
{
    @fwrite($socket, $message . "\n");
    fflush($socket);
    fclose($socket);
    exit(0);
}

function parentReadWorker($socket, int $pid): string
{
    $line = fgets($socket);
    fclose($socket);
    pcntl_waitpid($pid, $status);
    ensure(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0, 'Concurrent worker failed.');
    ensure(is_string($line), 'Concurrent worker returned no result.');
    return trim($line);
}

function resetTables(PDO $pdo): void
{
    $pdo->exec('DROP TABLE IF EXISTS `orders`');
    $pdo->exec('DROP TABLE IF EXISTS `settings`');
    $pdo->exec(
        'CREATE TABLE `settings` (
            `key` VARCHAR(120) NOT NULL,
            `value_json` JSON NOT NULL,
            PRIMARY KEY (`key`)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $pdo->exec(
        "CREATE TABLE `orders` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `payment_method` ENUM('zarinpal','card_transfer') NULL,
            PRIMARY KEY (`id`)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

function testOrderFirstThenCardGuard(string $dsn, string $user, string $password, string $isolation): void
{
    // Fork before opening either PDO connection so the two workers never share a socket.
    [$parentSocket, $childSocket] = socketPair();
    $pid = pcntl_fork();
    if ($pid === -1) {
        throw new RuntimeException('Could not fork concurrent connection worker.');
    }
    if ($pid === 0) {
        fclose($parentSocket);
        try {
            $cardChange = testPdo($dsn, $user, $password, $isolation);
            $cardChange->beginTransaction();
            $snapshotCount = (int) $cardChange->query('SELECT COUNT(*) FROM `orders`')->fetchColumn();
            @fwrite($childSocket, "ready\n");
            @fflush($childSocket);
            if (fgets($childSocket) !== "go\n") {
                throw new RuntimeException('Parent did not start the competing transaction.');
            }
            @fwrite($childSocket, "attempting:" . (string) $cardChange->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n");
            @fflush($childSocket);
            SettingsOrderLock::acquire($cardChange);
            $historical = $cardChange->query(
                "SELECT `id` FROM `orders` WHERE `payment_method` = 'card_transfer' ORDER BY `id` ASC LIMIT 1 FOR UPDATE"
            )->fetchColumn();
            $cardChange->commit();
            childWrite($childSocket, 'snapshot=' . $snapshotCount . ';current=' . ($historical === false ? 'none' : (string) $historical));
        } catch (Throwable $exception) {
            @fwrite($childSocket, 'error=' . get_class($exception) . "\n");
            @fflush($childSocket);
            fclose($childSocket);
            exit(1);
        }
    }

    fclose($childSocket);
    ensure(fgets($parentSocket) === "ready\n", 'Card-change worker did not establish its transaction snapshot.');
    $order = testPdo($dsn, $user, $password, $isolation);
    $order->beginTransaction();
    SettingsOrderLock::acquire($order); // hold the committed sentinel row's mutex
    fwrite($parentSocket, "go\n");
    fflush($parentSocket);
    // Observe from a third, non-blocking connection rather than the transaction
    // holding the sentinel; the observer must not reuse the holder's snapshot.
    $observer = testPdo($dsn, $user, $password, $isolation);
    assertWorkerBlocked($parentSocket, $observer);
    unset($observer);
    $order->exec("INSERT INTO `orders` (`payment_method`) VALUES ('card_transfer')");
    $orderId = (string) $order->lastInsertId();
    $order->commit();
    $result = parentReadWorker($parentSocket, $pid);
    ensure($result === 'snapshot=0;current=' . $orderId, $isolation . ': locking/current read missed the committed historical order after a prior RR snapshot.');
    echo $isolation . ': concurrent order -> card guard serialized; locking read saw order ' . $orderId . "\n";
}

function testCardFirstThenOrderGate(string $dsn, string $user, string $password, string $isolation): void
{
    [$parentSocket, $childSocket] = socketPair();
    $pid = pcntl_fork();
    if ($pid === -1) {
        throw new RuntimeException('Could not fork concurrent connection worker.');
    }
    if ($pid === 0) {
        fclose($parentSocket);
        try {
            $order = testPdo($dsn, $user, $password, $isolation);
            $order->beginTransaction();
            // Ensure the independent worker has registered its InnoDB transaction before
            // the parent starts observing lock-wait state.
            $order->query('SELECT COUNT(*) FROM `orders`')->fetchColumn();
            @fwrite($childSocket, "ready\n");
            @fflush($childSocket);
            if (fgets($childSocket) !== "go\n") {
                throw new RuntimeException('Parent did not start the competing transaction.');
            }
            @fwrite($childSocket, "attempting:" . (string) $order->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n");
            @fflush($childSocket);
            SettingsOrderLock::acquire($order);
            if (Checkout::salesEnabled($order)) {
                $order->exec("INSERT INTO `orders` (`payment_method`) VALUES ('card_transfer')");
                throw new RuntimeException('Sales gate unexpectedly allowed an order.');
            }
            $order->commit();
            childWrite($childSocket, 'closed');
        } catch (Throwable $exception) {
            @fwrite($childSocket, 'error=' . get_class($exception) . "\n");
            @fflush($childSocket);
            fclose($childSocket);
            exit(1);
        }
    }

    fclose($childSocket);
    ensure(fgets($parentSocket) === "ready\n", 'Order worker did not begin its independent transaction.');
    $cardChange = testPdo($dsn, $user, $password, $isolation);
    $cardChange->beginTransaction();
    SettingsOrderLock::acquire($cardChange); // hold the committed sentinel row's mutex
    fwrite($parentSocket, "go\n");
    fflush($parentSocket);
    // Use a third observer connection; do not query lock metadata through the
    // transaction that owns the mutex row.
    $observer = testPdo($dsn, $user, $password, $isolation);
    assertWorkerBlocked($parentSocket, $observer);
    unset($observer);
    $cardChange->commit();
    $result = parentReadWorker($parentSocket, $pid);
    ensure($result === 'closed', $isolation . ': order transaction did not fail closed after acquiring the shared mutex.');
    $count = (int) $cardChange->query('SELECT COUNT(*) FROM `orders`')->fetchColumn();
    ensure($count === 0, $isolation . ': a closed order transaction inserted an order.');
    echo $isolation . ": concurrent card transaction -> order gate serialized; no order inserted\n";
}

function assertShippingConfigRead(PDO $pdo, string $province, string $city, int $expected): void
{
    Setting::invalidateCache();
    $ordinary = Checkout::shippingFor($province, $city);
    ensure($ordinary['cost'] === $expected,
        $province . '/' . $city . ': ordinary config/settings lookup expected ' . $expected . ', got ' . $ordinary['cost']);

    $pdo->beginTransaction();
    SettingsOrderLock::acquire($pdo);
    $current = Checkout::shippingFor($province, $city, $pdo);
    $pdo->commit();
    ensure($current['cost'] === $expected,
        $province . '/' . $city . ': current locking lookup expected ' . $expected . ', got ' . $current['cost']);
}

function testShippingConfigFallback(string $dsn, string $user, string $password): void
{
    $pdo = testPdo($dsn, $user, $password, 'REPEATABLE READ');
    resetTables($pdo);
    $pdo->beginTransaction();
    SettingsOrderLock::acquire($pdo);
    $pdo->commit();
    Database::$testConnection = $pdo;

    Setting::invalidateCache();
    Setting::set('card_number', '1234567890123456');
    Setting::set('card_owner', 'Test Owner');
    ensure(!Checkout::salesEnabled() && Checkout::cardTransferReady()['card_number'] === '', 'Sales must default closed even with a card.');
    Setting::set('sales_enabled', true);
    ensure(Checkout::salesEnabled(), 'Boolean sales setting did not enable sales.');
    Setting::set('sales_enabled', false);

    // Both keys absent: transactional reads must preserve custom config defaults.
    assertShippingConfigRead($pdo, 'خوزستان', 'اهواز', 140000);
    assertShippingConfigRead($pdo, 'تهران', 'تهران', 230000);

    // Existing database values still take precedence over those custom defaults.
    $insert = $pdo->prepare('INSERT INTO `settings` (`key`,`value_json`) VALUES (:key,:value_json)');
    $insert->execute([':key' => 'shipping_ahvaz_cost', ':value_json' => '145000']);
    $insert->execute([':key' => 'shipping_post_cost', ':value_json' => '235000']);
    assertShippingConfigRead($pdo, 'خوزستان', 'اهواز', 145000);
    assertShippingConfigRead($pdo, 'تهران', 'تهران', 235000);
    echo "PASS: absent and existing Ahvaz/post shipping settings match custom config defaults under current reads.\n";
}

function testRepeatableReadCurrentShippingAfterMutex(string $dsn, string $user, string $password): void
{
    $setup = testPdo($dsn, $user, $password, 'REPEATABLE READ');
    resetTables($setup);
    $setting = $setup->prepare('INSERT INTO `settings` (`key`,`value_json`) VALUES (\'shipping_ahvaz_cost\', :value_json)');
    $setting->execute([':value_json' => '111']);
    $setup->beginTransaction();
    SettingsOrderLock::acquire($setup);
    $setup->commit();
    unset($setup);

    // A reader first creates an RR snapshot, then loses the mutex race to a settings
    // writer. The ordinary SELECT must remain old; the locking read and actual checkout
    // shipping calculation must use the serialized current value.
    [$parentSocket, $childSocket] = socketPair();
    $pid = pcntl_fork();
    if ($pid === -1) {
        throw new RuntimeException('Could not fork RR settings reader.');
    }
    if ($pid === 0) {
        fclose($parentSocket);
        try {
            $reader = testPdo($dsn, $user, $password, 'REPEATABLE READ');
            $reader->beginTransaction();
            $snapshotRaw = $reader->query(
                "SELECT `value_json` FROM `settings` WHERE `key` = 'shipping_ahvaz_cost'"
            )->fetchColumn();
            $snapshot = (int) json_decode((string) $snapshotRaw, true);
            @fwrite($childSocket, "ready\n");
            @fflush($childSocket);
            if (fgets($childSocket) !== "go\n") {
                throw new RuntimeException('Parent did not release the RR settings reader.');
            }
            SettingsOrderLock::acquire($reader);
            $normalRaw = $reader->query(
                "SELECT `value_json` FROM `settings` WHERE `key` = 'shipping_ahvaz_cost'"
            )->fetchColumn();
            $normal = (int) json_decode((string) $normalRaw, true);
            $current = (int) Setting::getForUpdate($reader, 'shipping_ahvaz_cost', 0);
            $shipping = Checkout::shippingFor('خوزستان', 'اهواز', $reader);
            $reader->commit();
            childWrite($childSocket, 'snapshot=' . $snapshot . ';normal=' . $normal
                . ';current=' . $current . ';checkout=' . $shipping['cost']);
        } catch (Throwable $exception) {
            @fwrite($childSocket, 'error=' . get_class($exception) . "\n");
            @fflush($childSocket);
            fclose($childSocket);
            exit(1);
        }
    }

    fclose($childSocket);
    ensure(fgets($parentSocket) === "ready\n", 'RR reader did not establish its old settings snapshot.');
    $writer = testPdo($dsn, $user, $password, 'REPEATABLE READ');
    $writer->beginTransaction();
    SettingsOrderLock::acquire($writer);
    $update = $writer->prepare(
        'UPDATE `settings` SET `value_json` = :value_json WHERE `key` = \'shipping_ahvaz_cost\''
    );
    $update->execute([':value_json' => '222']);
    $writer->commit();
    fwrite($parentSocket, "go\n");
    fflush($parentSocket);
    $result = parentReadWorker($parentSocket, $pid);
    ensure($result === 'snapshot=111;normal=111;current=222;checkout=222',
        'REPEATABLE READ shipping current-read regression failed: ' . $result);
    echo "REPEATABLE READ: ordinary snapshot stayed old; locking settings and checkout shipping read current value 222.\n";
}

$pdo = null;
try {
    foreach (['READ COMMITTED', 'REPEATABLE READ'] as $isolation) {
        $pdo = testPdo($dsn, $user, $password, $isolation);
        resetTables($pdo);
        // Exercise absent-sentinel initialization once, then commit it before the race.
        $pdo->beginTransaction();
        SettingsOrderLock::acquire($pdo);
        $pdo->commit();
        unset($pdo);
        testOrderFirstThenCardGuard($dsn, $user, $password, $isolation);
        $pdo = testPdo($dsn, $user, $password, $isolation);
        resetTables($pdo);
        $pdo->beginTransaction();
        SettingsOrderLock::acquire($pdo);
        $pdo->commit();
        unset($pdo);
        testCardFirstThenOrderGate($dsn, $user, $password, $isolation);
    }
    testShippingConfigFallback($dsn, $user, $password);
    testRepeatableReadCurrentShippingAfterMutex($dsn, $user, $password);
    echo "PASS: Phase 4A mutex protocol at both isolation levels, config-default parity, and current settings reads under REPEATABLE READ.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'FAIL: ' . get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
