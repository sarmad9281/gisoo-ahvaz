<?php
declare(strict_types=1);

$dsn=getenv('PHASE4B_MYSQL_DSN');$user=getenv('PHASE4A_MYSQL_USER');$password=getenv('PHASE4A_MYSQL_PASSWORD');
if(!is_string($dsn)||!preg_match('/(?:^|;)dbname=(gisoo_phase4b_test_[A-Za-z0-9_]+)(?:;|$)/',$dsn)||getenv('PHASE4A_TEST_ALLOW_DESTRUCTIVE')!=='YES'){
    fwrite(STDERR,"Refusing category race outside the disposable Phase 4B test DB.\n");exit(2);
}
if(!function_exists('pcntl_fork')||!function_exists('stream_socket_pair')){fwrite(STDERR,"pcntl and sockets are required.\n");exit(2);}
require dirname(__DIR__,2).'/src/models/CategoryHierarchyLock.php';
$connect=static fn()=>new PDO($dsn,(string)$user,(string)$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$setup=$connect();$suffix=bin2hex(random_bytes(6));$ids=[];$stateIds=[];$children=[];$channels=[];
try{
    foreach(['left','right'] as $side){
        $insert=$setup->prepare('INSERT INTO categories(name,slug,is_active) VALUES(:name,:slug,1)');
        $insert->execute([':name'=>'P4B hierarchy '.$side.' '.$suffix,':slug'=>'p4b-hierarchy-'.$side.'-'.$suffix]);
        $ids[]=(int)$setup->lastInsertId();
    }
    $setup=null;
    foreach([[0,1],[1,0]] as [$targetIndex,$parentIndex]){
        $pair=stream_socket_pair(STREAM_PF_UNIX,STREAM_SOCK_STREAM,STREAM_IPPROTO_IP);
        if(!is_array($pair))throw new RuntimeException('Could not create category worker channel.');
        $pid=pcntl_fork();if($pid===-1)throw new RuntimeException('Could not fork category writer.');
        if($pid===0){
            fclose($pair[0]);$db=null;
            try{
                $db=$connect();fwrite($pair[1],"READY\n");fflush($pair[1]);
                if(trim((string)fgets($pair[1]))!=='GO')throw new RuntimeException('Parent did not release category race barrier.');
                if(!CategoryHierarchyLock::acquire($db,10))throw new RuntimeException('Could not acquire category hierarchy mutex.');
                try{
                    $db->beginTransaction();
                    $target=$ids[$targetIndex];$candidate=$ids[$parentIndex];$seen=[];$cycle=false;
                    while($candidate>0&&!isset($seen[$candidate])){
                        if($candidate===$target){$cycle=true;break;}
                        $seen[$candidate]=true;$q=$db->prepare('SELECT parent_id FROM categories WHERE id=:id');$q->execute([':id'=>$candidate]);$value=$q->fetchColumn();
                        if($value===false||$value===null)break;$candidate=(int)$value;
                    }
                    if($cycle){$db->rollBack();fwrite($pair[1],"REJECTED_CYCLE\n");}
                    else{$u=$db->prepare('UPDATE categories SET parent_id=:parent WHERE id=:id');$u->execute([':parent'=>$ids[$parentIndex],':id'=>$ids[$targetIndex]]);$db->commit();fwrite($pair[1],"SAVED\n");}
                    fflush($pair[1]);
                }finally{CategoryHierarchyLock::release($db);}
                exit(0);
            }catch(Throwable $e){if($db instanceof PDO&&$db->inTransaction())$db->rollBack();fwrite($pair[1],"ERROR:".get_class($e)."\n");fflush($pair[1]);exit(1);}
        }
        fclose($pair[1]);$children[]=$pid;$channels[]=$pair[0];
    }
    foreach($channels as $channel){$ready=trim((string)fgets($channel));if($ready!=='READY')throw new RuntimeException('Category writer did not reach the shared barrier: '.$ready);}
    foreach($channels as $channel){fwrite($channel,"GO\n");fflush($channel);}
    $outcomes=[];foreach($channels as $channel)$outcomes[]=trim((string)fgets($channel));
    foreach($channels as $i=>$channel){fclose($channel);pcntl_waitpid($children[$i],$status);if(!pcntl_wifexited($status)||pcntl_wexitstatus($status)!==0)throw new RuntimeException('Category writer failed: '.$outcomes[$i]);}
    sort($outcomes);
    if($outcomes!==['REJECTED_CYCLE','SAVED'])throw new RuntimeException('Expected one valid move and one rejected cycle; got '.implode(',',$outcomes));
    $verify=$connect();$q=$verify->prepare('SELECT id,parent_id FROM categories WHERE id IN (:left,:right) ORDER BY id');$q->execute([':left'=>min($ids),':right'=>max($ids)]);$rows=$q->fetchAll();
    if(count($rows)!==2)throw new RuntimeException('Category fixtures disappeared.');
    $parents=[];foreach($rows as $row)$parents[(int)$row['id']]=$row['parent_id']===null?null:(int)$row['parent_id'];
    if(($parents[$ids[0]]??null)===$ids[1]&&($parents[$ids[1]]??null)===$ids[0])throw new RuntimeException('Concurrent writes committed a parent cycle.');
    if(count(array_filter($parents,static fn($parent)=>$parent!==null))!==1)throw new RuntimeException('Expected exactly one category move to commit.');
    $verify=null;

    // Race parent deactivation against activation of its inactive child. The
    // shared lock must make one request observe and reject the conflicting state.
    $setup=$connect();
    $parentInsert=$setup->prepare('INSERT INTO categories(name,slug,is_active) VALUES(:name,:slug,1)');
    $parentInsert->execute([':name'=>'P4B state parent '.$suffix,':slug'=>'p4b-state-parent-'.$suffix]);
    $stateIds[]=(int)$setup->lastInsertId();
    $childInsert=$setup->prepare('INSERT INTO categories(parent_id,name,slug,is_active) VALUES(:parent,:name,:slug,0)');
    $childInsert->execute([':parent'=>$stateIds[0],':name'=>'P4B state child '.$suffix,':slug'=>'p4b-state-child-'.$suffix]);
    $stateIds[]=(int)$setup->lastInsertId();
    $setup=null;$children=[];$channels=[];
    foreach(['deactivate','activate'] as $operation){
        $pair=stream_socket_pair(STREAM_PF_UNIX,STREAM_SOCK_STREAM,STREAM_IPPROTO_IP);
        if(!is_array($pair))throw new RuntimeException('Could not create category state worker channel.');
        $pid=pcntl_fork();if($pid===-1)throw new RuntimeException('Could not fork category state writer.');
        if($pid===0){
            fclose($pair[0]);$db=null;
            try{
                $db=$connect();fwrite($pair[1],"READY\n");fflush($pair[1]);
                if(trim((string)fgets($pair[1]))!=='GO')throw new RuntimeException('Parent did not release category state barrier.');
                if(!CategoryHierarchyLock::acquire($db,10))throw new RuntimeException('Could not acquire category hierarchy mutex for state race.');
                try{
                    $db->beginTransaction();
                    if($operation==='deactivate'){
                        $q=$db->prepare('SELECT COUNT(*) FROM categories WHERE parent_id=:id AND is_active=1');$q->execute([':id'=>$stateIds[0]]);
                        if((int)$q->fetchColumn()>0){$db->rollBack();fwrite($pair[1],"REJECTED_DESCENDANT\n");}
                        else{$u=$db->prepare('UPDATE categories SET is_active=0 WHERE id=:id');$u->execute([':id'=>$stateIds[0]]);$db->commit();fwrite($pair[1],"SAVED_DEACTIVATE\n");}
                    }else{
                        $q=$db->prepare('SELECT is_active FROM categories WHERE id=:id');$q->execute([':id'=>$stateIds[0]]);
                        if((int)$q->fetchColumn()!==1){$db->rollBack();fwrite($pair[1],"REJECTED_PARENT\n");}
                        else{$u=$db->prepare('UPDATE categories SET is_active=1 WHERE id=:id');$u->execute([':id'=>$stateIds[1]]);$db->commit();fwrite($pair[1],"SAVED_ACTIVATE\n");}
                    }
                    fflush($pair[1]);
                }finally{CategoryHierarchyLock::release($db);}
                exit(0);
            }catch(Throwable $e){if($db instanceof PDO&&$db->inTransaction())$db->rollBack();fwrite($pair[1],"ERROR:".get_class($e)."\n");fflush($pair[1]);exit(1);}
        }
        fclose($pair[1]);$children[]=$pid;$channels[]=$pair[0];
    }
    foreach($channels as $channel){$ready=trim((string)fgets($channel));if($ready!=='READY')throw new RuntimeException('Category state writer did not reach the barrier: '.$ready);}
    foreach($channels as $channel){fwrite($channel,"GO\n");fflush($channel);}
    $stateOutcomes=[];foreach($channels as $channel)$stateOutcomes[]=trim((string)fgets($channel));
    foreach($channels as $i=>$channel){fclose($channel);pcntl_waitpid($children[$i],$status);if(!pcntl_wifexited($status)||pcntl_wexitstatus($status)!==0)throw new RuntimeException('Category state writer failed: '.$stateOutcomes[$i]);}
    sort($stateOutcomes);
    if($stateOutcomes!==['REJECTED_DESCENDANT','SAVED_ACTIVATE']&&$stateOutcomes!==['REJECTED_PARENT','SAVED_DEACTIVATE'])throw new RuntimeException('Parent/child status race violated serialization: '.implode(',',$stateOutcomes));
    $verify=$connect();$q=$verify->prepare('SELECT id,is_active FROM categories WHERE id IN (:parent,:child)');$q->execute([':parent'=>$stateIds[0],':child'=>$stateIds[1]]);$states=[];
    foreach($q->fetchAll() as $row)$states[(int)$row['id']]=(int)$row['is_active'];
    if(count($states)!==2||$states[$stateIds[0]]!==$states[$stateIds[1]])throw new RuntimeException('Concurrent parent/child status writes left an active child below an inactive parent.');
    $oldName='P4B state parent '.$suffix;
    try{$verify->beginTransaction();$q=$verify->prepare('UPDATE categories SET name=:name WHERE id=:id');$q->execute([':name'=>'injected pre-commit value',':id'=>$stateIds[0]]);throw new RuntimeException('Injected failure before category commit.');}
    catch(RuntimeException $injected){if($verify->inTransaction())$verify->rollBack();}
    $q=$verify->prepare('SELECT name FROM categories WHERE id=:id');$q->execute([':id'=>$stateIds[0]]);
    if($q->fetchColumn()!==$oldName)throw new RuntimeException('Injected pre-commit failure did not preserve the previous category value.');
    $verify=null;
}finally{
    foreach($channels as $channel){if(is_resource($channel))fclose($channel);}
    foreach($children as $pid){$result=pcntl_waitpid($pid,$status,WNOHANG);if($result===0){posix_kill($pid,SIGTERM);pcntl_waitpid($pid,$status);}}
    $cleanup=$connect();if($ids!==[]){$d=$cleanup->prepare('DELETE FROM categories WHERE id IN (:left,:right)');$d->execute([':left'=>$ids[0],':right'=>$ids[1]]);}foreach($stateIds as $id){$d=$cleanup->prepare('DELETE FROM categories WHERE id=:id');$d->execute([':id'=>$id]);}
}
echo "Phase 4B concurrent category hierarchy writes: cycles and invalid parent/child status races were rejected; pre-commit rollback preserved prior data.\n";
