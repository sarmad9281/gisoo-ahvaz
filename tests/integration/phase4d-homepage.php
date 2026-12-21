<?php
declare(strict_types=1);
$dsn=getenv('PHASE4B_MYSQL_DSN'); $user=getenv('PHASE4A_MYSQL_USER'); $password=getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE')!=='YES' || !is_string($dsn) || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/',$dsn) || !is_string($user) || !is_string($password)) throw new RuntimeException('Requires authorized disposable DB.');
final class Database { public static ?PDO $connection=null; public static function connection(): ?PDO { return self::$connection; } }
function config(string $key,mixed $default=null): mixed { return $default; }
$root=dirname(__DIR__,2); require $root.'/src/helpers.php';
foreach (['Checkout','ProductImageStorage','ProductImageWriteTransaction','HomepageAdmin','Banner','Wishlist'] as $model) require $root.'/src/models/'.$model.'.php';
function checkHome(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function rejectHome(callable $fn): void { try { $fn(); } catch (DomainException) { return; } throw new RuntimeException('Expected DomainException'); }
$pdo=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); Database::$connection=$pdo;
$tag=bin2hex(random_bytes(6)); $banner=$highlight=$category=$product=0; $railBannerIds=[]; $seedBrandIds=[];
try {
    foreach (['/products','/category/perfume?sort=new'] as $link) checkHome(HomepageAdmin::normalizeInternalLink($link)===$link,'Valid link rejected');
    foreach (['//evil.com','https://evil.com','javascript:alert(1)','/a\\b',"/products\n"] as $link) rejectHome(fn()=>HomepageAdmin::normalizeInternalLink($link));
    rejectHome(fn()=>HomepageAdmin::parseDateTime('2026-02-30T12:00')); checkHome(HomepageAdmin::normalizeSortOrder('۱۲')===12,'Digits');
    $b=['title'=>'Test '.$tag,'position'=>'hero','is_active'=>'1','sort_order'=>'0'];
    rejectHome(fn()=>HomepageAdmin::saveBanner($pdo,$b,null));
    rejectHome(fn()=>HomepageAdmin::saveBanner($pdo,array_replace($b,['position'=>'bad']),'test.jpg'));
    rejectHome(fn()=>HomepageAdmin::saveBanner($pdo,array_replace($b,['starts_at'=>'2026-12-20T00:00','ends_at'=>'2026-12-19T00:00']),'test.jpg'));
    $banner=HomepageAdmin::saveBanner($pdo,$b,'test.jpg'); HomepageAdmin::saveBanner($pdo,$b+['id'=>$banner],null);
    checkHome(HomepageAdmin::findBanner($pdo,$banner)['image']==='test.jpg','Image not retained');
    $pdo->prepare('UPDATE banners SET starts_at=NOW()+INTERVAL 1 DAY WHERE id=?')->execute([$banner]); $found=Banner::byPosition('hero'); checkHome(!$found || (int)$found['id']!==$banner,'Future banner visible');
    $pdo->prepare('UPDATE banners SET starts_at=NULL,ends_at=NOW()-INTERVAL 1 DAY WHERE id=?')->execute([$banner]); $found=Banner::byPosition('hero'); checkHome(!$found || (int)$found['id']!==$banner,'Expired banner visible');
    checkHome(HomepageAdmin::toggleBanner($pdo,$banner)===false && HomepageAdmin::toggleBanner($pdo,$banner)===true,'Banner toggle');
    checkHome(HomepageAdmin::deleteBanner($pdo,$banner),'Banner delete'); $banner=0;
    $insertRail=$pdo->prepare('INSERT INTO banners(title,image,position,is_active,sort_order,starts_at,ends_at) VALUES(?,?,?,?,?,?,?)');
    for ($i=0;$i<14;$i++) {
        $insertRail->execute(['Rail '.$tag.' '.$i,'test.jpg',$i%2 ? 'promo' : 'hero',1,-1000+intdiv($i,2),null,null]);
        $railBannerIds[]=(int)$pdo->lastInsertId();
    }
    foreach ([[1,'2099-01-01 00:00:00',null],[1,null,'2000-01-01 00:00:00'],[0,null,null]] as [$active,$start,$end]) {
        $insertRail->execute(['Hidden '.$tag,'test.jpg','promo',$active,-2000,$start,$end]);
        $railBannerIds[]=(int)$pdo->lastInsertId();
    }
    $activeRail=Banner::activeAll(); $ids=array_map(static fn($row)=>(int)$row['id'],$activeRail);
    checkHome($ids===array_slice($railBannerIds,0,12),'Active banners must mix positions, exclude scheduled/inactive entries, order by sort/id and cap at 12.');
    foreach ($railBannerIds as $railId) $pdo->prepare('DELETE FROM banners WHERE id=?')->execute([$railId]); $railBannerIds=[];
    $hadBrands=(int)$pdo->query("SELECT COUNT(*) FROM banners WHERE position='brands'")->fetchColumn();
    Banner::seedBrands($pdo); Banner::seedBrands($pdo);
    $brandRows=$pdo->query("SELECT id,title,link,image FROM banners WHERE position='brands' ORDER BY sort_order,id")->fetchAll();
    if ($hadBrands===0) {
        checkHome(count($brandRows)===4, 'Expected four idempotent default brands');
        foreach ($brandRows as $brand) $seedBrandIds[]=(int)$brand['id'];
        checkHome(array_column($brandRows,'title')===['سیسپرسا','اورموس','ریوایوال','نو آکنه'], 'Brand seed order');
        checkHome(array_column($brandRows,'image')===array_column(Banner::brandDefaults(),'image'), 'Brand logo seed');
        $pdo->prepare('UPDATE banners SET image=? WHERE id=?')->execute(['', $brandRows[0]['id']]);
        $pdo->prepare('UPDATE banners SET image=? WHERE id=?')->execute(['uploads/custom-logo.png', $brandRows[1]['id']]);
        Banner::seedBrands($pdo);
        $updated=$pdo->query("SELECT image FROM banners WHERE position='brands' ORDER BY sort_order,id")->fetchAll(PDO::FETCH_COLUMN);
        checkHome($updated[0]===Banner::brandDefaults()[0]['image'] && $updated[1]==='uploads/custom-logo.png', 'Upgrade blank logos without overwriting custom logos');
    }
    checkHome(HomepageAdmin::normalizeBrandLink('/products?brand='.rawurlencode('اورموس'))==='/products?brand='.rawurlencode('اورموس'), 'Brand link');
    foreach (['/products?brand=evil','/products?brand=اورموس&sort=new','https://evil.example/'] as $bad) rejectHome(fn()=>HomepageAdmin::normalizeBrandLink($bad));
    checkHome(!array_filter(Banner::activeAll(),static fn($b)=>($b['position']??'')==='brands'), 'Brands must not enter banner carousel');
    $highlight=HomepageAdmin::saveHighlight($pdo,['title'=>'Test '.$tag,'is_active'=>'1'],'cover.jpg');
    for ($i=0;$i<10;$i++) HomepageAdmin::addStory($pdo,$highlight,'story'.$i.'.jpg',null,$i);
    rejectHome(fn()=>HomepageAdmin::addStory($pdo,$highlight,'extra.jpg',null,0));
    $stories=HomepageAdmin::storiesForHighlight($pdo,$highlight); checkHome(count($stories)===10,'Story count');
    checkHome(HomepageAdmin::deleteStory($pdo,$highlight,(int)$stories[0]['id']),'Story deletion');
    checkHome(HomepageAdmin::deleteHighlight($pdo,$highlight),'Highlight deletion'); checkHome(!HomepageAdmin::storiesForHighlight($pdo,$highlight),'Story cascade'); $highlight=0;
    $pdo->prepare('INSERT INTO categories(name,slug,is_active) VALUES(?,?,1)')->execute(['Test','homepage-'.$tag]); $category=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active) VALUES(?,?,?,?,1000,3,1)')->execute([$category,'Test','homepage-'.$tag,'HOME-'.$tag]); $product=(int)$pdo->lastInsertId();
    $d=['product_id'=>$product,'starts_at'=>'2026-01-01T00:00','ends_at'=>'2027-01-01T00:00','is_active'=>'1'];
    rejectHome(fn()=>HomepageAdmin::saveDeal($pdo,array_replace($d,['sale_price_toman'=>'1000'])));
    rejectHome(fn()=>HomepageAdmin::saveDeal($pdo,array_replace($d,['sale_price_toman'=>'700','ends_at'=>$d['starts_at']])));
    $deal=HomepageAdmin::saveDeal($pdo,array_replace($d,['sale_price_toman'=>'700'])); checkHome((int)HomepageAdmin::findDeal($pdo,$deal)['discount_percent']===30,'Percent incorrect');
    checkHome((int)$pdo->query('SELECT sale_price_toman FROM products WHERE id='.(int)$product)->fetchColumn()===700,'Sale price was not saved on product');
    HomepageAdmin::saveDeal($pdo,array_replace($d,['id'=>$deal,'sale_price_toman'=>'0']));
    $zero=$pdo->query('SELECT sale_price_toman, price_toman FROM products WHERE id='.(int)$product)->fetch(PDO::FETCH_ASSOC);
    checkHome($zero['sale_price_toman']===null && final_price($zero)===1000 && (int)HomepageAdmin::findDeal($pdo,$deal)['discount_percent']===0,'Zero must mean no discount');
    rejectHome(fn()=>HomepageAdmin::saveDeal($pdo,array_replace($d,['sale_price_toman'=>'700']))); checkHome(HomepageAdmin::toggleDeal($pdo,$deal)===false && HomepageAdmin::toggleDeal($pdo,$deal)===true,'Deal toggle'); checkHome(HomepageAdmin::deleteDeal($pdo,$deal),'Deal delete');
    $_SESSION=[]; $isDeal=true; $isAuthenticated=false; $product=['id'=>$product,'name'=>'Test','slug'=>'test','stock'=>0,'price_toman'=>1000,'sale_price_toman'=>700,'deal_discount_percent'=>30];
    ob_start(); require $root.'/src/views/partials/home-product-card.php'; $html=ob_get_clean();
    checkHome(str_contains($html,e(toman(700))) && !str_contains($html,e(toman(490))),'Double discount');
    echo "PASS: homepage management, scheduling, stories and pricing.\n";
} finally {
    foreach ($seedBrandIds as $seedId) $pdo->prepare('DELETE FROM banners WHERE id=?')->execute([$seedId]);
    foreach ($railBannerIds as $railId) $pdo->prepare('DELETE FROM banners WHERE id=?')->execute([$railId]);
    if ($banner) $pdo->prepare('DELETE FROM banners WHERE id=?')->execute([$banner]);
    if ($highlight) $pdo->prepare('DELETE FROM homepage_highlights WHERE id=?')->execute([$highlight]);
    if (is_int($product) && $product) $pdo->prepare('DELETE FROM products WHERE id=?')->execute([$product]);
    elseif (is_array($product) && !empty($product['id'])) $pdo->prepare('DELETE FROM products WHERE id=?')->execute([$product['id']]);
    if ($category) $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$category]);
}
