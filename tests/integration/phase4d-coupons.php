<?php

declare(strict_types=1);
$dsn=getenv('PHASE4B_MYSQL_DSN'); $user=getenv('PHASE4A_MYSQL_USER'); $password=getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE')!=='YES' || !is_string($dsn) || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/',$dsn) || !is_string($user) || !is_string($password)) throw new RuntimeException('Requires authorized disposable DB.');
final class Database { public static ?PDO $connection=null; public static function connection(): ?PDO { return self::$connection; } }
function config(string $key, mixed $default=null): mixed { return $default; }
function final_price(array $row): int { $sale=(int)($row['sale_price_toman'] ?? 0); $price=(int)$row['price_toman']; return $sale>0 && $sale<$price ? $sale : $price; }
function toman(int $value): string { return number_format($value).' تومان'; }
$root=dirname(__DIR__,2);
foreach (['SettingsOrderLock','Setting','Cart','Coupon','Checkout','AdminSettings','Order'] as $model) require $root.'/src/models/'.$model.'.php';
function assertCoupon(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function rejectCoupon(callable $fn,string $class=DomainException::class): void {
    try { $fn(); } catch (Throwable $e) { if ($e instanceof $class) return; throw $e; }
    throw new RuntimeException('Expected exception '.$class);
}
function couponInput(string $code): array { return ['code'=>$code,'type'=>'percent','value'=>'20','min_order_toman'=>'0','max_uses'=>'1','starts_at'=>'','ends_at'=>'','is_active'=>'1']; }
$pdo=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); Database::$connection=$pdo;
$keys=['sales_enabled','card_number','card_owner','shipping_post_cost']; $saved=[];
foreach($keys as $key) { $stmt=$pdo->prepare('SELECT value_json FROM settings WHERE `key`=?'); $stmt->execute([$key]); $saved[$key]=$stmt->fetchColumn(); }
$category=$product=$customer=0; $couponIds=[];
try {
    assertCoupon(Coupon::normalizeCode(' aب۱۲ ') === 'Aب12','Digit normalization failed.');
    assertCoupon(Coupon::calculateDiscount('percent',33,101)===33,'Percentage rounding failed.');
    assertCoupon(Coupon::calculateDiscount('percent',100,PHP_INT_MAX)===PHP_INT_MAX,'Percentage overflow.');
    assertCoupon(Coupon::calculateDiscount('fixed',500,100)===100,'Fixed discount not capped.');
    rejectCoupon(fn()=>Coupon::save($pdo,couponInput('!bad')));
    rejectCoupon(fn()=>Coupon::save($pdo,array_replace(couponInput('P4D-INVALID'),['value'=>'101'])));
    rejectCoupon(fn()=>Coupon::save($pdo,array_replace(couponInput('P4D-INVALID'),['starts_at'=>'2026-12-20T10:00','ends_at'=>'2026-12-19T10:00'])));
    rejectCoupon(fn()=>Coupon::save($pdo,array_replace(couponInput('P4D-INVALID'),['starts_at'=>'2026-02-30T10:00'])));
    $dated=Coupon::save($pdo,array_replace(couponInput('P4D-DATED'),['starts_at'=>'2026-12-19T10:00','ends_at'=>'2026-12-20 10:00:05'])); $couponIds[]=$dated;
    $datedRow=Coupon::findById($pdo,$dated);
    assertCoupon($datedRow['starts_at']==='2026-12-19 10:00:00' && $datedRow['ends_at']==='2026-12-20 10:00:05','Date conversion failed.');
    rejectCoupon(fn()=>Coupon::save($pdo,array_replace(couponInput('P4D-DATED-INVALID'),['starts_at'=>"2026-01-01\0T00:00"])));
    $id=Coupon::save($pdo,couponInput(' p4d-test۱۲ ')); $couponIds[]=$id;
    rejectCoupon(fn()=>Coupon::save($pdo,couponInput('P4D-TEST12')));
    assertCoupon(Coupon::findById($pdo,$id)['code']==='P4D-TEST12','Code not normalized.');
    $set=$pdo->prepare('UPDATE coupons SET is_active=?,starts_at=?,ends_at=?,min_order_toman=?,used_count=? WHERE id=?');
    $set->execute([0,null,null,0,0,$id]); assertCoupon(!Coupon::evaluate($pdo,'p4d-test12',100)['ok'],'Inactive coupon accepted.');
    $pdo->prepare('UPDATE coupons SET is_active=1,starts_at=NOW()+INTERVAL 1 DAY WHERE id=?')->execute([$id]); assertCoupon(!Coupon::evaluate($pdo,'p4d-test12',100)['ok'],'Future coupon accepted.');
    $pdo->prepare('UPDATE coupons SET starts_at=NULL,ends_at=NOW()-INTERVAL 1 DAY WHERE id=?')->execute([$id]); assertCoupon(!Coupon::evaluate($pdo,'p4d-test12',100)['ok'],'Expired coupon accepted.');
    $set->execute([1,null,null,101,0,$id]); assertCoupon(!Coupon::evaluate($pdo,'p4d-test12',100)['ok'],'Minimum not enforced.');
    $set->execute([1,null,null,0,1,$id]); assertCoupon(!Coupon::evaluate($pdo,'p4d-test12',100)['ok'],'Capacity not enforced.');
    rejectCoupon(fn()=>Coupon::save($pdo,array_replace(couponInput('P4D-TEST12'),['id'=>$id,'max_uses'=>'0'])));
    $pdo->prepare('UPDATE coupons SET used_count=2,max_uses=3 WHERE id=?')->execute([$id]);
    rejectCoupon(fn()=>Coupon::save($pdo,array_replace(couponInput('P4D-TEST12'),['id'=>$id,'max_uses'=>'1'])));
    $set->execute([1,null,null,0,0,$id]);
    $pdo->prepare('UPDATE coupons SET max_uses=1 WHERE id=?')->execute([$id]);
    foreach (['sales_enabled'=>true,'card_number'=>'1234567890123456','card_owner'=>'Test Owner','shipping_post_cost'=>25] as $key=>$value) Setting::set($key,$value);
    $pdo->exec("INSERT INTO categories(name,slug,is_active) VALUES('Coupon test','phase4d-coupon-test',1)"); $category=(int)$pdo->lastInsertId();
    $stmt=$pdo->prepare("INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active) VALUES(?,'Coupon test','phase4d-coupon-test','P4D-COUPON-TEST',100,3,1)"); $stmt->execute([$category]); $product=(int)$pdo->lastInsertId();
    $pdo->exec("INSERT INTO users(mobile) VALUES('09128880091')"); $customer=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO carts(user_id,session_id) VALUES(?,'phase4d-coupon-user')")->execute([$customer]); $cart=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO cart_items(cart_id,product_id,quantity,unit_price_toman) VALUES(?,?,1,100)')->execute([$cart,$product]);
    $address=['recipient_name'=>'Test User','recipient_mobile'=>'09128880091','province'=>'تهران','city'=>'تهران','address_line'=>'Test address','postal_code'=>'','note'=>''];
    $preview=Checkout::rememberShippingPreview($customer,$address,['subtotal'=>100,'shipping_method'=>'post','shipping_toman'=>25,'items'=>[['product_id'=>$product,'quantity'=>1,'unit_price_toman'=>100]]]);
    $previewQuote=Checkout::shippingPreviewQuote($preview,$customer);
    assertCoupon($previewQuote['coupon_code']==='' && $previewQuote['discount_toman']===0,'Legacy preview defaults changed.');
    $_SESSION['_checkout_shipping_preview']['quote']['discount_toman']='20';
    assertCoupon(Checkout::shippingPreviewQuote($preview,$customer)===null,'Malformed quote accepted.');
    $quote=['subtotal'=>100,'shipping_method'=>'post','shipping_toman'=>25,'items'=>[['product_id'=>$product,'quantity'=>1,'unit_price_toman'=>100]],'coupon_code'=>'p4d-test12','discount_toman'=>20];
    rejectCoupon(fn()=>Order::createFromCart($customer,$address,array_replace($quote,['discount_toman'=>19])),OrderQuoteChangedException::class);
    rejectCoupon(fn()=>Order::createFromCart($customer,$address,array_replace($quote,['coupon_code'=>'','discount_toman'=>20])),OrderQuoteChangedException::class);
    assertCoupon((int)Coupon::findById($pdo,$id)['used_count']===0,'Failed quote consumed coupon.');
    $created=Order::createFromCart($customer,$address,$quote);
    $stmt=$pdo->prepare('SELECT o.discount_toman,o.total_toman,o.status,o.payment_status,p.meta_json FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.id=?'); $stmt->execute([$created['id']]); $row=$stmt->fetch(); $meta=json_decode($row['meta_json'],true);
    assertCoupon((int)$row['discount_toman']===20 && (int)$row['total_toman']===105 && $row['status']==='awaiting_payment' && $row['payment_status']==='unpaid' && $meta['coupon_code']==='P4D-TEST12' && (int)$meta['coupon_id']===$id,'Discount order incorrect.');
    assertCoupon((int)Coupon::findById($pdo,$id)['used_count']===1,'Coupon usage not incremented.');
    $pdo->prepare('INSERT INTO cart_items(cart_id,product_id,quantity,unit_price_toman) VALUES(?,?,1,100)')->execute([$cart,$product]);
    rejectCoupon(fn()=>Order::createFromCart($customer,$address,$quote));
    assertCoupon(Coupon::deleteIfUnused($pdo,$id)==='used','Used coupon deleted.');
    assertCoupon(Coupon::toggleActive($pdo,$id)===false && Coupon::toggleActive($pdo,$id)===true,'Toggle failed.');
    $unused=Coupon::save($pdo,couponInput('P4D-UNUSED')); $couponIds[]=$unused;
    assertCoupon(Coupon::deleteIfUnused($pdo,$unused)==='deleted' && Coupon::deleteIfUnused($pdo,$unused)==='not_found','Unused deletion failed.');
    echo "PASS: coupon validation, evaluation, checkout transaction and management.\n";
} finally {
    if ($customer) { $pdo->prepare('DELETE FROM orders WHERE user_id=?')->execute([$customer]); $pdo->prepare('DELETE FROM carts WHERE user_id=?')->execute([$customer]); $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$customer]); }
    if ($product) $pdo->prepare('DELETE FROM products WHERE id=?')->execute([$product]);
    if ($category) $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$category]);
    foreach ($couponIds as $id) $pdo->prepare('DELETE FROM coupons WHERE id=?')->execute([$id]);
    foreach($saved as $key=>$value) {
        if ($value === false) $pdo->prepare('DELETE FROM settings WHERE `key`=?')->execute([$key]);
        else $pdo->prepare('INSERT INTO settings (`key`,value_json) VALUES (?,?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)')->execute([$key,$value]);
    }
    Setting::invalidateCache();
}
