<?php

declare(strict_types=1);

// This test performs DDL and must only run on the dedicated disposable CI schema.
$dsn = getenv('PHASE4B_MYSQL_DSN');
$user = getenv('PHASE4A_MYSQL_USER');
$password = getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE') !== 'YES'
    || !is_string($dsn) || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/', $dsn)
    || !is_string($user) || !is_string($password)) {
    fwrite(STDERR, "Requires an explicitly authorized disposable Phase 4B MySQL database.\n");
    exit(2);
}

final class Cart
{
    public static array $rows = [];
    public static function items(): array { return self::$rows; }
}
require dirname(__DIR__, 2) . '/src/models/Checkout.php';

function phase4cAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$row = ['product_id' => 1, 'catalog_product_id' => 1, 'name' => 'test',
    'quantity' => 1, 'stock' => 2, 'product_is_active' => 1,
    'category_is_active' => 0, 'current_price' => 100];
Cart::$rows = [$row];
$summary = Checkout::cartSummary();
phase4cAssert($summary['items'] === [] && count($summary['warnings']) === 1, 'Inactive category was accepted.');
Cart::$rows[0]['category_is_active'] = 1;
$summary = Checkout::cartSummary();
phase4cAssert(count($summary['items']) === 1 && $summary['subtotal'] === 100, 'Active category was rejected.');
Cart::$rows[0]['product_is_active'] = 0;
phase4cAssert(Checkout::cartSummary()['items'] === [], 'Inactive product was accepted.');

$pdo = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$column = static function () use ($pdo): array|false {
    return $pdo->query("SHOW COLUMNS FROM `orders` LIKE 'stock_state'")->fetch(PDO::FETCH_ASSOC);
};
phase4cAssert($column() !== false, 'Fresh schema lacks stock_state.');
$sql = file_get_contents(dirname(__DIR__, 2) . '/database/migrations/2026_12_16_0001_phase4c_orders.sql');
if (!is_string($sql)) throw new RuntimeException('Migration not found.');
$apply = static function () use ($pdo, $sql): void {
    // This migration uses no semicolons inside quoted strings or comments.
    foreach (explode(';', $sql) as $statement) {
        if (trim($statement) !== '') $pdo->exec($statement);
    }
};
try {
    $pdo->exec('ALTER TABLE `orders` DROP COLUMN `stock_state`');
    $apply();
    $first = $column();
    phase4cAssert(is_array($first) && $first['Default'] === 'none'
        && $first['Type'] === "enum('none','deducted','restored')", 'Incorrect migrated column.');
    $apply();
    phase4cAssert($column() === $first, 'Migration replay changed the column.');
} finally {
    if ($column() === false) $apply();
}
echo "PASS: checkout category validation and stock-state migration/replay.\n";
