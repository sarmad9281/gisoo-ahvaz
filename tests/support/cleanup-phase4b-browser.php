<?php
declare(strict_types=1);

require dirname(__DIR__,2).'/src/models/ProductImageStorage.php';
$config=require dirname(__DIR__,2).'/config/config.local.php';
if(!preg_match('/^gisoo_phase4a_http_ci$/D',(string)$config['db']['name']))throw new RuntimeException('Refusing cleanup outside isolated HTTP CI schema.');
$pdo=new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',$config['db']['host'],$config['db']['port'],$config['db']['name'],$config['db']['charset']),$config['db']['user'],$config['db']['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("DELETE FROM product_images WHERE product_id=1 AND path='icons/3d/sparkle.svg'");
$rows=$pdo->query("SELECT product_id,path FROM product_images WHERE path LIKE 'uploads/products/%'")->fetchAll();
foreach($rows as $row){$pdo->prepare('DELETE FROM product_images WHERE product_id=:id AND path=:path')->execute([':id'=>$row['product_id'],':path'=>$row['path']]);if(preg_match('#^uploads/products/[a-f0-9]{64}\\.jpg$#D',(string)$row['path'])===1){$file=ProductImageStorage::storageDirectory().'/'.basename((string)$row['path']);if(is_file($file))@unlink($file);}}
$dir=sys_get_temp_dir().'/gisoo-phase4b-fixtures';foreach(glob($dir.'/*')?:[] as $file)if(is_file($file))@unlink($file);if(is_dir($dir))@rmdir($dir);
echo "Cleaned disposable Phase 4B image fixtures.\n";
