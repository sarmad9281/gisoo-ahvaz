<?php
declare(strict_types=1);

$dsn=getenv('PHASE4B_MYSQL_DSN');$user=getenv('PHASE4A_MYSQL_USER');$password=getenv('PHASE4A_MYSQL_PASSWORD');
if(!is_string($dsn)||!preg_match('/(?:^|;)dbname=(gisoo_phase4b_test_[A-Za-z0-9_]+)(?:;|$)/',$dsn)) {fwrite(STDERR,"Refusing non-disposable Phase 4B test database.\n");exit(2);}
$pdo=new PDO($dsn,(string)$user,(string)$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$hasColumn=static function()use($pdo):bool{$q=$pdo->query("SHOW COLUMNS FROM products LIKE 'inventory_version'");return $q->fetch()!==false;};
if(!$hasColumn()){fwrite(STDERR,"Fresh test schema must include inventory_version.\n");exit(1);}
$splitSqlStatements=static function(string $sql):array {
    $statements=[];$buffer='';$quote=null;$lineComment=false;$blockComment=false;$length=strlen($sql);
    for($i=0;$i<$length;$i++){
        $char=$sql[$i];$next=$sql[$i+1]??'';
        if($lineComment){if($char==="\n"){$lineComment=false;$buffer.="\n";}continue;}
        if($blockComment){if($char==='*'&&$next==='/'){$blockComment=false;$i++;$buffer.=' ';}continue;}
        if($quote!==null){
            $buffer.=$char;
            if($char==='\\'&&$quote!=='`'&&$i+1<$length){$buffer.=$sql[++$i];continue;}
            if($char===$quote){if($next===$quote){$buffer.=$sql[++$i];}else{$quote=null;}}
            continue;
        }
        if($char==='-'&&$next==='-'&&(($sql[$i+2]??'')===''||ord($sql[$i+2])<=32)){$lineComment=true;$i++;continue;}
        if($char==='#'){$lineComment=true;continue;}
        if($char==='/'&&$next==='*'){$blockComment=true;$i++;continue;}
        if($char==="'"||$char==='"'||$char==='`'){$quote=$char;$buffer.=$char;continue;}
        if($char===';'){$statement=trim($buffer);if($statement!=='')$statements[]=$statement;$buffer='';continue;}
        $buffer.=$char;
    }
    if($quote!==null||$blockComment)throw new RuntimeException('Unterminated quote/comment in migration SQL.');
    $statement=trim($buffer);if($statement!=='')$statements[]=$statement;
    return $statements;
};
$categoryId=0;$productId=0;
try{
    $category=$pdo->prepare("INSERT INTO categories(name,slug,is_active) VALUES('Phase 4B migration test','phase4b-migration-test',1)");$category->execute();$categoryId=(int)$pdo->lastInsertId();
    $product=$pdo->prepare("INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active) VALUES(:category,'Migration data sentinel','phase4b-migration-sentinel','P4B-MIGRATION-001',1200,7,1)");
    $product->execute([':category'=>$categoryId]);$productId=(int)$pdo->lastInsertId();
    $pdo->exec('ALTER TABLE products DROP COLUMN inventory_version');
    $sql=file_get_contents(dirname(__DIR__,2).'/database/migrations/2026_12_12_0001_phase4b_inventory_version.sql');
    if(!is_string($sql)||trim($sql)==='')throw new RuntimeException('Migration file missing');
    $apply=static function()use($pdo,$sql,$splitSqlStatements):void{foreach($splitSqlStatements($sql) as $statement)$pdo->exec($statement);};
    $apply();
    if(!$hasColumn())throw new RuntimeException('Migration did not add inventory_version');
    $version=$pdo->prepare('SELECT inventory_version,stock FROM products WHERE id=:id');$version->execute([':id'=>$productId]);$row=$version->fetch();
    if(!is_array($row)||(int)$row['inventory_version']!==0||(int)$row['stock']!==7)throw new RuntimeException('Existing row data/default did not survive migration.');
    $apply(); // rerun must be a no-op
    $version->execute([':id'=>$productId]);$row=$version->fetch();
    if(!is_array($row)||(int)$row['inventory_version']!==0||(int)$row['stock']!==7)throw new RuntimeException('Migration replay changed existing data.');
    $duplicateFailed=false;
    try{$pdo->exec('ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0');}catch(PDOException){$duplicateFailed=true;}
    if(!$duplicateFailed)throw new RuntimeException('Expected duplicate-column DDL failure was not surfaced.');
    $version->execute([':id'=>$productId]);$row=$version->fetch();
    if(!is_array($row)||(int)$row['stock']!==7||(int)$row['inventory_version']!==0)throw new RuntimeException('Failed DDL changed existing product values.');
    $pdo->exec('ALTER TABLE products DROP COLUMN inventory_version'); // documented rollback
    if($hasColumn())throw new RuntimeException('Rollback did not remove concurrency token.');
    $check=$pdo->prepare('SELECT stock FROM products WHERE id=:id');$check->execute([':id'=>$productId]);
    if((int)$check->fetchColumn()!==7)throw new RuntimeException('Rollback damaged existing product data.');
}finally{
    if(!$hasColumn())$pdo->exec('ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER stock');
    if($productId>0){$d=$pdo->prepare('DELETE FROM products WHERE id=:id');$d->execute([':id'=>$productId]);}
    if($categoryId>0){$d=$pdo->prepare('DELETE FROM categories WHERE id=:id');$d->execute([':id'=>$categoryId]);}
}
echo "Phase 4B migration on populated disposable DB: data/default, replay, failed duplicate DDL, and rollback passed.\n";
