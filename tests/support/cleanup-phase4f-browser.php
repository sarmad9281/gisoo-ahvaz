<?php
declare(strict_types=1);
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE') !== 'YES' || getenv('PHASE4A_TEST_HTTP') !== 'YES') throw new RuntimeException('CI only');
require dirname(__DIR__,2).'/src/bootstrap.php';
$pdo=Database::connection(); $mobile=getenv('PHASE4A_CUSTOMER_MOBILE'); if (!$pdo || !is_string($mobile) || !preg_match('/^09[0-9]{9}$/D',$mobile) || config('db.name')!=='gisoo_phase4a_http_ci') throw new RuntimeException('Disposable DB required');
$s=$pdo->prepare('SELECT o.id,p.receipt_image FROM orders o JOIN users u ON u.id=o.user_id LEFT JOIN payments p ON p.order_id=o.id WHERE u.mobile=?');$s->execute([$mobile]);$rows=$s->fetchAll();foreach($rows as $r){if(is_string($r['receipt_image'])) ReceiptStorage::deleteFile($r['receipt_image']);$pdo->prepare('DELETE FROM orders WHERE id=?')->execute([$r['id']]);}
Setting::set('sales_enabled',false);
