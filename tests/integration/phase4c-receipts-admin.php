<?php

declare(strict_types=1);

$dsn = getenv('PHASE4B_MYSQL_DSN'); $user = getenv('PHASE4A_MYSQL_USER'); $password = getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE') !== 'YES' || !is_string($dsn) || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/', $dsn) || !is_string($user) || !is_string($password)) throw new RuntimeException('Disposable test DB required.');
final class Database { public static ?PDO $pdo = null; public static function connection(): ?PDO { return self::$pdo; } }
function config(string $key, mixed $default = null): mixed { return $default; }
$root = dirname(__DIR__, 2);
foreach (['ReceiptStorage','Checkout','OrderManagement'] as $model) require $root . '/src/models/' . $model . '.php';
function checkReceipt(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function throwsReceipt(callable $fn): void { try { $fn(); } catch (DomainException) { return; } throw new RuntimeException('Expected domain rejection.'); }
function connectionReceipt(): PDO { global $dsn,$user,$password; return new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); }
$pdo = connectionReceipt(); Database::$pdo = $pdo;
$category = $product = $customer = 0; $orders = []; $files = [];
$tmp = tempnam(sys_get_temp_dir(), 'receipt-test-');
try {
    $_SERVER['DOCUMENT_ROOT'] = $root . '/public';
    $image = imagecreatetruecolor(20,20); imagepng($image, $tmp); imagedestroy($image);
    $first = ReceiptStorage::encodeUploadedTemp($tmp); $files[] = $first;
    checkReceipt(ReceiptStorage::isValidFilename($first), 'Invalid output name.');
    $path = ReceiptStorage::resolvePath($first);
    checkReceipt(is_string($path) && !str_starts_with($path, realpath($root . '/public') . '/') && mime_content_type($path)==='image/jpeg', 'Receipt is not a private JPEG.');
    checkReceipt(ReceiptStorage::resolvePath('../' . $first)===null && ReceiptStorage::resolvePath('a.php')===null, 'Traversal allowed.');
    file_put_contents($tmp, '<?php echo 1;');
    try { ReceiptStorage::encodeUploadedTemp($tmp); throw new LogicException('Invalid file accepted.'); } catch (RuntimeException) {}
    $image = imagecreatetruecolor(20,20); imagejpeg($image, $tmp); imagedestroy($image);
    $second = ReceiptStorage::encodeUploadedTemp($tmp); $files[] = $second;
    $pdo->exec("INSERT INTO categories(name,slug,is_active) VALUES('receipt test','receipt-admin-test',1)"); $category=(int)$pdo->lastInsertId();
    $stmt=$pdo->prepare("INSERT INTO products(category_id,name,slug,sku,price_toman,stock) VALUES(?,'Receipt test','receipt-admin-test','RECEIPT-ADMIN-TEST',100,2)"); $stmt->execute([$category]); $product=(int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO users(mobile) VALUES('09128889991')"); $customer=(int)$pdo->lastInsertId();
    $insert=$pdo->prepare("INSERT INTO orders(order_no,user_id,status,payment_method,payment_status,stock_state,total_toman,recipient_name,recipient_mobile,province,city,address_line) VALUES(?,?,'awaiting_payment','card_transfer','unpaid','deducted',100,'Test','09128889991','Test','Test','Test')");
    $insert->execute(['RECEIPT-TEST-1',$customer]); $id=(int)$pdo->lastInsertId(); $orders[]=$id;
    $stmt=$pdo->prepare("INSERT INTO order_items(order_id,product_id,product_name,quantity,unit_price_toman,line_total_toman) VALUES(?,?,'Test',1,100,100)"); $stmt->execute([$id,$product]);
    $meta=['source'=>'checkout','card_number'=>'1234567890123456','card_owner'=>'Test Owner'];
    $stmt=$pdo->prepare("INSERT INTO payments(order_id,gateway,amount_toman,status,meta_json) VALUES(?,'card_transfer',100,'initiated',?)"); $stmt->execute([$id,json_encode($meta)]);
    throwsReceipt(fn()=>OrderManagement::uploadReceipt($id,$customer+999,$first,null));
    OrderManagement::uploadReceipt($id,$customer,$first,'1234');
    $get=$pdo->prepare('SELECT o.payment_status,p.status,p.ref_id,p.meta_json FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.id=?'); $get->execute([$id]); $row=$get->fetch(); $actual=json_decode($row['meta_json'],true);
    checkReceipt($row['payment_status']==='pending' && $row['ref_id']==='1234' && $actual['card_number']===$meta['card_number'] && !empty($actual['receipt_uploaded_at']), 'Upload did not preserve snapshot.');
    throwsReceipt(fn()=>OrderManagement::uploadReceipt($id,$customer,$second,null));
    OrderManagement::review($id,'reject','رسید نامعتبر');
    $get->execute([$id]); $row=$get->fetch(); checkReceipt($row['payment_status']==='rejected' && json_decode($row['meta_json'],true)['reject_reason']==='رسید نامعتبر', 'Reject failed.');
    $stock=$pdo->prepare('SELECT stock,inventory_version FROM products WHERE id=?'); $stock->execute([$product]); $before=$stock->fetch(); checkReceipt((int)$before['stock']===2, 'Reject restored stock.');
    OrderManagement::uploadReceipt($id,$customer,$second,null);
    checkReceipt(ReceiptStorage::resolvePath($first)===null, 'Old receipt was not deleted.');
    $get->execute([$id]); $row=$get->fetch(); checkReceipt(!isset(json_decode($row['meta_json'],true)['reject_reason']), 'Reject reason retained.');
    throwsReceipt(fn()=>OrderManagement::changeStatus($id,'shipped'));
    OrderManagement::review($id,'approve',''); throwsReceipt(fn()=>OrderManagement::review($id,'approve',''));
    $get->execute([$id]); $row=$get->fetch(); checkReceipt($row['payment_status']==='paid' && $row['status']==='paid', 'Approve failed.');
    $state=$pdo->prepare('SELECT status FROM orders WHERE id=?'); $state->execute([$id]); checkReceipt($state->fetchColumn()==='processing', 'Approval did not enter processing.');
    OrderManagement::changeStatus($id,'refunded'); throwsReceipt(fn()=>OrderManagement::changeStatus($id,'refunded'));
    $get->execute([$id]); $row=$get->fetch(); checkReceipt($row['payment_status']==='refunded' && $row['status']==='refunded', 'Refund payment status incorrect.');
    $state=$pdo->prepare('SELECT stock_state FROM orders WHERE id=?'); $state->execute([$id]); checkReceipt($state->fetchColumn()==='restored', 'Stock state not restored.');
    $stock->execute([$product]); $after=$stock->fetch(); checkReceipt((int)$after['stock']===3 && (int)$after['inventory_version']===(int)$before['inventory_version']+1, 'Refund restoration incorrect.');
    $insert->execute(['RECEIPT-TEST-2',$customer]); $legacy=(int)$pdo->lastInsertId(); $orders[]=$legacy;
    $pdo->prepare("UPDATE orders SET stock_state='none' WHERE id=?")->execute([$legacy]);
    OrderManagement::changeStatus($legacy,'cancelled'); throwsReceipt(fn()=>OrderManagement::changeStatus($legacy,'processing'));
    $stock->execute([$product]); checkReceipt((int)$stock->fetch()['stock']===3, 'Legacy order changed stock.');
    // Competing cancellations of the same deducted order may restore it only once.
    $insert->execute(['RECEIPT-TEST-3',$customer]); $racing=(int)$pdo->lastInsertId(); $orders[]=$racing;
    $stmt=$pdo->prepare("INSERT INTO order_items(order_id,product_id,product_name,quantity,unit_price_toman,line_total_toman) VALUES(?,?,'Test',1,100,100)"); $stmt->execute([$racing,$product]);
    unset($stmt,$insert,$get,$stock,$state); Database::$pdo = null; $pdo = null;
    $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
    if (!is_array($pair)) throw new RuntimeException('Socket pair failed.');
    $pid = pcntl_fork(); if ($pid < 0) throw new RuntimeException('Fork failed.');
    if ($pid === 0) {
        fclose($pair[0]); Database::$pdo = connectionReceipt(); fwrite($pair[1], "ready\n"); fgets($pair[1]);
        try { OrderManagement::changeStatus($racing,'cancelled'); fwrite($pair[1], "success\n"); }
        catch (DomainException) { fwrite($pair[1], "rejected\n"); }
        catch (Throwable $e) { fwrite($pair[1], 'error:' . get_class($e) . "\n"); }
        fclose($pair[1]); exit(0);
    }
    fclose($pair[1]); checkReceipt(fgets($pair[0]) === "ready\n", 'Worker did not start.');
    $pdo=connectionReceipt(); Database::$pdo=$pdo; fwrite($pair[0], "go\n");
    try { OrderManagement::changeStatus($racing,'cancelled'); $parentResult='success'; }
    catch (DomainException) { $parentResult='rejected'; }
    $childResult=trim((string)fgets($pair[0])); fclose($pair[0]); pcntl_waitpid($pid,$status);
    checkReceipt(pcntl_wifexited($status) && pcntl_wexitstatus($status)===0 && in_array($childResult,['success','rejected'],true) && $childResult!==$parentResult, 'Concurrent cancellation failed.');
    $stock=$pdo->prepare('SELECT stock,inventory_version FROM products WHERE id=?'); $stock->execute([$product]); $after=$stock->fetch();
    checkReceipt((int)$after['stock']===4 && (int)$after['inventory_version']===2, 'Concurrent cancellation restored stock more than once.');
    echo "PASS: receipt storage, payment review, transitions and inventory restoration.\n";
} finally {
    if (!$pdo) $pdo = connectionReceipt();
    foreach ($orders as $order) $pdo->prepare('DELETE FROM orders WHERE id=?')->execute([$order]);
    if ($customer) $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$customer]);
    if ($product) $pdo->prepare('DELETE FROM products WHERE id=?')->execute([$product]);
    if ($category) $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$category]);
    foreach ($files as $file) ReceiptStorage::deleteFile($file);
    if (is_string($tmp)) @unlink($tmp);
}
