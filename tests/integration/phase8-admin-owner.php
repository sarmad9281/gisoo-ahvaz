<?php
declare(strict_types=1);
$dsn=getenv('PHASE4B_MYSQL_DSN'); $user=getenv('PHASE4A_MYSQL_USER'); $password=getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE') !== 'YES' || !is_string($dsn) || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/',$dsn) || !is_string($user) || !is_string($password)) throw new RuntimeException('Requires disposable MySQL.');
require dirname(__DIR__,2).'/src/models/AdminManagement.php';
function check8(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
$pdo=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$db='gisoo_phase8_test_'.bin2hex(random_bytes(5)); $pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
 $pdo->exec("USE `$db`"); $pdo->exec((string)file_get_contents(dirname(__DIR__,2).'/database/schema.sql'));
 $pdo->exec("SET SESSION sql_mode='ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
 $pdo->exec("INSERT INTO categories (name,slug,is_active) VALUES ('Test','test',1)");
 $product=$pdo->prepare('INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active) VALUES(1,?,?,?,?,?,?)');
 foreach ([[0,1],[0,0],[1,1],[2,1],[3,1],[4,1],[5,1],[5,1],[8,1]] as $i=>[$stock,$active]) $product->execute(['P'.$i,'p'.$i,'sku'.$i,100,$stock,$active]);
 $pdo->exec("INSERT INTO users(name,mobile,role) VALUES('Customer','09120000000','customer')");
 $order=$pdo->prepare("INSERT INTO orders(order_no,status,payment_status,total_toman,recipient_name,recipient_mobile,province,city,address_line,created_at) VALUES(?,?,?,?, 'test','09120000000','test','test','test',?)");
 $now=gmdate('Y-m-d H:i:s'); $old=gmdate('Y-m-d H:i:s',time()-40*86400);
 foreach ([['awaiting_payment','pending',10,$now],['awaiting_payment','unpaid',20,$now],['awaiting_payment','rejected',30,$now],['processing','paid',100,$now],['shipped','paid',200,$now],['completed','paid',300,$old],['cancelled','paid',400,$now],['refunded','paid',500,$now],['pending','unpaid',600,$now]] as $i=>[$status,$payment,$total,$created]) $order->execute(['ORDER-'.$i,$status,$payment,$total,$created]);
 $pdo->exec("INSERT INTO payments(order_id,gateway,amount_toman,status,receipt_image) VALUES(9,'card_transfer',10,'pending','receipt.jpg'),(8,'zarinpal',10,'pending','not-card.jpg'),(7,'card_transfer',10,'pending','')");
 $pdo->exec("INSERT INTO coupons(code,type,value,is_active,starts_at,ends_at) VALUES('active','fixed',10,1,NULL,NULL),('inactive','fixed',10,0,NULL,NULL),('future','fixed',10,1,NOW()+INTERVAL 1 DAY,NULL),('expired','fixed',10,1,NULL,NOW()-INTERVAL 1 DAY)");
 $stats=AdminManagement::stats($pdo);
 check8($stats === ['reviewCount'=>1,'processingCount'=>1,'lowStockCount'=>7,'activeProductsCount'=>8,'customersCount'=>1], 'stats contract');
 $insights=AdminManagement::dashboardInsights($pdo);
 check8($insights['paidRevenueTotal']===600 && $insights['paidRevenue30d']===300 && $insights['paidOrders30d']===2,'revenue');
 check8($insights['shippedCount']===1 && $insights['outOfStockCount']===1 && $insights['activeCouponsCount']===1,'counts');
 $recent=$insights['recentOrders']; check8(count($recent)===6 && (int)$recent[0]['id']===9,'recent cap/order');
 check8((int)$recent[0]['has_receipt']===1 && (int)$recent[1]['has_receipt']===0 && (int)$recent[2]['has_receipt']===0,'receipt gateway and empty');
 $low=$insights['lowStockProducts']; check8(count($low)===6 && (int)$low[0]['stock']===0 && (int)$low[1]['stock']===1,'stock cap and order');
 for($i=1;$i<count($low);$i++) check8((int)$low[$i-1]['stock'] < (int)$low[$i]['stock'] || ((int)$low[$i-1]['stock']===(int)$low[$i]['stock'] && (int)$low[$i-1]['id']>(int)$low[$i]['id']),'stock sorting');
 check8(AdminManagement::orderFilterCounts($pdo)===['all'=>9,'review'=>1,'awaiting_payment'=>2,'processing'=>1,'shipped'=>1,'completed'=>1,'cancelled'=>2],'order filters');
 echo "PASS: Phase 8 dashboard insights and order counts.\n";
} finally { $pdo->exec("DROP DATABASE `$db`"); }
