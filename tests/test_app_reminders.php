<?php
// FA Cup reminders for the app: only open ties without a pick, grouped by round. php tests/test_app_reminders.php
declare(strict_types=1);
require __DIR__.'/../inc/cup.php';require_once __DIR__.'/../inc/league-share.php';
$bad=0;function same(string $w,$g,$x):void{global $bad;if($g===$x)return;$bad++;echo "FAIL $w: got ",json_encode($g),', wanted ',json_encode($x),"\n";}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
same('no cup tables yet',pcCupReminders($db,1),[]);
$db->exec('CREATE TABLE cup_fixtures(id INTEGER PRIMARY KEY,season INTEGER,round INTEGER,kickoff_utc TEXT,home TEXT,away TEXT,status TEXT);CREATE TABLE cup_predictions(user_id INTEGER,fixture_id INTEGER)');
$at=fn(string $t)=>gmdate('Y-m-d\TH:i:s\Z',strtotime($t));
$add=$db->prepare('INSERT INTO cup_fixtures VALUES(?,2026,?,?,?,?,?)');
foreach([[1,3,'-1 hour','A','B','LIVE'],[2,3,'+2 days','C','D','NS'],[3,3,'+3 days','E','F','NS'],[4,3,'+4 days','G','H','PST'],[5,3,'-1 hour','K','L','NS'],[6,4,'+20 days','M','N','NS'],[7,5,'+40 days','O','P','NS']] as $r)$add->execute([$r[0],$r[1],$at($r[2]),$r[3],$r[4],$r[5]]);
$r=pcCupReminders($db,1);same('rounds',array_column($r,'round'),['third round','fourth round']);same('missing',array_column($r,'missing'),[2,1]);same('first tie',$r[0]['first'],'C v D');
$db->exec('INSERT INTO cup_predictions VALUES(1,2),(2,3)');
$r=pcCupReminders($db,1);same('picked tie left out',[$r[0]['first'],$r[0]['missing']],['E v F',1]);
$db->exec('INSERT INTO cup_predictions VALUES(1,3),(1,6)');same('all picked',pcCupReminders($db,1),[]);
same('invite link',pcLeagueInviteUrl('AB12CD'),'https://predictioncomp.com/join/AB12CD');
echo $bad?"$bad failed\n":"PASS\n";exit($bad?1:0);
