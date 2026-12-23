<?php
declare(strict_types=1);
// Saved points totals and cached results, so busy pages don't add up every prediction on every visit.
// Database triggers (bin/migrations/2026-12-23-totals.sql) raise a version number whenever points, fixtures or
// player names change; anything saved under an older number is worked out again on the next visit.
// Without those tables everything still works, just more slowly.

/** Current version numbers: ['points'=>n,'users'=>n], or null when the migration hasn't been run. */
function pcDataVersion(PDO $db):?array{
 try{$v=$db->query('SELECT name,v FROM data_version')->fetchAll(PDO::FETCH_KEY_PAIR);}catch(Throwable $e){return null;}
 return isset($v['points'],$v['users'])?['points'=>(int)$v['points'],'users'=>(int)$v['users']]:null;
}

/**
 * SQL for a (user_id, pts) table of each player's points in a period: LEFT JOIN it on user_id.
 * Reads period_totals, refreshing that period first if points have changed. $fixtureSql: pc_period_fixture_sql(..., 'f').
 */
function pcTotalsSql(PDO $db,DateTimeImmutable $start,DateTimeImmutable $end,string $fixtureSql=''):string{
 $utc=new DateTimeZone('UTC');$a=$start->setTimezone($utc)->format('Y-m-d H:i:s');$b=$end->setTimezone($utc)->format('Y-m-d H:i:s');
 $direct="SELECT p.user_id,SUM(COALESCE(p.points,0)) pts FROM fixtures f JOIN predictions p ON p.fixture_id=f.id WHERE julianday(f.kickoff_utc)>=julianday('$a') AND julianday(f.kickoff_utc)<julianday('$b')$fixtureSql GROUP BY p.user_id";
 $v=pcDataVersion($db);if(!$v)return "($direct)";
 $key=sha1($a.'|'.$b.'|'.$fixtureSql);$fresh=function()use($db,$key):int{$q=$db->prepare('SELECT v FROM period_totals_meta WHERE period=?');$q->execute([$key]);$x=$q->fetchColumn();return $x===false?-1:(int)$x;};
 try{
  if($fresh()!==$v['points']){
   if($db->inTransaction())return "($direct)";
   $db->exec('BEGIN IMMEDIATE'); // one visitor refreshes; anyone else waits a moment, then finds it done
   try{
    $v=pcDataVersion($db);
    if($fresh()!==$v['points']){
     $db->exec("DELETE FROM period_totals WHERE period='$key'");
     $db->exec("INSERT INTO period_totals(period,user_id,pts) SELECT '$key',user_id,pts FROM ($direct)");
     $db->prepare('INSERT INTO period_totals_meta(period,v) VALUES(?,?) ON CONFLICT(period) DO UPDATE SET v=excluded.v')->execute([$key,$v['points']]);
    }
    $db->exec('COMMIT');
   }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
  }
  return "(SELECT user_id,pts FROM period_totals WHERE period='$key')";
 }catch(Throwable $e){error_log('Saved totals unavailable: '.$e->getMessage());return "($direct)";}
}

/**
 * $make()'s result (arrays and plain values only), kept on disk until points change. Name changes and new
 * players show within two minutes. While one visitor refreshes it, others get the last copy straight away.
 * $tag: anything else the result depends on (live scores, for example).
 */
function pcCached(PDO $db,string $name,callable $make,string $tag=''):mixed{
 $v=pcDataVersion($db);if(!$v)return $make();
 $dir=getenv('PREDICTIONCOMP_CACHE')?:dirname(pc_cache_path()).'/data';
 if(!is_dir($dir)&&!@mkdir($dir,0775)&&!is_dir($dir))return $make();
 $file=$dir.'/'.preg_replace('/[^A-Za-z0-9_-]/','_',$name);
 $read=function()use($file):?array{$x=@file_get_contents($file.'.cache');$x=$x===false?false:@unserialize($x,['allowed_classes'=>false]);return is_array($x)&&isset($x['points'],$x['users'],$x['at'])?$x:null;};
 $ok=fn(?array $x):bool=>$x!==null&&$x['points']===$v['points']&&($x['tag']??'')===$tag&&time()-$x['at']<3600&&($x['users']===$v['users']||time()-$x['at']<120);
 $old=$read();if($ok($old))return $old['data'];
 $lock=@fopen($file.'.lock','c');if(!$lock)return $make();
 try{
  if(!flock($lock,LOCK_EX|LOCK_NB)){if($old&&time()-$old['at']<86400)return $old['data'];flock($lock,LOCK_EX);}
  $new=$read();if($ok($new))return $new['data'];
  $data=$make();$tmp=$file.'.'.bin2hex(random_bytes(4)).'.tmp';
  if(@file_put_contents($tmp,serialize($v+['tag'=>$tag,'at'=>time(),'data'=>$data]))!==false)rename($tmp,$file.'.cache');else @unlink($tmp);
  return $data;
 }finally{flock($lock,LOCK_UN);fclose($lock);}
}
