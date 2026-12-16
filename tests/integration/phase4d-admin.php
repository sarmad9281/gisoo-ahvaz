<?php

declare(strict_types=1);
$dsn=getenv('PHASE4B_MYSQL_DSN'); $user=getenv('PHASE4A_MYSQL_USER'); $password=getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE')!=='YES' || !is_string($dsn) || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/',$dsn) || !is_string($user) || !is_string($password)) throw new RuntimeException('Requires explicitly authorized disposable DB.');
$root=dirname(__DIR__,2);
foreach (['Checkout','ProductImageStorage','ProductImageWriteTransaction','AdminManagement'] as $model) require $root.'/src/models/'.$model.'.php';
function check4d(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
$pdo=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$category=0; $product=0; $users=[]; $orders=[];
try {
    $before=AdminManagement::stats($pdo);
    $pdo->exec("INSERT INTO categories(name,slug,is_active) VALUES('4D test','phase4d-test',1)"); $category=(int)$pdo->lastInsertId();
    $stmt=$pdo->prepare("INSERT INTO products(category_id,name,slug,sku,short_description,is_featured,price_toman,stock,is_active) VALUES(?,'4D test','phase4d-test','PHASE4D-TEST','شرح اولیه',1,100,5,1)");
    $stmt->execute([$category]); $product=(int)$pdo->lastInsertId();
    $stmt=$pdo->prepare('SELECT short_description,is_featured FROM products WHERE id=?'); $stmt->execute([$product]); $row=$stmt->fetch();
    check4d($row['short_description']==='شرح اولیه' && (int)$row['is_featured']===1,'Product initial fields incorrect.');
    $pdo->prepare("UPDATE products SET short_description='شرح جدید',is_featured=0 WHERE id=?")->execute([$product]); $stmt->execute([$product]); $row=$stmt->fetch();
    check4d($row['short_description']==='شرح جدید' && (int)$row['is_featured']===0,'Product updated fields incorrect.');
    foreach (['customer','admin','staff'] as $i=>$role) {
        $stmt=$pdo->prepare('INSERT INTO users(name,mobile,role,password_hash,recovery_pin_hash) VALUES(?,?,?,?,?)');
        $stmt->execute(['Phase 4D Test','0912777000'.$i,$role,'test-hash','test-recovery']); $users[]=(int)$pdo->lastInsertId();
    }
    $stmt=$pdo->prepare("INSERT INTO orders(order_no,user_id,status,payment_status,recipient_name,recipient_mobile,province,city,address_line) VALUES(?,?,?,?, 'test','09127770000','test','test','test')");
    foreach ([['PHASE4D-REVIEW','awaiting_payment','pending'],['PHASE4D-PROCESS','processing','paid']] as [$number,$status,$payment]) { $stmt->execute([$number,$users[0],$status,$payment]); $orders[]=(int)$pdo->lastInsertId(); }
    $after=AdminManagement::stats($pdo);
    foreach (['reviewCount','processingCount','lowStockCount','activeProductsCount','customersCount'] as $key) check4d($after[$key]===$before[$key]+1,'Incorrect count: '.$key);
    $result=AdminManagement::customers($pdo,'۰۹۱۲۷۷۷۰۰۰۰',1); check4d(count($result['items'])===1 && (int)$result['items'][0]['id']===$users[0] && (int)$result['items'][0]['order_count']===2,'Customer search/count failed.');
    $result=AdminManagement::customers($pdo,'Phase 4D Test',1); check4d(count($result['items'])===1,'Admin/staff leaked in customer list.');
    check4d(!array_key_exists('password_hash',$result['items'][0]) && !array_key_exists('recovery_pin_hash',$result['items'][0]),'Credentials leaked.');
    check4d(AdminManagement::toggleCustomer($pdo,$users[1])===null,'Non-customer toggled.');
    check4d(AdminManagement::toggleCustomer($pdo,$users[0])===false,'Customer deactivation failed.');
    $stmt=$pdo->prepare('SELECT is_active,session_version FROM users WHERE id=?'); $stmt->execute([$users[0]]); $row=$stmt->fetch(); check4d((int)$row['is_active']===0 && (int)$row['session_version']===2,'Session not invalidated.');
    check4d(AdminManagement::toggleCustomer($pdo,$users[0])===true,'Customer activation failed.'); $stmt->execute([$users[0]]); check4d((int)$stmt->fetch()['session_version']===2,'Activation changed session version.');
    $main=$pdo->prepare("INSERT INTO product_images(product_id,path,alt,sort_order) VALUES(?,'phase4d-main.jpg','main',0)"); $main->execute([$product]); $mainId=(int)$pdo->lastInsertId();
    for($i=1;$i<=8;$i++) AdminManagement::addGallery($pdo,$product,'phase4d-gallery-'.$i.'.jpg');
    $images=AdminManagement::gallery($pdo,$product); check4d(count($images)===9 && (int)$images[1]['sort_order']>(int)$images[0]['sort_order'],'Gallery order/count incorrect.');
    try { AdminManagement::addGallery($pdo,$product,'phase4d-overflow.jpg'); throw new LogicException('Gallery limit bypassed.'); } catch (DomainException) {}
    try { AdminManagement::deleteGallery($pdo,$product,$mainId); throw new LogicException('Main image removed.'); } catch (DomainException) {}
    check4d(AdminManagement::deleteGallery($pdo,$product,(int)$images[1]['id']),'Gallery delete failed.');
    check4d(count(AdminManagement::gallery($pdo,$product))===8,'Gallery delete did not persist.');
    echo "PASS: 4D dashboard counts, customer security, product fields and gallery limits.\n";
} finally {
    foreach ($orders as $id) $pdo->prepare('DELETE FROM orders WHERE id=?')->execute([$id]);
    foreach ($users as $id) $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    if ($product) $pdo->prepare('DELETE FROM products WHERE id=?')->execute([$product]);
    if ($category) $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$category]);
}
