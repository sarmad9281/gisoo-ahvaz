<?php
declare(strict_types=1);

$dsn=getenv('PHASE4B_MYSQL_DSN');$user=getenv('PHASE4A_MYSQL_USER');$password=getenv('PHASE4A_MYSQL_PASSWORD');
if(!is_string($dsn)||!preg_match('/(?:^|;)dbname=(gisoo_phase4b_test_[A-Za-z0-9_]+)(?:;|$)/',$dsn)) {fwrite(STDERR,"Refusing non-disposable Phase 4B test database.\n");exit(2);}
$pdo=new PDO($dsn,(string)$user,(string)$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$exists=static function()use($pdo):bool{$q=$pdo->query("SHOW COLUMNS FROM products LIKE 'inventory_version'");return $q->fetch()!==false;};
if(!$exists()){fwrite(STDERR,"Expected fresh schema to include inventory_version.\n");exit(1);}
try{
    $pdo->exec('ALTER TABLE products DROP COLUMN inventory_version');
    $sql=file_get_contents(dirname(__DIR__,2).'/database/migrations/2026_12_12_0001_phase4b_inventory_version.sql');
    if(!is_string($sql)||trim($sql)==='')throw new RuntimeException('Migration file missing');
    foreach(array_filter(array_map('trim',explode(';',$sql))) as $statement)$pdo->exec($statement);
    if(!$exists())throw new RuntimeException('Migration did not add inventory_version');
    $column=$pdo->query("SHOW COLUMNS FROM products LIKE 'inventory_version'")->fetch();
    if(($column['Default']??null)!=='0'||strtoupper((string)($column['Null']??''))!=='NO')throw new RuntimeException('Unexpected concurrency token definition');
    $pdo->exec('ALTER TABLE products DROP COLUMN inventory_version');
    if($exists())throw new RuntimeException('Rollback did not remove token');
}finally{
    // Restore the disposable test schema to its fresh-install shape even if an assertion fails.
    if(!$exists())$pdo->exec('ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER stock');
}
echo "Phase 4B migration apply/rollback passed on isolated test DB.\n";
