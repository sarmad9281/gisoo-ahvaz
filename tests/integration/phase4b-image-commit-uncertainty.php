<?php
declare(strict_types=1);

require dirname(__DIR__,2).'/src/models/ProductImageStorage.php';
require dirname(__DIR__,2).'/src/models/ProductImageWriteTransaction.php';

function ensureImageCommit(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
$dsn=getenv('PHASE4B_MYSQL_DSN');$user=getenv('PHASE4A_MYSQL_USER');$password=getenv('PHASE4A_MYSQL_PASSWORD');
if(!is_string($dsn)||!preg_match('/(?:^|;)dbname=(gisoo_phase4b_test_[A-Za-z0-9_]+)(?:;|$)/',$dsn)||getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE')!=='YES'){
    fwrite(STDERR,"Refusing to run image commit fault injection outside the disposable Phase 4B test DB.\n");exit(2);
}
if(!function_exists('imagejpeg'))throw new RuntimeException('GD JPEG support is required.');
$connect=static fn()=>new PDO($dsn,(string)$user,(string)$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo=$connect();$categoryId=0;$productIds=[];$paths=[];$transaction=null;
$token=bin2hex(random_bytes(5));
try{
    $category=$pdo->prepare('INSERT INTO categories(name,slug,is_active) VALUES(:name,:slug,1)');
    $category->execute([':name'=>'P4B commit fault '.$token,':slug'=>'p4b-commit-'.$token]);$categoryId=(int)$pdo->lastInsertId();
    foreach(['A','B'] as $suffix){
        $insert=$pdo->prepare('INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active) VALUES(:category,:name,:slug,:sku,1000,5,1)');
        $insert->execute([':category'=>$categoryId,':name'=>'P4B image commit '.$suffix.' '.$token,':slug'=>'p4b-image-'.$suffix.'-'.$token,':sku'=>'P4B-IMG-'.$suffix.'-'.$token]);
        $productIds[$suffix]=(int)$pdo->lastInsertId();
    }
    $source=tempnam(sys_get_temp_dir(),'p4b-commit-source-');
    if($source===false)throw new RuntimeException('Could not create image source.');
    $image=imagecreatetruecolor(48,32);$color=imagecolorallocate($image,70,130,210);imagefilledrectangle($image,0,0,48,32,$color);
    if(!imagejpeg($image,$source,85)){imagedestroy($image);throw new RuntimeException('Could not encode image source.');}imagedestroy($image);
    $makeManaged=static function()use($source,&$paths):string{$path=ProductImageStorage::encodeUploadedTemp($source);$paths[]=$path;return $path;};
    $oldPath=$makeManaged();$ambiguousPath=$makeManaged();$confirmedPath=$makeManaged();$rollbackPath=$makeManaged();$preCommitPath=$makeManaged();
    $insertImage=$pdo->prepare('INSERT INTO product_images(product_id,path,alt,sort_order) VALUES(:product,:path,:alt,0)');
    $insertImage->execute([':product'=>$productIds['A'],':path'=>$oldPath,':alt'=>'old image']);
    $imageId=(int)$pdo->lastInsertId();

    // Simulate a server that commits durably but loses the COMMIT acknowledgement.
    $pdo->beginTransaction();
    $update=$pdo->prepare('UPDATE product_images SET path=:new WHERE id=:id');$update->execute([':new'=>$ambiguousPath,':id'=>$imageId]);
    $ambiguous=new ProductImageWriteTransaction();$caught=null;
    try{
        $ambiguous->commit($pdo,static function(PDO $connection):bool{
            $connection->commit();
            throw new PDOException('Injected lost COMMIT response after server commit.');
        });
    }catch(Throwable $exception){$caught=$exception;}
    ensureImageCommit($caught instanceof PDOException,'The commit-acknowledgement fault was not injected.');
    $outcome=$ambiguous->recoverAfterFailure($pdo,$ambiguousPath,$productIds['A'],$caught);
    ensureImageCommit($outcome==='ambiguous','Lost commit acknowledgement must be classified as ambiguous.');
    $ambiguousNotice=ProductImageWriteTransaction::failureNotice($outcome,'A definite failure message.');
    ensureImageCommit(str_contains($ambiguousNotice,'نامشخص')&&str_contains($ambiguousNotice,'حفظ شده'),'User-facing notice must honestly explain the ambiguous outcome and retained files.');
    ensureImageCommit(!str_contains($ambiguousNotice,'حتماً ذخیره نشد'),'Ambiguous outcome must not be presented as a definite rollback.');
    ensureImageCommit(is_file(ProductImageStorage::storageDirectory().'/'.basename($ambiguousPath))&&is_readable(ProductImageStorage::storageDirectory().'/'.basename($ambiguousPath)),'Ambiguous commit cleanup deleted or stranded the possibly referenced new image.');
    $fresh=$connect();$check=$fresh->prepare('SELECT path FROM product_images WHERE id=:id');$check->execute([':id'=>$imageId]);
    ensureImageCommit($check->fetchColumn()===$ambiguousPath,'The fixture must prove the database committed before the simulated exception.');
    ensureImageCommit(is_file(ProductImageStorage::storageDirectory().'/'.basename($oldPath)),'The old image must not be deleted on an ambiguous commit.');
    $fresh=null;

    // A later confirmed write replaces the cover. Shared references must protect the old file.
    $insertImage->execute([':product'=>$productIds['B'],':path'=>$ambiguousPath,':alt'=>'shared image']);
    $pdo->beginTransaction();
    $update->execute([':new'=>$confirmedPath,':id'=>$imageId]);
    $confirmed=new ProductImageWriteTransaction();$confirmed->commit($pdo);
    ensureImageCommit(!ProductImageStorage::deleteManagedIfUnreferenced($pdo,$ambiguousPath),'An image with another DB reference must not be unlinked.');
    ensureImageCommit(is_file(ProductImageStorage::storageDirectory().'/'.basename($ambiguousPath)),'Shared image file was deleted.');
    $pdo->prepare('DELETE FROM product_images WHERE product_id=:product AND path=:path')->execute([':product'=>$productIds['B'],':path'=>$ambiguousPath]);
    ensureImageCommit(ProductImageStorage::deleteManagedIfUnreferenced($pdo,$ambiguousPath),'Unreferenced old image should be removable after a confirmed commit.');
    ensureImageCommit(!is_file(ProductImageStorage::storageDirectory().'/'.basename($ambiguousPath)),'Confirmed unreferenced old image was not removed.');

    // A definite DB-side failure before COMMIT: rollback is acknowledged and the staged file is removed.
    $pdo->beginTransaction();$update->execute([':new'=>$rollbackPath,':id'=>$imageId]);
    $rolledBack=new ProductImageWriteTransaction();
    ensureImageCommit($rolledBack->recoverAfterFailure($pdo,$rollbackPath,$productIds['A'],new PDOException('Injected write failure before COMMIT.'))==='rolled_back','Confirmed pre-COMMIT rollback must clean the staged file.');
    ensureImageCommit(!is_file(ProductImageStorage::storageDirectory().'/'.basename($rollbackPath)),'Staged image survived a confirmed rollback.');

    // An application failure before opening a transaction also removes the staged file.
    $beforeCommit=new ProductImageWriteTransaction();
    ensureImageCommit($beforeCommit->recoverAfterFailure($pdo,$preCommitPath,$productIds['A'],new RuntimeException('Injected pre-transaction application failure.'))==='rolled_back','Failure before transaction/COMMIT was not classified as rolled back.');
    ensureImageCommit(!is_file(ProductImageStorage::storageDirectory().'/'.basename($preCommitPath)),'Pre-COMMIT staged image was not cleaned after the failure.');

    $verify=$connect();$check=$verify->prepare('SELECT path FROM product_images WHERE id=:id');$check->execute([':id'=>$imageId]);
    ensureImageCommit($check->fetchColumn()===$confirmedPath,'Rollback tests changed the last confirmed image reference.');
    $verify=null;
}finally{
    if($pdo->inTransaction())$pdo->rollBack();
    foreach($productIds as $productId){$delete=$pdo->prepare('DELETE FROM products WHERE id=:id');$delete->execute([':id'=>$productId]);}
    if($categoryId>0){$delete=$pdo->prepare('DELETE FROM categories WHERE id=:id');$delete->execute([':id'=>$categoryId]);}
    foreach($paths as $path)ProductImageStorage::deleteManaged($path);
    if(isset($source)&&is_string($source))@unlink($source);
}
echo "Phase 4B image commit recovery passed: lost acknowledgement preserves committed row/file, confirmed rollback and pre-commit failure clean staged files, shared old-image references are retained.\n";
