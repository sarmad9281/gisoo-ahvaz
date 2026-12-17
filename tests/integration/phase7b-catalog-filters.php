<?php
declare(strict_types=1);
$dsn=getenv('PHASE4B_MYSQL_DSN'); $user=getenv('PHASE4A_MYSQL_USER'); $password=getenv('PHASE4A_MYSQL_PASSWORD');
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE')!=='YES' || !is_string($dsn) || !preg_match('/(?:^|;)dbname=gisoo_phase4b_test_[A-Za-z0-9_]+(?:;|$)/',$dsn) || !is_string($user) || !is_string($password)) throw new RuntimeException('Requires disposable MySQL.');
final class Database { public static ?PDO $pdo=null; public static function connection(): ?PDO { return self::$pdo; } }
require dirname(__DIR__,2).'/src/models/CatalogFilter.php';
function check7b(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
$pdo=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$db='gisoo_phase7b_test_'.bin2hex(random_bytes(5)); $pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
 $pdo->exec("USE `$db`"); Database::$pdo=$pdo; $pdo->exec((string)file_get_contents(dirname(__DIR__,2).'/database/schema.sql'));
 $pdo->exec("SET SESSION sql_mode='ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
 $pdo->exec("INSERT INTO categories (name,slug,sort_order,is_active) VALUES ('A','cat-a',1,1),('B','cat-b',2,1),('Hidden','cat-hidden',3,0)");
 $stmt=$pdo->prepare('INSERT INTO products (category_id,name,slug,sku,brand,price_toman,sale_price_toman,stock,is_active,is_featured,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
 foreach ([[1,'One','one','ONE',' Brand A ',500000,300000,3,1,0,'2026-01-01 00:00:00'],[1,'Two','two','TWO','Brand B',200000,250000,0,1,1,'2026-01-02 00:00:00'],[2,'Three','three','THREE','Brand A',1000000,null,2,1,0,'2026-01-03 00:00:00'],[1,'Inactive','inactive','INACTIVE','Secret',1,null,1,0,0,'2026-01-04 00:00:00'],[3,'Hidden','hidden','HIDDEN','Secret',1,null,1,1,0,'2026-01-05 00:00:00']] as $p) $stmt->execute($p);
 $ids=$pdo->query('SELECT slug,id FROM products')->fetchAll(PDO::FETCH_KEY_PAIR);
 $attr=$pdo->prepare('INSERT INTO product_attributes(product_id,name,value) VALUES(?,?,?)');
 foreach ([['one','نوع پوست','خشک'],['one','نوع پوست','خشک'],['two','نوع پوست','چرب'],['one','پوشش‌دهی','بالا'],['two','پوشش‌دهی','بالا'],['inactive','نوع پوست','مخفی']] as [$slug,$name,$value]) $attr->execute([$ids[$slug],$name,$value]);
 $find=static fn(array $q=[],?int $cat=null)=>CatalogFilter::search($cat,CatalogFilter::parse($q,$cat===null));
 $slugs=static fn(array $r)=>array_column($r['products'],'slug');
 $all=$find(); check7b($all['base_total']===3 && count($all['products'])===3,'active scope');
 check7b(count($find([],1)['products'])===2 && CatalogFilter::activeChips('/products',CatalogFilter::parse([]),$all['facets'])===[],'category scope/chips');
 check7b(!in_array('Secret',array_column($all['facets']['brands'],'value'),true),'inactive brands');
 check7b(count($find(['brand'=>' Brand A '])['products'])===2 && count($find(['brand'=>['Brand A','Brand B']])['products'])===3,'brands');
 check7b($slugs($find(['category'=>['cat-b']]))===['three'] && count($find(['category'=>'cat-b'],1)['products'])===2,'category filter');
 check7b($slugs($find(['min_price'=>'۳۰۰٬۰۰۰','max_price'=>'1,000,000','sort'=>'cheapest']))===['one','three'],'effective range');
 $swap=CatalogFilter::parse(['min_price'=>'۱٬۰۰۰٬۰۰۰','max_price'=>'٣٠٠٬٠٠٠']); check7b($swap['min_price']===300000 && $swap['max_price']===1000000,'swapped Persian bounds');
 check7b(CatalogFilter::parse(['min_price'=>'evil'])['min_price']===null && $slugs($find(['on_sale'=>'1']))===['one'] && count($find(['in_stock'=>'1'])['products'])===2,'sale/stock');
 $f=$find(['attr'=>['نوع پوست'=>['خشک','چرب'],'پوشش‌دهی'=>['بالا']]]); check7b(count($f['products'])===2,'attribute AND/OR');
 $groups=array_column($all['facets']['attributes'],'values','name'); $skin=array_column($groups['نوع پوست'],'count','value'); check7b($skin['خشک']===1 && !isset($skin['مخفی']),'distinct facet');
 foreach (['newest'=>['three','two','one'],'popular'=>['two','three','one'],'cheapest'=>['two','one','three'],'expensive'=>['three','one','two']] as $sort=>$expected) check7b($slugs($find(['sort'=>$sort]))===$expected,'sort '.$sort);
 $bad=CatalogFilter::parse(['sort'=>['x'],'brand'=>[['x'],"\xff\xfe",'Brand A'],'min_price'=>['1'],'attr'=>['a'=>[['x']]]]); check7b($bad['sort']==='newest' && $bad['brands']===['Brand A'] && $bad['min_price']===null && !$bad['attributes'],'malformed inputs');
 $many=[]; for($i=0;$i<25;$i++) $many['field'.$i]=range(1,35); foreach($many as &$values) $values=array_map('strval',$values); unset($values); $limited=CatalogFilter::parse(['attr'=>$many]); check7b(count($limited['attributes'])<=15 && array_sum(array_map('count',$limited['attributes']))===60,'input caps');
 check7b($find(['brand'=>"x' OR 1=1 --"])['products']===[],'SQL injection');
 $state=CatalogFilter::parse(['sort'=>'popular','brand'=>['Brand A','unknown'],'in_stock'=>'1']); $chips=CatalogFilter::activeChips('/products',$state,$all['facets']); check7b(count($chips)===3 && str_contains($chips[1]['remove_url'],'Brand%20A') && str_contains($chips[1]['remove_url'],'sort=popular'),'chips keep filters');
 check7b(CatalogFilter::clearUrl('/products',$state)==='/products?sort=popular' && CatalogFilter::buildUrl('/products',CatalogFilter::parse([]))==='/products' && count(CatalogFilter::hiddenInputs($state,['sort']))===3,'URL helpers');
 Database::$pdo=null; require dirname(__DIR__,2).'/src/sample_data.php'; $sample=CatalogFilter::search(null,CatalogFilter::parse(['in_stock'=>'1'])); check7b($sample['base_total']>0 && count($sample['products'])>0,'sample fallback');
 echo "PASS: Phase 7B facets, filters, sorting, URLs and sample fallback.\n";
} finally { Database::$pdo=null; $pdo->exec("DROP DATABASE `$db`"); }
