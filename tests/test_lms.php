<?php
// Last Man Standing and the playing streak. Run: php tests/test_lms.php
declare(strict_types=1);
require __DIR__.'/../inc/lms.php';
require __DIR__.'/../inc/streak.php';
require __DIR__.'/../password-auth.php';
$fails=0;$ok=function(bool $c,string $what)use(&$fails){echo ($c?'ok   ':'FAIL ').$what."\n";if(!$c)$fails++;};
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE fixtures(id INTEGER PRIMARY KEY,home TEXT,away TEXT,kickoff_utc TEXT,status TEXT,home_score INTEGER,away_score INTEGER)');
$db->exec('CREATE TABLE fixture_gameweeks(fixture_id INTEGER,season INTEGER,gameweek INTEGER)');
$db->exec('CREATE TABLE predictions(user_id INTEGER,fixture_id INTEGER)');
$db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,first_played_at TEXT)');
$db->exec(file_get_contents(__DIR__.'/../bin/migrations/2027-01-01-lms.sql'));
$base=strtotime('2027-01-02 15:00 UTC');
// Each week: A v B and C v D. Results given as [hs,as] or null (not played).
$id=0;
$week=function(int $gw,?array $ab,?array $cd,string $cdStatus='FT')use($db,&$id,$base){
 foreach([['A','B',$ab,'FT'],['C','D',$cd,$cdStatus]] as $i=>[$h,$a,$r,$st]){
  $id++;$ko=gmdate('Y-m-d\TH:i:s\Z',$base+($gw-20)*7*86400+$i*7200);
  $db->prepare('INSERT INTO fixtures VALUES(?,?,?,?,?,?,?)')->execute([$id,$h,$a,$ko,$r?$st:($st==='PST'?'PST':'NS'),$r[0]??null,$r[1]??null]);
  $db->prepare('INSERT INTO fixture_gameweeks VALUES(?,2026,?)')->execute([$id,$gw]);
 }
};
$state=function(array $picks,int $now)use($db){return pcLmsState(pcLmsWeeks($db,2026),$picks,20,$now);};
$week(20,[2,0],[1,1]);$week(21,null,null);$week(22,null,null);
$after=$base+8*86400;
// week 20: 1 and 2 pick A (wins), 3 picks C (draw = out), 4 picks nothing and never joined
$s=$state([20=>[1=>'A',2=>'A',3=>'C']],$base+86400);
$ok($s['week']===21&&count($s['entrants'])===3&&isset($s['out'][3])&&!isset($s['out'][1]),'a draw puts you out; winners go through');
$ok($s['used'][1]===['A'=>20],'the team is used up');
// week 21: 1 picks B (wins away), 2 picks nothing
$db->exec("UPDATE fixtures SET status='FT',home_score=0,away_score=1 WHERE id=3");$db->exec("UPDATE fixtures SET status='FT',home_score=3,away_score=0 WHERE id=4");
$s=$state([20=>[1=>'A',2=>'A',3=>'C'],21=>[1=>'B']],$after);
$ok($s['past']&&$s['past'][0]['winners']===[1]&&$s['game']===2&&$s['start']===22,'last one standing wins and the next game starts the week after');
$ok($s['joining']&&$s['week']===22&&!$s['used'],'a new game is open to all with no teams used');
$s=$state([20=>[1=>'A',2=>'A'],21=>[1=>'A',2=>'A']],$after);
$ok($s['past'][0]['winners']===[1,2],'everyone left going out together share it');
$db->exec("UPDATE fixtures SET status='NS',home_score=NULL,away_score=NULL WHERE id IN (3,4)");
$s=$state([20=>[1=>'A']],$base+86400);
$ok($s['week']===21&&!$s['past'],'one player alone does not win a game');
$s=$state([20=>[1=>'A',2=>'A']],$base+7*86400+3600);
$ok($s['week']===21&&!isset($s['out'][1]),'no pick is not out while a match can still be picked');
$db->exec("UPDATE fixtures SET status='FT',home_score=1,away_score=0 WHERE id IN (3,4)");
$s=$state([],$after);$ok($s['week']===22&&$s['start']===22&&$s['game']===1,'weeks nobody joined are skipped');
// postponed match: through, team free again
$db->exec("DELETE FROM fixtures");$db->exec("DELETE FROM fixture_gameweeks");$id=0;
$week(20,[2,0],null,'PST');$week(21,null,null);
$s=$state([20=>[1=>'C',2=>'A']],$base+86400);
$ok($s['week']===21&&!$s['out']&&empty($s['used'][1]),'called-off match: through, and the team can be used again');
// saving
$db->exec("DELETE FROM fixtures");$db->exec("DELETE FROM fixture_gameweeks");$db->exec('DELETE FROM lms_picks');$id=0;
$db->exec('INSERT INTO users(id) VALUES(1),(2),(3)');
$week(20,null,null);$week(21,null,null);
$before=$base-3600;
$ok(pcLmsSave($db,2026,1,20,'A',$before)===null,'a pick saves');
$ok(pcLmsSave($db,2026,1,20,'C',$before)===null,'and can be changed before kick-off');
$ok(pcLmsSave($db,2026,1,20,'Z',$before)!==null,'unknown team refused');
$ok(pcLmsSave($db,2026,1,21,'A',$before)!==null,'a later gameweek is not open yet');
$ok(str_contains((string)pcLmsSave($db,2026,1,20,'A',$base+3*3600),'locked'),'locked once your team has kicked off');
$ok(pcLmsSave($db,2026,2,20,'A',$base+3600)!==null,'cannot pick a team that has kicked off');
$ok(pcLmsSave($db,2026,2,20,'D',$base+3600)===null,'but can join on a later match');
$db->exec("UPDATE fixtures SET status='FT',home_score=1,away_score=0 WHERE id IN (1,2)");
$db->exec("INSERT INTO lms_picks(user_id,season,gameweek,team) VALUES(3,2026,20,'A')"); // a second survivor, so the game goes on
$ok(str_contains((string)pcLmsSave($db,2026,1,21,'C',$base+86400),'used'),'a used team is refused');
$ok(pcLmsSave($db,2026,2,21,'B',$base+86400)!==null,'a player who is out cannot pick');
// streak
foreach([1,3] as $f)$db->exec("INSERT INTO predictions VALUES(1,$f)");
$ok(pcStreak($db,1,2026,$base+8*86400)['weeks']===2,'two gameweeks in a row');
$db->exec('DELETE FROM predictions WHERE fixture_id=3');
$ok(pcStreak($db,1,2026,$base+7*86400-3600)===['weeks'=>1,'open'=>true],'this week still open keeps the run');
$ok(pcStreak($db,1,2026,$base+9*86400)['weeks']===0,'a missed week ends it');
// a visitor joins by picking: the player is only made if the pick is good
$db->exec("ALTER TABLE users ADD COLUMN token TEXT");$db->exec("ALTER TABLE users ADD COLUMN display_name TEXT");$db->exec("ALTER TABLE users ADD COLUMN guest_since TEXT");$db->exec("ALTER TABLE users ADD COLUMN onboarding_seen INTEGER");
$db->exec('CREATE TABLE guest_signups(ip_hash TEXT,created_at INTEGER)');$db->exec('DELETE FROM lms_picks');$db->exec("UPDATE fixtures SET status='NS',home_score=NULL,away_score=NULL");
$join=fn(string $team,string $name)=>pcLmsSave($db,2026,0,20,$team,$before,fn()=>pcLmsGuest($db,$name));
$count=fn()=>(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();$n=$count();
$ok(pcLmsSave($db,2026,0,20,'A',$before)!==null,'no pick without a player');
$ok($join('Z','Newcomer')!==null&&$count()===$n,'a bad pick makes no player');
$ok($join('A','x')!==null&&$count()===$n,'a bad name makes no player');
$ok($join('A','Newcomer')===null&&$count()===$n+1&&$db->query("SELECT team FROM lms_picks")->fetchAll(PDO::FETCH_COLUMN)===['A'],'a visitor joins with one pick');
$ok($join('C','newcomer')!==null&&$count()===$n+1,'a taken name is refused');
for($i=0;$i<9;$i++)$last=$join('A','Player'.$i);
$ok($last===PC_SIGNUPS_FULL,'no more than 8 new players an hour from one place');
$w=['fixtures'=>[['ko'=>1000]]];
$ok(pcLmsWhen($w,20,20,999)==='starts gameweek 20','before the first kick-off it says when it starts');
$ok(pcLmsWhen($w,20,20,1001)==='week 1, gameweek 20'&&pcLmsWhen($w,22,20,999)==='week 3, gameweek 22','then which week of the game');
echo $fails?"$fails FAILED\n":"ALL PASS\n";exit($fails?1:0);
