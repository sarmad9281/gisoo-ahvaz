<?php
declare(strict_types=1);
$dsn=getenv('PHASE4B_MYSQL_DSN'); $user=getenv('PHASE4A_MYSQL_USER'); $password=getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE')!=='YES' || !is_string($dsn) || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/',$dsn) || !is_string($user) || !is_string($password)) throw new RuntimeException('Requires authorized disposable DB.');
final class Database { public static ?PDO $pdo=null; public static function connection(): ?PDO { return self::$pdo; } }
function config(string $key,mixed $default=null): mixed { return $default; }
function final_price(array $row): int { $p=(int)$row['price_toman'];$s=(int)($row['sale_price_toman']??0);return $s>0&&$s<$p?$s:$p; }
$root=dirname(__DIR__,2);foreach(['SettingsOrderLock','Setting','Cart','Coupon','Checkout','AdminSettings','Order','ReceiptStorage','ProductImageStorage'] as $model) require $root.'/src/models/'.$model.'.php';
function assert4f(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
$pdo=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); Database::$pdo=$pdo;
$settings=[];foreach(['sales_enabled','card_number','card_owner','shipping_post_cost'] as $k){$s=$pdo->prepare('SELECT value_json FROM settings WHERE `key`=?');$s->execute([$k]);$settings[$k]=$s->fetchColumn();}
$category=$product=$customer=0;$filename=null;$tmp=tempnam(sys_get_temp_dir(),'p4f');$tag=bin2hex(random_bytes(4));
try {
 assert4f(ReceiptStorage::MAX_UPLOAD_BYTES===1572864 && ProductImageStorage::MAX_UPLOAD_BYTES===5242880,'limits');
 file_put_contents($tmp,str_repeat('x',1572865));try{ReceiptStorage::encodeUploadedTemp($tmp);throw new LogicException('oversize accepted');}catch(RuntimeException $e){assert4f(str_contains($e->getMessage(),'۱.۵'),'oversize error');}
 $im=imagecreatetruecolor(20,20);imagejpeg($im,$tmp);imagedestroy($im);$filename=ReceiptStorage::encodeUploadedTemp($tmp);assert4f(ReceiptStorage::resolvePath($filename)!==null,'receipt storage');
 foreach(['sales_enabled'=>true,'card_number'=>'1234567890123456','card_owner'=>'Test Owner','shipping_post_cost'=>25] as $k=>$v) Setting::set($k,$v);
 $pdo->prepare('INSERT INTO categories(name,slug,is_active) VALUES(?,?,1)')->execute(['Test','p4f-'.$tag]);$category=(int)$pdo->lastInsertId();
 $pdo->prepare('INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active) VALUES(?,?,?,?,100,3,1)')->execute([$category,'Test','p4f-'.$tag,'P4F-'.$tag]);$product=(int)$pdo->lastInsertId();
 $pdo->prepare('INSERT INTO users(mobile) VALUES(?)')->execute(['09'.str_pad((string)random_int(0,999999999),9,'0',STR_PAD_LEFT)]);$customer=(int)$pdo->lastInsertId();
 $pdo->prepare('INSERT INTO carts(user_id,session_id) VALUES(?,?)')->execute([$customer,'p4f-'.$tag]);$cart=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO cart_items(cart_id,product_id,quantity,unit_price_toman) VALUES(?,?,1,100)')->execute([$cart,$product]);
 $address=['recipient_name'=>'Test User','recipient_mobile'=>'09128880091','province'=>'تهران','city'=>'تهران','address_line'=>'Test address','postal_code'=>'1234567890','note'=>''];
 $quote=['subtotal'=>100,'shipping_method'=>'post','shipping_toman'=>25,'items'=>[['product_id'=>$product,'quantity'=>1,'unit_price_toman'=>100]]];
 $token=Checkout::rememberShippingPreview($customer,$address,$quote);assert4f(Checkout::currentShippingPreview($customer)['token']===$token && Checkout::currentShippingPreview($customer+1)===null,'preview ownership');
 try{Order::createFromCart($customer,$address,$quote,'../evil.jpg');throw new LogicException('invalid filename accepted');}catch(InvalidArgumentException){} assert4f((int)$pdo->query('SELECT COUNT(*) FROM orders WHERE user_id='.$customer)->fetchColumn()===0,'invalid filename created order');
 $created=Order::createFromCart($customer,$address,$quote,$filename,'۱۲۳۴');$s=$pdo->prepare('SELECT o.status,o.payment_status,o.stock_state,p.status AS ps,p.receipt_image,p.ref_id,p.meta_json FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.id=?');$s->execute([$created['id']]);$r=$s->fetch();$meta=json_decode($r['meta_json'],true);
 assert4f($r['status']==='awaiting_payment' && $r['payment_status']==='pending' && $r['stock_state']==='deducted' && $r['ps']==='pending' && $r['receipt_image']===$filename && $r['ref_id']==='1234' && str_ends_with($meta['receipt_uploaded_at'],'+03:30'),'payment state');
 assert4f((int)$pdo->query('SELECT stock FROM products WHERE id='.$product)->fetchColumn()===2 && (int)$pdo->query('SELECT COUNT(*) FROM cart_items WHERE cart_id='.$cart)->fetchColumn()===0,'stock and cart');
 echo "PASS: receipt limits and atomic checkout.\n";
} finally {
 if($filename) ReceiptStorage::deleteFile($filename); if(is_file($tmp)) unlink($tmp);
 if($customer){$pdo->prepare('DELETE FROM orders WHERE user_id=?')->execute([$customer]);$pdo->prepare('DELETE FROM carts WHERE user_id=?')->execute([$customer]);$pdo->prepare('DELETE FROM users WHERE id=?')->execute([$customer]);}
 if($product)$pdo->prepare('DELETE FROM products WHERE id=?')->execute([$product]);if($category)$pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$category]);
 foreach($settings as $k=>$v){if($v===false)$pdo->prepare('DELETE FROM settings WHERE `key`=?')->execute([$k]);else $pdo->prepare('INSERT INTO settings (`key`,value_json) VALUES (?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)')->execute([$k,$v]);} Setting::invalidateCache();
}
