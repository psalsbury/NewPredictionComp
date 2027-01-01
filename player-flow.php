<?php
// Position in one league for a period ($league 0 = everyone), numbered the same way as that league's table.
function flowLeagueStanding(PDO $db,int $league,int $uid,array $period):array {
 $scope=$league?'u.id IN (SELECT user_id FROM league_members WHERE league_id='.$league.')':'('.pc_listed_sql().' OR u.id='.$uid.')';
 $q=$db->query('SELECT u.id,COALESCE(u.is_bot,0) bot,COALESCE(t.pts,0) pts FROM users u LEFT JOIN '.pcTotalsSql($db,$period['start'],$period['end'],pc_period_fixture_sql($period,'f')).' t ON t.user_id=u.id WHERE '.$scope.' ORDER BY pts DESC,bot,u.id');
 $rows=$q->fetchAll(PDO::FETCH_ASSOC);$rank=null;$pts=0;
 foreach($rows as $i=>$r)if((int)$r['id']===$uid){$pts=(int)$r['pts'];$rank=$league?1+count(array_filter($rows,fn($x)=>(int)$x['pts']>$pts)):$i+1;}
 return ['rank'=>$rank,'pts'=>$pts,'players'=>count($rows)];
}
// The one way into any league: the same row for everyone's league and friends' leagues, each opening on the latest gameweek.
function leagueRowsHtml(PDO $db,int $uid,array $leagues):string {
 require_once __DIR__.'/inc/periods.php';$year=pcSeasonYear();
 $gw=pc_current_gameweek($db,$year);$period=$gw?:pc_period($db,$year,'season');$e=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES);
 $icon=fn($d)=>'<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$d.'</svg>';
 $world=$icon('<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>');
 $group=$icon('<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-4 3-6 6.5-6s6.5 2 6.5 6M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.6c2.2.8 3.5 2.6 3.5 5.4"/>');
 $h='<p class="leaguerowshead">'.$e($period['title']).'</p><ul class="leaguerows">';
 require_once __DIR__.'/inc/league-nudge.php';$solo=pcSoloLeagues($db,$uid);
 foreach(array_merge([['id'=>0,'name'=>'Overall competition']],$leagues) as $l){
  $id=(int)$l['id'];$st=flowLeagueStanding($db,$id,$uid,$period);
  $h.='<li><a class="leaguerow" href="/leagues?'.($id?'league='.$id:'global=1').'"><span class="leaguerowicon">'.($id?$group:$world).'</span>'
   .'<span class="leaguerowname"><strong>'.$e($l['name']).'</strong><small>'.$st['players'].' '.($st['players']===1?'player':'players').($id?'':', bots too').'</small></span>'
   .($uid>0&&$st['rank']!==null?'<span class="leaguerowme"><strong>'.($st['pts']>0?'#'.$st['rank']:'–').'</strong><small>'.$st['pts'].' '.($st['pts']===1?'pt':'pts').'</small></span>':'')
   .'<span class="leaguerowgo" aria-hidden="true">›</span></a>'.(in_array($id,$solo,true)?pcSoloNudge((string)$l['name'],(string)($l['code']??'')):'').'</li>';
 }
 return $h.'</ul>';
}
// Signed-in home: one slim line, then straight into the matches.
function renderPlayerHome(PDO $db,int $uid,array $user,array $week,array $leagues,DateTimeImmutable $start,DateTimeImmutable $end,array $pred):void {
 if(!empty($_GET['screen'])||$uid<1)return;
 $q=$db->prepare('SELECT COALESCE(SUM(p.points),0) FROM predictions p JOIN fixtures f ON f.id=p.fixture_id WHERE p.user_id=? AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?)');
 $q->execute([$uid,$start->format('c'),$end->format('c')]);$points=(int)$q->fetchColumn();$n=count($leagues);$weeks=pcRecentWeeks($db,$uid,pcSeasonYear());$wn=count($weeks);
 require_once __DIR__.'/inc/streak.php';$streak=pcStreak($db,$uid,pcSeasonYear());
 ?>
<section class="flowhome flowstrip" aria-label="Your season"><p class="flowhello">Hi, <strong><?=htmlspecialchars((string)$user['display_name'])?></strong></p><a href="/leagues?global=1&amp;table=season&amp;focus=me#my-league-position"><strong><?=$points?></strong> season pts</a><a href="/leagues"><strong><?=$n?></strong> <span class="wideonly">friend </span><?=$n===1?'league':'leagues'?></a><?php if($streak['weeks']>1):?><a class="streak" href="/awards" title="Gameweeks in a row with a pick"><span aria-hidden="true">🔥</span> <strong><?=$streak['weeks']?></strong> <span class="wideonly">gameweeks </span>in a row<?=$streak['open']?' · pick to keep it':''?></a><?php endif;?><?php if($weeks):?><a class="formlink" href="/my-results?tab=performance"><span>Last <?=$wn>1?$wn.' ':''?><span class="wideonly">gameweek<?=$wn>1?'s':''?></span><span class="phoneonly">GW<?=$wn>1?'s':''?></span></span> <?=pcWeekStrip($weeks)?></a><?php endif;?></section>
<?php }
// Leagues and the wider competition, under the matches.
function renderPlayerHomeLeagues(PDO $db,int $uid,array $leagues):void {
 if(!empty($_GET['screen'])||$uid<1)return;
 ?>
<section class="flowhome flowleagues" aria-label="My leagues"><h2>My leagues</h2><?=leagueRowsHtml($db,$uid,array_slice($leagues,0,3))?><?php if(count($leagues)>3):?><p class="flowmuted"><a href="/leagues">All <?=count($leagues)+1?> leagues →</a></p><?php endif;?><?php if(!$leagues):?><p class="flowmuted"><a href="/leagues#lname">Create a league</a> and invite your friends, or <a href="/leagues#lcode">join with a code</a>.</p><?php endif;?><div class="homefeatureactions"><a class="ghost" href="/can-you-beat-the-bots">Can you beat the bots? →</a><a class="ghost" href="/recap">Player recaps →</a></div></section>
<?php }
