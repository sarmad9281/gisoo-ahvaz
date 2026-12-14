<?php

declare(strict_types=1);

/** Destructive focused test for guest-cart session-ID rebinding on a disposable schema. */
$dsn = getenv('PHASE4A_MYSQL_DSN');
$user = getenv('PHASE4A_MYSQL_USER');
$password = getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE') !== 'YES'
    || !is_string($dsn) || !str_starts_with($dsn, 'mysql:')
    || !is_string($user) || !is_string($password)
    || !preg_match('/(?:^|;)dbname=(gisoo_phase4a_test_[A-Za-z0-9_]+)(?:;|$)/', $dsn)) {
    fwrite(STDERR, "Requires the explicit destructive-test flag and a gisoo_phase4a_test_* MySQL database.\n");
    exit(2);
}

final class Database
{
    public static ?PDO $testConnection = null;
    public static function connection(): ?PDO { return self::$testConnection; }
}

require dirname(__DIR__, 2) . '/src/models/Cart.php';

function assertCart(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function switchSession(string $id): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    session_id($id);
    if (!session_start()) {
        throw new RuntimeException('Could not start isolated test session.');
    }
    $_SESSION = [];
}

try {
    session_save_path(sys_get_temp_dir());
    ini_set('session.use_cookies', '0');
    $pdo = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    Database::$testConnection = $pdo;
    $pdo->exec('DROP TABLE IF EXISTS `carts`');
    $pdo->exec(
        'CREATE TABLE `carts` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` BIGINT UNSIGNED NULL,
            `session_id` VARCHAR(128) NOT NULL,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`), UNIQUE KEY `uq_carts_session` (`session_id`), UNIQUE KEY `uq_carts_user` (`user_id`)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $insert = $pdo->prepare('INSERT INTO `carts` (`user_id`,`session_id`) VALUES (NULL,:session_id)');
    $insert->execute([':session_id' => 'guestOldPhase4aId0001']);
    $cartId = (int) $pdo->lastInsertId();

    switchSession('guestOldPhase4aId0001');
    $_SESSION['_csrf_token'] = 'old-csrf-test-token';
    $loginOldId = session_id();
    assertCart(Cart::regenerateSessionIdPreservingGuestCart(), 'Admin-login session-ID rotation failed.');
    $loginNewId = session_id();
    assertCart($loginNewId !== $loginOldId, 'Admin login did not rotate the PHP session ID.');
    assertCart(($_SESSION['_csrf_token'] ?? null) === 'old-csrf-test-token', 'Session regeneration discarded unrelated session data before the controller rotates CSRF.');
    $cart = Cart::resolveCart(false);
    assertCart(is_array($cart) && (int) $cart['id'] === $cartId, 'Guest cart did not resolve after admin login rotation.');
    $stored = (string) $pdo->query('SELECT `session_id` FROM `carts` WHERE `id`=' . $cartId)->fetchColumn();
    assertCart($stored === $loginNewId, 'Guest cart row does not use the post-login session ID.');

    $_SESSION['admin_authenticated'] = true;
    unset($_SESSION['admin_authenticated']); // mirrors AdminController logout's targeted cleanup
    $logoutOldId = session_id();
    assertCart(Cart::regenerateSessionIdPreservingGuestCart(), 'Admin-logout session-ID rotation failed.');
    $logoutNewId = session_id();
    assertCart($logoutNewId !== $logoutOldId && empty($_SESSION['admin_authenticated']), 'Admin logout did not preserve rotation while clearing only its identity.');
    $cart = Cart::resolveCart(false);
    assertCart(is_array($cart) && (int) $cart['id'] === $cartId, 'Guest cart did not resolve after admin logout rotation.');
    $stored = (string) $pdo->query('SELECT `session_id` FROM `carts` WHERE `id`=' . $cartId)->fetchColumn();
    assertCart($stored === $logoutNewId, 'Guest cart row does not use the post-logout session ID.');
    echo "PASS: guest cart remains addressable across both admin login and logout rotations.\n";

    $pdo->exec('DELETE FROM `carts`');
    $insert->execute([':session_id' => 'guestFallbackOldId0001']);
    $fallbackCartId = (int) $pdo->lastInsertId();
    switchSession('guestFallbackOldId0001');
    Database::$testConnection = null;
    assertCart(Cart::regenerateSessionIdPreservingGuestCart(), 'Session rotation should remain secure even when DB rebinding is unavailable.');
    $fallbackNewId = session_id();
    assertCart($fallbackNewId !== 'guestFallbackOldId0001', 'Fallback path did not rotate the PHP session ID.');
    assertCart(($_SESSION['_guest_cart_session_id'] ?? null) === 'guestFallbackOldId0001', 'DB failure did not preserve the old cart key in server-side session state.');
    Database::$testConnection = $pdo;
    $fallbackCart = Cart::resolveCart(false);
    assertCart(is_array($fallbackCart) && (int) $fallbackCart['id'] === $fallbackCartId, 'Server-side fallback did not preserve cart lookup after DB failure.');
    echo "PASS: guest cart remains addressable through the server-side fallback after DB failure.\n";

    $pdo->exec('DELETE FROM `carts`');
    $insertUserCart = $pdo->prepare('INSERT INTO `carts` (`user_id`,`session_id`) VALUES (123,:session_id)');
    $insertUserCart->execute([':session_id' => 'customerCartInternalKey0001']);
    $customerCartId = (int) $pdo->lastInsertId();
    $insert->execute([':session_id' => 'pendingGuestMergeAlias0001']);
    $pendingGuestCartId = (int) $pdo->lastInsertId();
    switchSession('guestCustomerSession0001');
    $_SESSION['user_id'] = 123;
    $_SESSION['owner_authenticated'] = true;
    $_SESSION['owner_username'] = 'test-owner';
    $_SESSION['_csrf_token'] = 'customer-csrf-test-token';
    $_SESSION['_guest_cart_session_id'] = 'pendingGuestMergeAlias0001';
    $customerOldId = session_id();
    assertCart(Cart::regenerateSessionIdPreservingGuestCart(), 'Session rotation failed with customer and owner state present.');
    assertCart(session_id() !== $customerOldId, 'Session ID did not rotate with customer and owner state present.');
    $stored = (string) $pdo->query('SELECT `session_id` FROM `carts` WHERE `id`=' . $customerCartId)->fetchColumn();
    assertCart($stored === 'customerCartInternalKey0001', 'Admin rotation changed the customer-keyed cart row.');
    assertCart(($_SESSION['user_id'] ?? null) === 123
        && ($_SESSION['owner_authenticated'] ?? null) === true
        && ($_SESSION['owner_username'] ?? null) === 'test-owner'
        && ($_SESSION['_csrf_token'] ?? null) === 'customer-csrf-test-token'
        && ($_SESSION['_guest_cart_session_id'] ?? null) === 'pendingGuestMergeAlias0001',
        'Unrelated customer, owner, CSRF, or pending guest-cart state was removed by PHP session rotation.');
    unset($_SESSION['user_id']); // simulate the later customer logout boundary
    $pendingGuestCart = Cart::resolveCart(false);
    assertCart(is_array($pendingGuestCart) && (int) $pendingGuestCart['id'] === $pendingGuestCartId, 'Customer session rotation lost a pending guest-cart alias.');
    echo "PASS: customer/owner state, customer cart, and pending guest-cart alias remain intact.\n";

    session_write_close();
    echo "PASS: Phase 4A cart session-ID integration tests.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'FAIL: ' . get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
