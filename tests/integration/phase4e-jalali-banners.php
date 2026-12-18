<?php
declare(strict_types=1);
$dsn=getenv('PHASE4B_MYSQL_DSN'); $user=getenv('PHASE4A_MYSQL_USER'); $password=getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE')!=='YES' || !is_string($dsn) || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/',$dsn) || !is_string($user) || !is_string($password)) throw new RuntimeException('Requires authorized disposable DB.');
function config(string $key,mixed $default=null): mixed { global $dsn,$user,$password; return match($key) { 'db.dsn'=>$dsn, 'db.user'=>$user,'db.pass'=>$password,default=>$default }; }
$root=dirname(__DIR__,2); require $root.'/src/db.php'; require $root.'/src/helpers.php';
foreach (['Checkout','Coupon','ProductImageStorage','ProductImageWriteTransaction','HomepageAdmin'] as $model) require $root.'/src/models/'.$model.'.php';
function assert4e(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function reject4e(callable $fn): void { try { $fn(); } catch (DomainException) { return; } throw new RuntimeException('Expected invalid date'); }
$pairs=[[[2024,3,20],[1403,1,1]],[[2025,3,20],[1403,12,30]],[[2025,3,21],[1404,1,1]],[[2026,3,20],[1404,12,29]],[[2026,3,21],[1405,1,1]],[[2026,12,16],[1405,9,25]],[[2029,3,20],[1408,1,1]],[[2030,3,20],[1408,12,30]]];
foreach ($pairs as [$g,$j]) { assert4e(Jalali::toJalali(...$g)===$j,'Gregorian to Jalali'); assert4e(Jalali::toGregorian(...$j)===$g,'Jalali to Gregorian'); }
foreach ([1403=>true,1404=>false,1405=>false,1408=>true] as $year=>$expected) assert4e(Jalali::isLeap($year)===$expected,'Leap year');
foreach (['1405/09/25 22:47'=>'2026-12-16 22:47:00','۱۴۰۵-۰۹-۲۵ ۲۲:۴۷:۳۰'=>'2026-12-16 22:47:30','2026-12-19T10:00'=>'2026-12-19 10:00:00'] as $raw=>$expected) assert4e(Jalali::parseDateTime($raw)===$expected,'Date parse');
foreach (['1404/12/30 10:00','1405/07/31 10:00','1405/13/01 10:00','1405/09/25 25:00','2026-02-30',"1405/09/25\0 12:00"] as $raw) reject4e(fn()=>Jalali::parseDateTime($raw));
$formatted=Jalali::formatDateTime('2026-12-16 22:47:00'); foreach (['۱۴۰۵','۲۵','آذر','۲۲:۴۷'] as $part) assert4e(str_contains($formatted,$part),'Date format'); assert4e(!str_contains($formatted,'2026'),'Gregorian visible');
assert4e(Jalali::formatDateTime('2026-12-16T19:17:00Z')===$formatted,'Timezone conversion');
$pdo=Database::connection(); assert4e($pdo instanceof PDO,'Database connection'); assert4e($pdo->query('SELECT @@session.time_zone')->fetchColumn()==='+03:30','MySQL timezone');
$category=$product=$coupon=0; $tag=strtoupper(bin2hex(random_bytes(6)));
try {
    $coupon=Coupon::save($pdo,['code'=>'P4E-'.$tag,'type'=>'percent','value'=>'10','starts_at'=>'1405/09/25 22:47','ends_at'=>'1405/09/26 22:47','is_active'=>'1']);
    assert4e(Coupon::findById($pdo,$coupon)['starts_at']==='2026-12-16 22:47:00','Coupon persistence');
    $pdo->prepare('INSERT INTO categories(name,slug,is_active) VALUES(?,?,1)')->execute(['Jalali test','jalali-'.strtolower($tag)]); $category=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO products(category_id,name,slug,sku,price_toman,sale_price_toman,stock,is_active) VALUES(?,?,?,?,1000,700,3,1)')->execute([$category,'Test','jalali-'.strtolower($tag),'P4E-'.$tag]); $product=(int)$pdo->lastInsertId();
    $deal=HomepageAdmin::saveDeal($pdo,['product_id'=>$product,'starts_at'=>'1405/09/25 22:47','ends_at'=>'1405/09/26 22:47','is_active'=>'1']);
    assert4e(HomepageAdmin::findDeal($pdo,$deal)['starts_at']==='2026-12-16 22:47:00','Deal persistence');
    $homeBanners=[['title'=>'Test','image'=>'icons/test.svg','link'=>'/products'],['title'=>'Second','image'=>'icons/test2.svg','link'=>'javascript:alert(1)']];
    ob_start(); require $root.'/src/views/partials/home-banner.php'; $html=ob_get_clean();
    $bannerCss = (string) file_get_contents($root.'/public/assets/css/homepage.css');
    assert4e(substr_count($html,'home-banners__slide')===2 && substr_count($html,'fetchpriority="high"')===1 && substr_count($html,'loading="lazy"')===1, 'Banner slides and loading priorities');
    assert4e(!str_contains($html,'javascript:') && !str_contains($html,'object-fit:contain') && (bool) preg_match('/\.home-banners__media img\s*\{[^}]*object-fit\s*:\s*cover\s*;/s', $bannerCss), 'Safe banner link and crop');
    $homeBanners=[['title'=>'Only','image'=>'icons/test.svg','link'=>null]]; ob_start(); require $root.'/src/views/partials/home-banner.php'; $single=ob_get_clean();
    assert4e(!str_contains($single,'data-banner-next') && str_contains($single,'fetchpriority="high"'), 'Single banner has no controls');
    $homeBanners=[]; ob_start(); require $root.'/src/views/partials/home-banner.php'; $empty=ob_get_clean();
    assert4e(trim($empty)==='', 'Empty banner rail must not render');
    echo "PASS: Jalali conversions, Tehran timezone, persistence and banners.\n";
} finally {
    if ($coupon) $pdo->prepare('DELETE FROM coupons WHERE id=?')->execute([$coupon]);
    if ($product) $pdo->prepare('DELETE FROM products WHERE id=?')->execute([$product]);
    if ($category) $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$category]);
}
