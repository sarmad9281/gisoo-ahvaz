<?php
declare(strict_types=1);

require dirname(__DIR__,2).'/src/models/ProductImageStorage.php';
function verify(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
if(!function_exists('imagewebp')||!class_exists('finfo'))throw new RuntimeException('CI must provide GD WebP and fileinfo to verify all accepted formats.');
$temps=[];$outputs=[];
$make=static function(string $format,int $width=64,int $height=48) use (&$temps): string {
    $im=imagecreatetruecolor($width,$height);$color=imagecolorallocate($im,170,40,100);imagefilledrectangle($im,0,0,$width,$height,$color);
    $path=tempnam(sys_get_temp_dir(),'p4b-src-');if($path===false)throw new RuntimeException('Cannot create image fixture.');
    $ok=match($format){'png'=>imagepng($im,$path),'webp'=>imagewebp($im,$path,80),default=>imagejpeg($im,$path,85)};imagedestroy($im);
    if(!$ok)throw new RuntimeException('Could not encode '.$format.' test source.');$temps[]=$path;return $path;
};
try{
    foreach(['jpeg','png','webp'] as $format){
        $source=$make($format);$managed=ProductImageStorage::encodeUploadedTemp($source);$outputs[]=$managed;
        verify(preg_match('#^uploads/products/[a-f0-9]{64}\\.jpg$#D',$managed)===1,'Output path must be random and fixed-extension JPEG.');
        $saved=ProductImageStorage::storageDirectory().'/'.basename($managed);
        $finfo=new finfo(FILEINFO_MIME_TYPE);verify($finfo->file($saved)==='image/jpeg','Output must contain only re-encoded JPEG data.');
        $decoded=@imagecreatefromjpeg($saved);verify($decoded!==false,'Re-encoded output must decode.');imagedestroy($decoded);
    }
    $polyglot=$make('jpeg');file_put_contents($polyglot,"\\n<?php echo 'P4B_EXEC_MARKER'; ?>",FILE_APPEND);
    $clean=ProductImageStorage::encodeUploadedTemp($polyglot);$outputs[]=$clean;
    $cleanBytes=file_get_contents(ProductImageStorage::storageDirectory().'/'.basename($clean));
    verify(is_string($cleanBytes)&&!str_contains($cleanBytes,'P4B_EXEC_MARKER'),'Re-encoding must strip appended executable payload.');
    $bad=tempnam(sys_get_temp_dir(),'p4b-bad-');file_put_contents($bad,'not an image');$temps[]=$bad;
    try{ProductImageStorage::encodeUploadedTemp($bad);throw new RuntimeException('Fake image MIME was accepted.');}catch(RuntimeException $e){if($e->getMessage()==='Fake image MIME was accepted.')throw $e;}
    $large=tempnam(sys_get_temp_dir(),'p4b-large-');file_put_contents($large,str_repeat('X',ProductImageStorage::MAX_UPLOAD_BYTES+1));$temps[]=$large;
    try{ProductImageStorage::encodeUploadedTemp($large);throw new RuntimeException('Input larger than 5 MiB was accepted.');}catch(RuntimeException $e){if($e->getMessage()==='Input larger than 5 MiB was accepted.')throw $e;}
    $oversized=$make('jpeg',8001,1);
    try{ProductImageStorage::encodeUploadedTemp($oversized);throw new RuntimeException('Oversized image dimension was accepted.');}catch(RuntimeException $e){if($e->getMessage()==='Oversized image dimension was accepted.')throw $e;}
    foreach($outputs as $path)verify(ProductImageStorage::deleteManaged($path),'Managed test file cleanup failed.');
    verify(!ProductImageStorage::deleteManaged('uploads/products/../outside.jpg'),'Path traversal was accepted by cleanup.');
}finally{
    foreach($outputs as $path)ProductImageStorage::deleteManaged($path);
    foreach($temps as $path)@unlink($path);
}
echo "Phase 4B images passed: JPEG/PNG/WebP decode+re-encode, MIME and dimensions, 5 MiB cap, polyglot stripping, and path-safe cleanup.\\n";
