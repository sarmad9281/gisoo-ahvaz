<?php
declare(strict_types=1);

$dsn=getenv('PHASE4B_MYSQL_DSN');$user=getenv('PHASE4A_MYSQL_USER');$password=getenv('PHASE4A_MYSQL_PASSWORD');
if(!is_string($dsn)||!preg_match('/(?:^|;)dbname=(gisoo_phase4b_test_[A-Za-z0-9_]+)(?:;|$)/',$dsn)||getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE')!=='YES'){
    fwrite(STDERR,"Refusing to run inventory race outside the disposable Phase 4B test DB.\n");exit(2);
}
if(!function_exists('pcntl_fork')||!function_exists('stream_socket_pair')){fwrite(STDERR,"pcntl and sockets are required.\n");exit(2);}
$connect=static fn()=>new PDO($dsn,(string)$user,(string)$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$setup=$connect();
$setup->exec("INSERT INTO categories(name,slug,is_active) VALUES('P4B concurrency fixture','phase4b-cas-fixture',1)");
$categoryId=(int)$setup->lastInsertId();
$insert=$setup->prepare("INSERT INTO products(category_id,name,slug,sku,price_toman,stock,is_active,inventory_version) VALUES(:cat,'CAS test product','phase4b-cas-product','P4B-CAS-001',1000,10,1,0)");
$insert->execute([':cat'=>$categoryId]);$productId=(int)$setup->lastInsertId();
$setup=null;
$children=[];$channels=[];
try{
    foreach ([11,22] as $wantedStock) {
        $pair=stream_socket_pair(STREAM_PF_UNIX,STREAM_SOCK_STREAM,STREAM_IPPROTO_IP);
        if(!is_array($pair))throw new RuntimeException('Could not open worker IPC channel.');
        $pid=pcntl_fork();if($pid===-1)throw new RuntimeException('Could not fork inventory writer.');
        if($pid===0){
            fclose($pair[0]);
            try{
                $db=$connect();fwrite($pair[1],"READY\n");fflush($pair[1]);
                if(trim((string)fgets($pair[1]))!=='GO')throw new RuntimeException('Parent did not release race barrier.');
                $db->beginTransaction();
                $lock=$db->prepare('SELECT inventory_version FROM products WHERE id=:id FOR UPDATE');$lock->execute([':id'=>$productId]);$version=$lock->fetchColumn();
                if($version===false)throw new RuntimeException('Fixture product disappeared.');
                if((int)$version!==0){$db->rollBack();fwrite($pair[1],"CONFLICT\n");fflush($pair[1]);exit(0);}
                $update=$db->prepare('UPDATE products SET stock=:stock,inventory_version=inventory_version+1 WHERE id=:id AND inventory_version=:expected');
                $update->execute([':stock'=>$wantedStock,':id'=>$productId,':expected'=>0]);
                if($update->rowCount()!==1){$db->rollBack();fwrite($pair[1],"CONFLICT\n");fflush($pair[1]);exit(0);}
                $db->commit();fwrite($pair[1],"SUCCESS:$wantedStock\n");fflush($pair[1]);exit(0);
            }catch(Throwable $e){if(isset($db)&&$db instanceof PDO&&$db->inTransaction())$db->rollBack();fwrite($pair[1],"ERROR:".get_class($e)."\n");fflush($pair[1]);exit(1);}
        }
        fclose($pair[1]);$children[]=$pid;$channels[]=$pair[0];
    }
    foreach($channels as $channel){$ready=trim((string)fgets($channel));if($ready!=='READY')throw new RuntimeException('Independent writer did not reach the barrier: '.$ready);}
    foreach($channels as $channel){fwrite($channel,"GO\n");fflush($channel);}
    $outcomes=[];foreach($channels as $channel)$outcomes[]=trim((string)fgets($channel));
    foreach($channels as $i=>$channel){fclose($channel);pcntl_waitpid($children[$i],$status);if(!pcntl_wifexited($status)||pcntl_wexitstatus($status)!==0)throw new RuntimeException('Independent writer process failed: '.$outcomes[$i]);}
    $successes=array_values(array_filter($outcomes,static fn($v)=>str_starts_with($v,'SUCCESS:')));
    $conflicts=array_values(array_filter($outcomes,static fn($v)=>$v==='CONFLICT'));
    if(count($successes)!==1||count($conflicts)!==1)throw new RuntimeException('Expected one saved writer and one visible stale-version conflict; got '.implode(',',$outcomes));
    $final=$connect();$q=$final->prepare('SELECT stock,inventory_version FROM products WHERE id=:id');$q->execute([':id'=>$productId]);$row=$q->fetch();
    $saved=(int)substr($successes[0],8);
    if(!is_array($row)||(int)$row['stock']!==$saved||(int)$row['inventory_version']!==1)throw new RuntimeException('Final row contains a lost/overwritten stock update.');
    $final=null;
}finally{
    foreach($channels as $channel){if(is_resource($channel))fclose($channel);}
    foreach($children as $pid){$result=pcntl_waitpid($pid,$status,WNOHANG);if($result===0){posix_kill($pid,SIGTERM);pcntl_waitpid($pid,$status);}}
    $cleanup=$connect();if(isset($productId)&&$productId>0){$d=$cleanup->prepare('DELETE FROM products WHERE id=:id');$d->execute([':id'=>$productId]);}if(isset($categoryId)&&$categoryId>0){$d=$cleanup->prepare('DELETE FROM categories WHERE id=:id');$d->execute([':id'=>$categoryId]);}
}
echo "Phase 4B independent-connection inventory race passed: one write committed, the other conflicted, final stock was not overwritten.\n";
