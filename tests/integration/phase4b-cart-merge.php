<?php
declare(strict_types=1);

$dsn=getenv('PHASE4B_MYSQL_DSN');$user=getenv('PHASE4A_MYSQL_USER');$password=getenv('PHASE4A_MYSQL_PASSWORD');
if(!is_string($dsn)||!preg_match('/(?:^|;)dbname=(gisoo_phase4b_test_[A-Za-z0-9_]+)(?:;|$)/',$dsn)||getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE')!=='YES'){fwrite(STDERR,"Refusing non-test database.\n");exit(2);}
final class Database{public static ?PDO $connection=null;public static function connection():?PDO{return self::$connection;}}
function ensureCartTest(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
require dirname(__DIR__,2).'/src/helpers.php';
require dirname(__DIR__,2).'/src/models/Cart.php';
$pdo=new PDO($dsn,(string)$user,(string)$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);Database::$connection=$pdo;
$categoryIds=[];$productIds=[];$userIds=[];$cartIds=[];
try{
    foreach([['phase4b-cart-active',1],['phase4b-cart-off',0]] as [$slug,$active]){$s=$pdo->prepare('INSERT INTO categories(name,slug,is_active) VALUES(:name,:slug,:active)');$s->execute([':name'=>$slug,':slug'=>$slug,':active'=>$active]);$categoryIds[$slug]=(int)$pdo->lastInsertId();}
    foreach([
        ['CART-ACTIVE',$categoryIds['phase4b-cart-active'],1,10],
        ['CART-OOS',$categoryIds['phase4b-cart-active'],1,0],
        ['CART-INACTIVE',$categoryIds['phase4b-cart-active'],0,5],
        ['CART-HIDDEN-CAT',$categoryIds['phase4b-cart-off'],1,5],
        ['CART-OVERFLOW',$categoryIds['phase4b-cart-active'],1,10],
    ] as [$sku,$cat,$active,$stock]){$s=$pdo->prepare('INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active) VALUES(:cat,:name,:slug,:sku,1000,:stock,:active)');$s->execute([':cat'=>$cat,':name'=>$sku,':slug'=>strtolower($sku),':sku'=>$sku,':stock'=>$stock,':active'=>$active]);$productIds[$sku]=(int)$pdo->lastInsertId();}
    foreach(['09129990001','09129990002'] as $mobile){$s=$pdo->prepare("INSERT INTO users(name,mobile,role,is_active) VALUES('Phase 4B cart test',:mobile,'customer',1)");$s->execute([':mobile'=>$mobile]);$userIds[]=(int)$pdo->lastInsertId();}
    $insertCart=$pdo->prepare('INSERT INTO carts(user_id,session_id) VALUES(:user,:session)');
    $insertCart->execute([':user'=>null,':session'=>'p4b-guest-source']);$guestCart=(int)$pdo->lastInsertId();
    $insertCart->execute([':user'=>$userIds[0],':session'=>'p4b-user-cart']);$userCart=(int)$pdo->lastInsertId();
    $insertCart->execute([':user'=>null,':session'=>'p4b-overflow-guest']);$overflowGuest=(int)$pdo->lastInsertId();
    $insertCart->execute([':user'=>$userIds[1],':session'=>'p4b-overflow-user']);$overflowUser=(int)$pdo->lastInsertId();
    $insertItem=$pdo->prepare('INSERT INTO cart_items(cart_id,product_id,quantity,unit_price_toman) VALUES(:cart,:product,:quantity,1000)');
    $insertItem->execute([':cart'=>$guestCart,':product'=>$productIds['CART-ACTIVE'],':quantity'=>2]);
    $insertItem->execute([':cart'=>$guestCart,':product'=>$productIds['CART-OOS'],':quantity'=>3]);
    $insertItem->execute([':cart'=>$guestCart,':product'=>$productIds['CART-INACTIVE'],':quantity'=>1]);
    $insertItem->execute([':cart'=>$guestCart,':product'=>$productIds['CART-HIDDEN-CAT'],':quantity'=>2]);
    $insertItem->execute([':cart'=>$userCart,':product'=>$productIds['CART-ACTIVE'],':quantity'=>1]);
    $insertItem->execute([':cart'=>$overflowGuest,':product'=>$productIds['CART-OVERFLOW'],':quantity'=>1]);
    $insertItem->execute([':cart'=>$overflowUser,':product'=>$productIds['CART-OVERFLOW'],':quantity'=>4294967295]);

    ini_set('session.save_path',sys_get_temp_dir());session_id('phase4b-cart-session-'.bin2hex(random_bytes(8)));session_start();
    $_SESSION['user_id']=$userIds[0];
    ensureCartTest(Cart::mergeGuestInto($userIds[0],'p4b-guest-source'),'Normal guest cart merge should succeed.');
    $q=$pdo->prepare('SELECT product_id,quantity FROM cart_items WHERE cart_id=:cart');$q->execute([':cart'=>$userCart]);$merged=[];foreach($q->fetchAll() as $r)$merged[(int)$r['product_id']]=(int)$r['quantity'];
    ensureCartTest(($merged[$productIds['CART-ACTIVE']]??0)===3,'Overlapping active item quantities should sum exactly.');
    ensureCartTest(($merged[$productIds['CART-OOS']]??0)===3,'Out-of-stock guest line must not be discarded or clamped.');
    ensureCartTest(($merged[$productIds['CART-INACTIVE']]??0)===1,'Inactive-product guest line must not be discarded.');
    ensureCartTest(($merged[$productIds['CART-HIDDEN-CAT']]??0)===2,'Inactive-category guest line must not be discarded.');
    ensureCartTest(Cart::countForCurrentKey()===9,'Authenticated count must reflect all retained merged quantities.');
    $viewItems=Cart::items();$hidden=array_values(array_filter($viewItems,static fn($item)=>empty($item['is_catalog_visible'])));
    ensureCartTest(count($hidden)===2,'Inactive product/category lines should remain in data but be catalog-redacted.');
    $guestStillExists=$pdo->prepare('SELECT COUNT(*) FROM carts WHERE id=:id AND user_id IS NULL');$guestStillExists->execute([':id'=>$guestCart]);
    ensureCartTest((int)$guestStillExists->fetchColumn()===0,'Fully merged source cart should be removed only after transaction commit.');

    $_SESSION['user_id']=$userIds[1];
    $mergeOk=Cart::mergeGuestInto($userIds[1],'p4b-overflow-guest');
    ensureCartTest($mergeOk===false,'Overflow failure should be visible to login flow.');
    ensureCartTest(isset($_SESSION['_pending_guest_cart_session_ids'])&&in_array('p4b-overflow-guest',$_SESSION['_pending_guest_cart_session_ids'],true),'Failed merge source key must remain retryable in session.');
    $sourceCount=$pdo->prepare('SELECT COUNT(*) FROM cart_items WHERE cart_id=:cart');$sourceCount->execute([':cart'=>$overflowGuest]);
    ensureCartTest((int)$sourceCount->fetchColumn()===1,'Failed merge must leave guest source rows intact.');
    $pdo->prepare('UPDATE cart_items SET quantity=2 WHERE cart_id=:cart')->execute([':cart'=>$overflowUser]);
    $resolved=Cart::resolveCart(false);
    ensureCartTest(is_array($resolved)&&Cart::countForCurrentKey()===3,'Pending merge should retry and combine all quantities when storage is available.');
    ensureCartTest(!isset($_SESSION['_pending_guest_cart_session_ids']),'Successful retry should clear the pending notice/alias.');
    session_write_close();
}finally{
    foreach($cartIds as $id)$pdo->prepare('DELETE FROM carts WHERE id=:id')->execute([':id'=>$id]);
    $pdo->exec("DELETE FROM carts WHERE session_id IN ('p4b-guest-source','p4b-user-cart','p4b-overflow-guest','p4b-overflow-user')");
    foreach($productIds as $id)$pdo->prepare('DELETE FROM products WHERE id=:id')->execute([':id'=>$id]);
    foreach($userIds as $id)$pdo->prepare('DELETE FROM users WHERE id=:id')->execute([':id'=>$id]);
    foreach($categoryIds as $id)$pdo->prepare('DELETE FROM categories WHERE id=:id')->execute([':id'=>$id]);
}
echo "Phase 4B guest-cart merge passed: overlapping, out-of-stock, inactive and hidden lines retained; failed merge was retryable and lossless.\n";
