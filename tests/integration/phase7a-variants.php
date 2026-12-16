<?php

declare(strict_types=1);

$dsn = getenv('PHASE4B_MYSQL_DSN');
$user = getenv('PHASE4A_MYSQL_USER');
$password = getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE') !== 'YES' || !is_string($dsn)
    || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/', $dsn)
    || !is_string($user) || !is_string($password)) throw new RuntimeException('Requires an explicitly authorized disposable MySQL database.');

final class Database { public static ?PDO $connection = null; public static function connection(): ?PDO { return self::$connection; } }
function config(string $key, mixed $default = null): mixed { return $default; }
function final_price(array $row): int { $price = (int)$row['price_toman']; $sale = (int)($row['sale_price_toman'] ?? 0); return $sale > 0 && $sale < $price ? $sale : $price; }
function fa_num(mixed $n): string { return (string)$n; }
function check7(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$base = dirname(__DIR__, 2);
foreach (['SettingsOrderLock', 'Setting', 'Cart', 'Checkout', 'AdminSettings', 'Order', 'OrderManagement', 'ProductAttribute', 'ProductVariant'] as $model) require $base . '/src/models/' . $model . '.php';
$pdo = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$db = 'gisoo_phase7a_test_' . bin2hex(random_bytes(5));
$pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    $pdo->exec("USE `$db`");
    Database::$connection = $pdo;
    $pdo->exec((string)file_get_contents($base . '/database/schema.sql'));
    // Reconstruct the exact relevant old cart shape, including the FK-supported unique index.
    $pdo->exec('ALTER TABLE cart_items ADD UNIQUE KEY uq_cart_items_product (cart_id,product_id)');
    $pdo->exec('ALTER TABLE cart_items DROP FOREIGN KEY fk_cart_items_variant, DROP INDEX idx_cart_items_variant, DROP INDEX uq_cart_items_product_variant, DROP INDEX idx_cart_items_cart, DROP COLUMN variant_key, DROP COLUMN variant_id');
    $pdo->exec("INSERT INTO categories(name,slug,is_active) VALUES('Test','phase7a-category',1)");
    $category = (int)$pdo->lastInsertId();
    $insertProduct = $pdo->prepare('INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active) VALUES(?,?,?,?,?,?,1)');
    $insertProduct->execute([$category,'Simple','p7-simple','P7-SIMPLE',100,5]); $simple = (int)$pdo->lastInsertId();
    $insertProduct->execute([$category,'Variants','p7-variants','P7-VARIANTS',100,5]); $product = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO users(name,mobile) VALUES('Test','09120000001')"); $customer = (int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO carts(user_id,session_id) VALUES(NULL,'phase7a-pre-migration')"); $oldCart=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO cart_items(cart_id,product_id,quantity,unit_price_toman) VALUES(?,?,1,100)')->execute([$oldCart,$simple]);
    $migration = (string)file_get_contents($base . '/database/migrations/2026_12_17_0002_phase7a_attributes_and_variants.sql');
    $pdo->exec($migration); $pdo->exec($migration);
    check7((int)$pdo->query('SELECT variant_key FROM cart_items WHERE cart_id='.$oldCart)->fetchColumn() === 0, 'Legacy cart key was not initialized.');
    $idx = $pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cart_items' AND INDEX_NAME='idx_cart_items_cart'")->fetchColumn();
    check7((int)$idx === 1, 'Cart FK support index missing.');
    $pdo->prepare('INSERT INTO cart_items(cart_id,product_id,quantity,unit_price_toman) VALUES(?,?,1,100) ON DUPLICATE KEY UPDATE quantity=quantity+1')->execute([$oldCart,$simple]);
    check7((int)$pdo->query('SELECT COUNT(*) FROM cart_items WHERE cart_id='.$oldCart)->fetchColumn() === 1, 'Duplicate simple row');
    $pdo->exec('DELETE FROM carts WHERE id='.$oldCart);

    ini_set('session.use_cookies', '0'); session_id('phase7atest'.bin2hex(random_bytes(6))); session_start(); $_SESSION=['user_id'=>$customer];
    foreach (['sales_enabled'=>true, 'card_number'=>'1234567890123456', 'card_owner'=>'Test Owner', 'shipping_post_cost'=>0] as $key=>$value) Setting::set($key,$value);
    check7(Cart::add($simple,1)['ok'] && Cart::add($simple,1)['quantity']===2, 'Simple add failed');
    check7(Cart::setProductQuantity($simple,3)['quantity']===3, 'Simple set failed');
    $address=['recipient_name'=>'Test','recipient_mobile'=>'09120000001','province'=>'تهران','city'=>'تهران','address_line'=>'Test','postal_code'=>'','note'=>''];
    $summary=Checkout::cartSummary();
    $quote=['subtotal'=>$summary['subtotal'],'shipping_method'=>'post','shipping_toman'=>0,'items'=>$summary['items']];
    $order=Order::createFromCart($customer,$address,$quote);
    check7((int)$pdo->query('SELECT stock FROM products WHERE id='.$simple)->fetchColumn()===2,'Simple stock deduction');
    OrderManagement::changeStatus($order['id'],'cancelled');
    check7((int)$pdo->query('SELECT stock FROM products WHERE id='.$simple)->fetchColumn()===5,'Simple stock restore');

    check7(ProductAttribute::add($pdo,$product,'نوع پوست','خشک')['ok'], 'Attribute add');
    check7(!ProductAttribute::add($pdo,$product,str_repeat('ا',121),'x')['ok'], 'Attribute length');
    $attrs=ProductAttribute::forProduct($product); check7(count($attrs)===1 && ProductAttribute::delete($pdo,$product,(int)$attrs[0]['id']), 'Attribute list/delete');
    $red=['option_name'=>'رنگ','label'=>'قرمز','color_hex'=>'#c84b5a','sku'=>'P7-RED','price_toman'=>200000,'sale_price_toman'=>'','stock'=>3,'sort_order'=>0,'is_active'=>1];
    $pink=['option_name'=>'رنگ','label'=>'صورتی','color_hex'=>'#E88AA5','sku'=>'P7-PINK','price_toman'=>180000,'sale_price_toman'=>'','stock'=>2,'sort_order'=>1,'is_active'=>1];
    check7(ProductVariant::save($pdo,$product,$red)['ok'] && ProductVariant::save($pdo,$product,$pink)['ok'], 'Variant save');
    $dup=$red; $dup['sku']='P7-OTHER'; check7(!ProductVariant::save($pdo,$product,$dup)['ok'], 'Duplicate label allowed');
    $bad=$red; $bad['label']='bad'; $bad['sku']='P7-BAD'; $bad['color_hex']='#xxx'; check7(!ProductVariant::save($pdo,$product,$bad)['ok'], 'Invalid color allowed');
    $variants=ProductVariant::allForProduct($pdo,$product); $redId=(int)$variants[0]['id']; $pinkId=(int)$variants[1]['id'];
    $productRow=static function() use($pdo,$product): array { $s=$pdo->prepare('SELECT stock,price_toman FROM products WHERE id=?'); $s->execute([$product]); return $s->fetch(); };
    $row=$productRow(); check7((int)$row['stock']===5 && (int)$row['price_toman']===180000,'Variant summary');
    check7(!Cart::add($product,1)['ok'], 'Variant-less add accepted');
    check7(Cart::add($product,1,$redId)['ok'] && Cart::add($product,2,$pinkId)['ok'], 'Variant add');
    $summary=Checkout::cartSummary(); check7(count($summary['items'])===2 && Cart::countForCurrentKey()===3 && $summary['subtotal']===560000, 'Two variant totals');

    $pdo->exec("INSERT INTO carts(user_id,session_id) VALUES(NULL,'phase7a-guest')"); $guest=(int)$pdo->lastInsertId();
    $insertLine=$pdo->prepare('INSERT INTO cart_items(cart_id,product_id,variant_id,variant_key,quantity,unit_price_toman) VALUES(?,?,?,?,?,?)');
    $insertLine->execute([$guest,$product,$redId,$redId,2,200000]); $insertLine->execute([$guest,$product,$pinkId,$pinkId,2,180000]);
    check7(Cart::mergeGuestInto($customer,'phase7a-guest'), 'Guest merge failed');
    $quantities=Cart::variantQuantitiesForProduct($product); check7(($quantities[$redId]??0)===3 && ($quantities[$pinkId]??0)===2, 'Merge identity/stock cap');
    Cart::setProductQuantity($product,1,$redId);
    $summary=Checkout::cartSummary(); $quote=['subtotal'=>$summary['subtotal'],'shipping_method'=>'post','shipping_toman'=>0,'items'=>$summary['items']];
    check7($summary['subtotal']===560000, 'Variant order quote');
    $order=Order::createFromCart($customer,$address,$quote);
    $row=$productRow(); check7((int)$row['stock']===2 && (int)$row['price_toman']===200000, 'Variant deduction summary');
    check7((int)ProductVariant::findById($pdo,$redId)['stock']===2 && (int)ProductVariant::findById($pdo,$pinkId)['stock']===0,'Variant deduction');
    $q=$pdo->prepare('SELECT variant_id,variant_label FROM order_items WHERE order_id=? ORDER BY variant_id'); $q->execute([$order['id']]); $lines=$q->fetchAll();
    check7(count($lines)===2 && $lines[0]['variant_label']==='رنگ: قرمز' && $lines[1]['variant_label']==='رنگ: صورتی', 'Order snapshots');
    OrderManagement::changeStatus($order['id'],'cancelled'); $row=$productRow();
    check7((int)$row['stock']===5 && (int)$row['price_toman']===180000, 'Variant restore summary');
    check7((int)ProductVariant::findById($pdo,$redId)['stock']===3 && (int)ProductVariant::findById($pdo,$pinkId)['stock']===2, 'Variant restore');
    check7(Cart::add($product,1,$redId)['ok'], 'Add before deactivation');
    check7(ProductVariant::toggleActive($pdo,$product,$redId)===false, 'Deactivate variant');
    check7(empty(Cart::items()[0]['is_catalog_visible']) && Checkout::cartSummary()['items']===[], 'Inactive variant still billable');
    check7(ProductVariant::delete($pdo,$product,$redId), 'Delete variant');
    check7(Cart::items()===[], 'Deleted variant cart row remains');
    $q=$pdo->prepare('SELECT variant_id,variant_label FROM order_items WHERE order_id=? AND variant_label=?'); $q->execute([$order['id'],'رنگ: قرمز']); $snapshot=$q->fetch();
    check7(is_array($snapshot) && $snapshot['variant_id']===null && $snapshot['variant_label']==='رنگ: قرمز', 'Deleted variant snapshot');
    echo "PASS: Phase 7A migration, attributes, variants, carts, orders and restoration.\n";
} finally {
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    Database::$connection=null;
    $pdo->exec("DROP DATABASE `$db`");
}
