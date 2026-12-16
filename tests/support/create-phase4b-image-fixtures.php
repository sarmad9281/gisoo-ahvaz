<?php
declare(strict_types=1);

if(!function_exists('imagejpeg')||!function_exists('imagepng')||!function_exists('imagewebp'))throw new RuntimeException('GD JPEG/PNG/WebP encoders required in CI.');
$directory=sys_get_temp_dir().'/gisoo-phase4b-fixtures';if(!is_dir($directory)&&!mkdir($directory,0700,true)&&!is_dir($directory))throw new RuntimeException('Could not create test fixture directory.');
$create=static function(string $name,string $format)use($directory):string{$image=imagecreatetruecolor(32,24);$color=imagecolorallocate($image,180,40,90);imagefilledrectangle($image,0,0,32,24,$color);$path=$directory.'/'.$name;$ok=match($format){'png'=>imagepng($image,$path),'webp'=>imagewebp($image,$path,80),default=>imagejpeg($image,$path,85)};imagedestroy($image);if(!$ok)throw new RuntimeException('Could not create fixture '.$name);return $path;};
$jpeg=$create('valid.jpg','jpeg');$png=$create('valid.png','png');$webp=$create('valid.webp','webp');$bad=$directory.'/fake.png';file_put_contents($bad,'this is not an image');$oversize=$directory.'/over-5m.png';$handle=fopen($oversize,'wb');ftruncate($handle,5_242_881);fclose($handle);
$githubEnv=getenv('GITHUB_ENV');if(!is_string($githubEnv)||$githubEnv==='')throw new RuntimeException('GITHUB_ENV is unavailable.');
file_put_contents($githubEnv,"PHASE4B_TEST_JPEG=$jpeg\nPHASE4B_TEST_PNG=$png\nPHASE4B_TEST_WEBP=$webp\nPHASE4B_TEST_BAD_IMAGE=$bad\nPHASE4B_TEST_OVERSIZE=$oversize\n",FILE_APPEND|LOCK_EX);
$config=require dirname(__DIR__,2).'/config/config.local.php';
$pdo=new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',$config['db']['host'],$config['db']['port'],$config['db']['name'],$config['db']['charset']),$config['db']['user'],$config['db']['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if(!preg_match('/^gisoo_phase4a_http_ci$/D',(string)$config['db']['name']))throw new RuntimeException('Refusing to modify a non-HTTP-CI schema.');
$fixture=$pdo->prepare("INSERT IGNORE INTO product_images(product_id,path,alt,sort_order) VALUES(1,'icons/3d/sparkle.svg','Phase 4B gallery preservation fixture',5)");$fixture->execute();
echo "Created disposable browser image fixtures and gallery row.\n";
