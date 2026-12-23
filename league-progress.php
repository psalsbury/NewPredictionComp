<?php
function friendLeagueProgress(PDO $db,int $leagueId,int $viewerId,DateTimeImmutable $start,DateTimeImmutable $end,string $fixtureSql=''):array{
 // $fixtureSql (pc_period_fixture_sql) narrows a gameweek table to that round's fixtures; it has no week-by-week movement.
 $single=$fixtureSql!=='';
 $q=$db->prepare("SELECT MAX(julianday(f.kickoff_utc)) FROM fixtures f WHERE f.status='FT' AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?) AND julianday(f.kickoff_utc)<=julianday('now')".$fixtureSql);
 $q->execute([$start->format('c'),$end->format('c')]);$last=$single?null:$q->fetchColumn();$weekStart=null;$weekEnd=null;$label='No completed matchweek yet';
 if($last!==false&&$last!==null){
 $timestamp=(int)round(((float)$last-2440587.5)*86400);$day=(new DateTimeImmutable('@'.$timestamp))->setTimezone(new DateTimeZone('Europe/London'))->setTime(0,0);
 $weekStart=$day->modify('-'.(((int)$day->format('N')+2)%7).' days');$weekEnd=$weekStart->modify('+7 days');$label='Week of '.$weekStart->format('d M');
 }
 $q=$db->prepare("SELECT u.id,u.display_name,u.supported_club,CAST(u.is_bot AS INTEGER) is_bot,CAST(COALESCE(u.bot_grade,5) AS INTEGER) bot_grade,l.owner_user_id FROM league_members lm JOIN users u ON u.id=lm.user_id JOIN leagues l ON l.id=lm.league_id WHERE lm.league_id=?");
 $q->execute([$leagueId]);$members=[];foreach($q as $r){$r['id']=(int)$r['id'];$r['pts']=0;$r['before_pts']=0;$r['round_pts']=0;$r['is_owner']=$r['id']===(int)$r['owner_user_id']?1:0;$r['is_you']=$r['id']===$viewerId;unset($r['owner_user_id']);$members[$r['id']]=$r;}
 // Points before the latest completed week, and in it, added up by the database.
 $from=$weekStart?$weekStart->getTimestamp()/86400+2440587.5:9e9;$to=$weekEnd?$weekEnd->getTimestamp()/86400+2440587.5:9e9;
 $sum=function()use($db,$leagueId,$start,$end,$fixtureSql,$from,$to):array{
  $q=$db->prepare("SELECT p.user_id,SUM(COALESCE(p.points,0)),SUM(CASE WHEN julianday(f.kickoff_utc)<$from-0.000005 THEN COALESCE(p.points,0) ELSE 0 END),SUM(CASE WHEN julianday(f.kickoff_utc)>=$from-0.000005 AND julianday(f.kickoff_utc)<$to-0.000005 THEN COALESCE(p.points,0) ELSE 0 END) FROM fixtures f JOIN predictions p ON p.fixture_id=f.id JOIN league_members lm ON lm.user_id=p.user_id AND lm.league_id=? WHERE f.status='FT' AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?) AND julianday(f.kickoff_utc)<=julianday('now')".$fixtureSql.' GROUP BY p.user_id');
  $q->execute([$leagueId,$start->format('c'),$end->format('c')]);return $q->fetchAll(PDO::FETCH_NUM);
 };
 $sums=count($members)>50?pcCached($db,'league-'.$leagueId.'-'.sha1($start->format('c').$end->format('c').$fixtureSql),$sum,sha1(implode(',',array_keys($members)))):$sum();
 foreach($sums as [$id,$all,$was,$round])if(isset($members[(int)$id])){$m=&$members[(int)$id];$m['pts']=(int)$all;$m['before_pts']=$weekStart?(int)$was:0;$m['round_pts']=(int)$round;unset($m);}
 $before=array_values($members);usort($before,fn($a,$b)=>($b['before_pts']<=>$a['before_pts'])?:($a['id']<=>$b['id']));$ranks=[];$prev=null;$rank=0;foreach($before as $i=>$m){if($prev!==$m['before_pts'])$rank=$i+1;$ranks[$m['id']]=$rank;$prev=$m['before_pts'];}
 $rows=array_values($members);usort($rows,fn($a,$b)=>($b['pts']<=>$a['pts'])?:($a['is_bot']<=>$b['is_bot'])?:($a['id']<=>$b['id']));
 $prev=null;$rank=0;$above=null;$mine=null;
 foreach($rows as $i=>&$m){if($prev!==$m['pts']){$above=$prev;$rank=$i+1;}$m['rank']=$rank;$m['movement']=$weekStart?$ranks[$m['id']]-$rank:0;$m['gap']=$above===null?0:$above-$m['pts'];$m['gap_leader']=$rows[0]['pts']-$m['pts'];if($m['is_you'])$mine=$m;$prev=$m['pts'];unset($m['before_pts']);}unset($m);
 return ['members'=>$rows,'you'=>$mine,'week_label'=>$single?'':$label,'has_week'=>$weekStart!==null,'single'=>$single];
}
function leagueMovementHtml(int $move):string{return '<span class="leaguemove '.($move>0?'up':($move<0?'down':'same')).'" aria-label="'.($move>0?'Up '.$move.' places':($move<0?'Down '.abs($move).' places':'No change')).'">'.($move>0?'↑ '.$move:($move<0?'↓ '.abs($move):'—')).'</span>';}
