<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/deploy/lib/CatalogImageMigration.php';
use GisooRelease\CatalogImageMigration;
$dsn = getenv('PHASE4B_MYSQL_DSN'); $user = getenv('PHASE4A_MYSQL_USER'); $pass = getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE') !== 'YES' || !is_string($dsn) || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/', $dsn) || !is_string($user) || !is_string($pass)) throw new RuntimeException('Disposable DB required.');
$pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
$root = sys_get_temp_dir() . '/gisoo-phase25-' . bin2hex(random_bytes(6));
mkdir($root . '/assets/img', 0700, true); mkdir($root . '/uploads', 0700);
$tag = bin2hex(random_bytes(6)); $product = $category = 0;
$check = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
try {
    $pdo->prepare('INSERT INTO categories(name,slug,is_active) VALUES(?,?,1)')->execute(['Migration test','migration-'.$tag]); $category = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active) VALUES(?,?,?,?,1,1,1)')->execute([$category,'Migration test','migration-'.$tag,'MIG-'.$tag]); $product = (int)$pdo->lastInsertId();
    foreach (['ormus','cyspersa','revival'] as $group) {
        mkdir($root.'/assets/img/'.$group,0700); file_put_contents($root.'/assets/img/'.$group.'/sample.jpg','bytes-'.$group);
        $pdo->prepare('INSERT INTO product_images(product_id,path,alt,sort_order) VALUES(?,?,?,0)')->execute([$product,'img/'.$group.'/sample.jpg','test']);
    }
    mkdir($root.'/uploads/catalog/ormus',0700,true); file_put_contents($root.'/uploads/catalog/ormus/sample.jpg','conflict');
    try { CatalogImageMigration::migrate($root.'/assets',$root.'/uploads',$pdo); throw new RuntimeException('Conflict unexpectedly accepted'); }
    catch (RuntimeException $e) { $check($e->getMessage() !== 'Conflict unexpectedly accepted', 'Conflict must fail'); }
    $check((int)$pdo->query("SELECT COUNT(*) FROM product_images WHERE product_id=$product AND path LIKE 'img/%'")->fetchColumn()===3, 'Failure must not update paths.');
    $check(is_file($root.'/assets/img/ormus/sample.jpg'), 'Failure must preserve live source.');
    unlink($root.'/uploads/catalog/ormus/sample.jpg');
    CatalogImageMigration::migrate($root.'/assets',$root.'/uploads',$pdo);
    CatalogImageMigration::migrate($root.'/assets',$root.'/uploads',$pdo);
    foreach (['ormus','cyspersa','revival'] as $group) {
        $check(file_get_contents($root.'/uploads/catalog/'.$group.'/sample.jpg') === 'bytes-'.$group, 'Copy mismatch.');
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id=? AND path=?'); $stmt->execute([$product,'uploads/catalog/'.$group.'/sample.jpg']);
        $check((int)$stmt->fetchColumn() === 1, 'DB path not updated.');
    }
    echo "PASS: catalog copy, failure safety, database rewrite and retry.\n";
} finally {
    if ($product) { $pdo->prepare('DELETE FROM product_images WHERE product_id=?')->execute([$product]); $pdo->prepare('DELETE FROM products WHERE id=?')->execute([$product]); }
    if ($category) $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$category]);
    if (is_dir($root)) { $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); rmdir($root); }
}
