<?php
declare(strict_types=1);
if (getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE') !== 'YES' || getenv('PHASE4A_TEST_HTTP') !== 'YES') throw new RuntimeException('CI only');
$root=dirname(__DIR__,2); $config=require $root.'/config/config.local.php';
if (($config['db']['name'] ?? '') !== 'gisoo_phase4a_http_ci') throw new RuntimeException('Disposable DB required.');
$db=$config['db']; $pdo=new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',$db['host'],$db['port'],$db['name'],$db['charset']),$db['user'],$db['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$mode=$argv[1]??'';
if ($mode === 'create') {
    $insert=$pdo->prepare('INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active) VALUES(1,?,?,?,?,1,1)');
    for ($i=0;$i<45;$i++) { $suffix=sprintf('%02d',$i); $insert->execute(['Phase25 fixture '.$suffix,'phase25-fixture-'.$suffix,'PHASE25-FIXTURE-'.$suffix,100]); $ids[$i]=(int)$pdo->lastInsertId(); }
    $dir=$root.'/public/uploads/catalog/revival'; if (!is_dir($dir) && !mkdir($dir,0755,true) && !is_dir($dir)) throw new RuntimeException('Cannot create fixture directory');
    copy((string)getenv('PHASE4B_TEST_JPEG'),$dir.'/phase25-fixture.jpg');
    $pdo->prepare('INSERT INTO product_images(product_id,path,alt,sort_order) VALUES(?,?,?,0)')->execute([$ids[0],'uploads/catalog/revival/phase25-fixture.jpg','Phase25']);
    $image=$pdo->prepare('INSERT INTO product_images(product_id,path,alt,sort_order) VALUES(?,?,?,?)');
    $image->execute([$ids[0], 'icons/3d/sparkle.svg', 'Tie later', 0]);
    $image->execute([$ids[0], 'icons/3d/phone.svg', 'Later sort', 1]);
    $image->execute([$ids[1], 'img/noacne/phase26-missing.jpg', 'Missing', 0]);
    $noacne=$root.'/public/assets/img/noacne'; if (!is_dir($noacne) && !mkdir($noacne,0755,true) && !is_dir($noacne)) throw new RuntimeException('Cannot create static fixture directory');
    if (!copy((string)getenv('PHASE4B_TEST_JPEG'),$noacne.'/phase26-test.jpg')) throw new RuntimeException('Cannot copy static fixture');
    $image->execute([$ids[2], 'img/noacne/phase26-test.jpg', 'Static', 0]);
    $managed=$root.'/public/uploads/products'; if (!is_dir($managed) && !mkdir($managed,0755,true) && !is_dir($managed)) throw new RuntimeException('Cannot create managed fixture directory');
    if (!copy((string)getenv('PHASE4B_TEST_JPEG'),$managed.'/'.str_repeat('a',64).'.jpg')) throw new RuntimeException('Cannot copy managed fixture');
    $image->execute([$ids[3], 'uploads/products/'.str_repeat('a',64).'.jpg', 'Managed', 0]);
} elseif ($mode === 'cleanup') {
    $pdo->exec("DELETE pi FROM product_images pi JOIN products p ON p.id=pi.product_id WHERE p.sku LIKE 'PHASE25-FIXTURE-%'");
    $pdo->exec("DELETE FROM products WHERE sku LIKE 'PHASE25-FIXTURE-%'");
    $path=$root.'/public/uploads/catalog/revival/phase25-fixture.jpg'; if (is_file($path)) unlink($path);
    $static=$root.'/public/assets/img/noacne/phase26-test.jpg'; if (is_file($static)) unlink($static);
    $managed=$root.'/public/uploads/products/'.str_repeat('a',64).'.jpg'; if (is_file($managed)) unlink($managed);
} else throw new RuntimeException('Unknown mode.');
