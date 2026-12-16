<?php

declare(strict_types=1);

$dsn = getenv('PHASE4B_MYSQL_DSN');
$user = getenv('PHASE4A_MYSQL_USER');
$password = getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE') !== 'YES' || !is_string($dsn)
    || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/', $dsn)
    || !is_string($user) || !is_string($password) || !function_exists('pcntl_fork')) {
    throw new RuntimeException('Requires a disposable Phase 4B database and pcntl.');
}
final class Database
{
    public static ?PDO $connection = null;
    public static function connection(): ?PDO { return self::$connection; }
}
function config(string $key, mixed $default = null): mixed { return $default; }
function final_price(array $row): int {
    $sale = (int) ($row['sale_price_toman'] ?? 0); $price = (int) $row['price_toman'];
    return $sale > 0 && $sale < $price ? $sale : $price;
}
$base = dirname(__DIR__, 2);
foreach (['SettingsOrderLock', 'Setting', 'Cart', 'Checkout', 'AdminSettings', 'Order'] as $model) require $base . '/src/models/' . $model . '.php';
function conn(): PDO {
    global $dsn, $user, $password;
    return new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
}
function check(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function params(string $action, string $number, string $owner, bool $enabled): array {
    return ['card_action' => $action, 'card_number' => $number, 'card_owner' => $owner,
        'sales_enabled' => $enabled ? '1' : '0', 'shipping_ahvaz_cost' => '0', 'shipping_post_cost' => '0'];
}
function quote(int $product): array {
    return ['subtotal' => 100, 'shipping_method' => 'post', 'shipping_toman' => 0,
        'items' => [['product_id' => $product, 'quantity' => 1, 'unit_price_toman' => 100]]];
}
function address(): array {
    return ['recipient_name' => 'Test User', 'recipient_mobile' => '09120000001', 'province' => 'تهران',
        'city' => 'تهران', 'address_line' => 'Test address', 'postal_code' => '', 'note' => ''];
}
function cart(PDO $pdo, int $user, int $product, string $session): void {
    $stmt = $pdo->prepare('INSERT INTO carts(user_id,session_id) VALUES(?,?)'); $stmt->execute([$user, $session]);
    $stmt = $pdo->prepare('INSERT INTO cart_items(cart_id,product_id,quantity,unit_price_toman) VALUES(?,?,1,100)');
    $stmt->execute([(int) $pdo->lastInsertId(), $product]);
}
ini_set('session.use_cookies', '0');
session_id('phase4ccheckouttest');
session_start();
$pdo = conn(); Database::$connection = $pdo;
$category = $product = 0; $users = []; $orders = [];
try {
    $pdo->exec("DELETE FROM settings WHERE `key` IN ('sales_enabled','card_number','card_owner','shipping_ahvaz_cost','shipping_post_cost')");
    Setting::invalidateCache();
    check(!Checkout::salesEnabled(), 'Sales must default closed.');
    try { AdminSettings::save(params('keep', '', '', true)); throw new RuntimeException('Enabled without a card.'); }
    catch (AdminSettingsValidationException $e) { check(isset($e->errors['sales_enabled']), 'Missing validation error.'); }
    AdminSettings::save(params('replace', '1234567890123456', 'Test Owner', false));
    check(!Checkout::salesEnabled() && Checkout::cardTransferReady()['card_number'] === '', 'Closed sale leaked card.');
    Setting::set('sales_enabled', 'true');
    check(!Checkout::salesEnabled(), 'String true must not enable sales.');
    AdminSettings::save(params('keep', '', '', true));
    check(Checkout::salesEnabled() && Checkout::cardTransferReady()['ready'], 'Configured sale did not open.');
    $pdo->exec("INSERT INTO categories(name,slug,is_active) VALUES('Phase 4C','phase4c-checkout',1)");
    $category = (int) $pdo->lastInsertId();
    $q = $pdo->prepare("INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active) VALUES(?,'Test','phase4c-checkout','PHASE4C-CHECKOUT',100,3,1)");
    $q->execute([$category]); $product = (int) $pdo->lastInsertId();
    foreach (['09129990001','09129990002','09129990003'] as $mobile) {
        $q = $pdo->prepare('INSERT INTO users(mobile) VALUES(?)'); $q->execute([$mobile]); $users[] = (int) $pdo->lastInsertId();
    }
    cart($pdo, $users[0], $product, 'phase4c-user-1');
    $_SESSION = ['user_id' => $users[0]];
    $pdo->prepare('UPDATE categories SET is_active=0 WHERE id=?')->execute([$category]);
    $summary = Checkout::cartSummary();
    check($summary['items'] === [] && count($summary['warnings']) === 1, 'Inactive category allowed in summary.');
    try { Order::createFromCart($users[0], address(), quote($product)); throw new RuntimeException('Inactive category ordered.'); }
    catch (DomainException) {}
    $pdo->prepare('UPDATE categories SET is_active=1 WHERE id=?')->execute([$category]);
    $created = Order::createFromCart($users[0], address(), quote($product)); $orders[] = $created['id'];
    $state = $pdo->prepare('SELECT status,payment_status,stock_state FROM orders WHERE id=?'); $state->execute([$created['id']]);
    check($state->fetch() === ['status'=>'awaiting_payment','payment_status'=>'unpaid','stock_state'=>'deducted'], 'Incorrect initial state.');
    $q = $pdo->prepare('SELECT stock,inventory_version FROM products WHERE id=?'); $q->execute([$product]); $stock = $q->fetch();
    check((int)$stock['stock'] === 2 && (int)$stock['inventory_version'] === 1, 'Stock/version not deducted.');
    $q = $pdo->prepare('SELECT meta_json FROM payments WHERE order_id=?'); $q->execute([$created['id']]);
    $meta = json_decode((string)$q->fetchColumn(), true);
    check($meta['card_number'] === '1234567890123456' && $meta['card_owner'] === 'Test Owner', 'Missing card snapshot.');
    AdminSettings::save(params('replace', '9999999999999999', 'New Owner', true));
    $q->execute([$created['id']]); check(json_decode((string)$q->fetchColumn(), true) === $meta, 'Snapshot changed.');
    // A pre-snapshot open order prevents changing the card until closed.
    $legacy = $pdo->prepare("UPDATE payments SET meta_json='{}' WHERE order_id=?"); $legacy->execute([$created['id']]);
    try { AdminSettings::save(params('replace','1111111111111111','Third Owner',true)); throw new RuntimeException('Legacy guard failed.'); }
    catch (AdminSettingsCardChangeBlockedException) {}
    $legacy->execute([$created['id']]);
    $q2 = $pdo->prepare('UPDATE payments SET meta_json=? WHERE order_id=?'); $q2->execute([json_encode($meta), $created['id']]);
    AdminSettings::save(params('replace', '', '', true));
    check(!Checkout::salesEnabled(), 'Clearing the card must close sales.');
    AdminSettings::save(params('replace', '9999999999999999', 'New Owner', true));
    // Both customers race for one unit, with independent connections after the fork.
    $pdo->prepare('UPDATE products SET stock=1 WHERE id=?')->execute([$product]);
    cart($pdo, $users[1], $product, 'phase4c-user-2'); cart($pdo, $users[2], $product, 'phase4c-user-3');
    Database::$connection = null; $pdo = null;
    $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
    $pid = pcntl_fork(); check($pid >= 0, 'fork failed');
    if ($pid === 0) {
        fclose($pair[0]); Database::$connection = conn(); Setting::invalidateCache();
        fwrite($pair[1], "ready\n"); fgets($pair[1]);
        try { Order::createFromCart($users[1], address(), quote($product)); fwrite($pair[1], "success\n"); }
        catch (DomainException|OrderQuoteChangedException) { fwrite($pair[1], "rejected\n"); }
        catch (Throwable $e) { fwrite($pair[1], 'error:' . $e->getMessage() . "\n"); }
        fclose($pair[1]); exit(0);
    }
    fclose($pair[1]); check(fgets($pair[0]) === "ready\n", 'Child not ready');
    Database::$connection = conn(); $pdo = Database::$connection; Setting::invalidateCache();
    fwrite($pair[0], "go\n");
    try { Order::createFromCart($users[2], address(), quote($product)); $result = 'success'; }
    catch (DomainException|OrderQuoteChangedException) { $result = 'rejected'; }
    $other = trim((string)fgets($pair[0])); fclose($pair[0]); pcntl_waitpid($pid, $status);
    check(pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0 && in_array($other,['success','rejected'],true) && $other !== $result, 'Race did not produce exactly one winner: ' . $other . '/' . $result);
    $q = $pdo->prepare('SELECT stock,inventory_version FROM products WHERE id=?'); $q->execute([$product]); $stock = $q->fetch();
    check((int)$stock['stock'] === 0 && (int)$stock['inventory_version'] === 2, 'Race oversold or version incorrect.');
    echo "PASS: settings, snapshots, inventory and simultaneous checkout.\n";
} finally {
    if (!$pdo) $pdo = conn();
    foreach ($users as $id) {
        $pdo->prepare('DELETE FROM orders WHERE user_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM carts WHERE user_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    }
    if ($product) $pdo->prepare('DELETE FROM products WHERE id=?')->execute([$product]);
    if ($category) $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$category]);
    $pdo->exec("DELETE FROM settings WHERE `key` IN ('sales_enabled','card_number','card_owner','shipping_ahvaz_cost','shipping_post_cost')");
}
