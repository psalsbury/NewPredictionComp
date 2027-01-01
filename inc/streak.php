<?php
declare(strict_types=1);
// Playing streak: gameweeks in a row with at least one pick. A week only breaks it once all its matches have
// kicked off; until then it is still open (tests/test_lms.php). Awards for 5 and 10 are given by bin/awards.py.
function pcStreak(PDO $db,int $uid,int $season,?int $now=null):array{
 $q=$db->prepare("SELECT g.gameweek,SUM(julianday(f.kickoff_utc)<=julianday(:now)) started,
   SUM(julianday(f.kickoff_utc)>julianday(:now) AND julianday(f.kickoff_utc)<julianday(:now,'+7 days') AND COALESCE(f.status,'') NOT IN ('PST','CANC','ABD')) soon,
   COUNT(p.fixture_id) picks
  FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id LEFT JOIN predictions p ON p.fixture_id=f.id AND p.user_id=:uid
  WHERE g.season=:season AND COALESCE(f.status,'')<>'SIM' GROUP BY g.gameweek ORDER BY g.gameweek");
 $q->execute([':now'=>gmdate('Y-m-d H:i:s',$now??time()),':uid'=>$uid,':season'=>$season]);
 $n=0;$open=false;
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $w){
  $started=(int)$w['started']>0;$soon=(int)$w['soon']>0;
  if(!$started&&!$soon&&!(int)$w['picks'])continue;        // not here yet
  if((int)$w['picks']){if($started||$soon){$n++;$open=false;}continue;}
  if($soon)$open=true;                                       // can still be picked
  else $n=0;
 }
 return ['weeks'=>$n,'open'=>$open&&$n>0];
}
