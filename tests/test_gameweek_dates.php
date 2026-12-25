<?php
// One match moved weeks away must not change which gameweek is "now", or hold up the results notification.
require __DIR__.'/../inc/periods.php';
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$at=fn(string $when)=>gmdate('Y-m-d\TH:i:s\Z',strtotime($when));
$make=function()use($at){
 $db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 $db->exec('CREATE TABLE fixtures(id INTEGER PRIMARY KEY,kickoff_utc TEXT,status TEXT,home_score INTEGER,away_score INTEGER);CREATE TABLE fixture_gameweeks(fixture_id INTEGER,season INTEGER,gameweek INTEGER)');
 $id=0;foreach([1=>-9,2=>-2,3=>5] as $gw=>$days)for($i=0;$i<5;$i++){
  $db->prepare('INSERT INTO fixtures VALUES(?,?,?,?,?)')->execute([++$id,$at("$days days"),$days<0?'FT':'NS',$days<0?1:null,$days<0?0:null]);
  $db->exec("INSERT INTO fixture_gameweeks VALUES($id,2026,$gw)");
 }
 return $db;
};
$year=2026;$now=fn($db)=>pc_current_gameweek($db,$year)['gw'];
check($now($make())===2,'normal');
echo "normal ok\n";
$db=$make();check(pc_latest_result_gameweek($db)===[2026,2],'latest result');check(pc_just_finished_gameweeks($db)===[[2026,2]],'finished two days ago, older one left out');
$db->exec("UPDATE fixtures SET kickoff_utc='".$at('70 days')."',status='NS',home_score=NULL,away_score=NULL WHERE id=10");
check(pc_just_finished_gameweeks($db)===[[2026,2]],'a match put back 10 weeks does not hold the notification up');
check(pc_gameweek_spans($db,2026)[2]['last']<time(),'span leaves the moved match out');
$db=$make();$db->exec("UPDATE fixtures SET status='NS',home_score=NULL,away_score=NULL WHERE id=10");
check(pc_just_finished_gameweeks($db)===[],'waits for a match still to finish');
$db=$make();$db->exec("UPDATE fixtures SET kickoff_utc='".$at('-1 day')."',status='FT',home_score=2,away_score=2 WHERE id=15");
// pc_periods() keeps its answer for the whole request, so use another season for the second database
$db->exec('UPDATE fixture_gameweeks SET season=2027');$year=2027;
check(pc_latest_result_gameweek($db)===[2027,2],'a match brought forward is not the latest gameweek');
check(pc_just_finished_gameweeks($db)===[[2027,2]],'one early match does not finish its gameweek');
$spans=pc_gameweek_spans($db,2027);check($spans[3]['first']>time(),'gameweek 3 has not started');
echo "Gameweek date checks passed\n";
