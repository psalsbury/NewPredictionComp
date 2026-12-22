<?php
function flowLeagueStanding(PDO $db,int $league,int $uid,DateTimeImmutable $start,DateTimeImmutable $end):array {
 $q=$db->prepare('SELECT u.id,COALESCE(SUM(CASE WHEN f.id IS NOT NULL THEN p.points ELSE 0 END),0) pts FROM league_members m JOIN users u ON u.id=m.user_id LEFT JOIN predictions p ON p.user_id=u.id LEFT JOIN fixtures f ON f.id=p.fixture_id AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?) WHERE m.league_id=? GROUP BY u.id');
 $q->execute([$start->format('c'),$end->format('c'),$league]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$pts=0;foreach($rows as $r)if((int)$r['id']===$uid)$pts=(int)$r['pts'];return ['rank'=>1+count(array_filter($rows,fn($r)=>(int)$r['pts']>$pts)),'pts'=>$pts];
}
function renderOverallLeagues(bool $listed,int $uid):void { ?>
<section class="flowoverall"><h3>Play against everyone</h3><p>One set of predictions counts in every league.</p><div class="overallchoices"><a href="/leagues?global=1"><strong>This month</strong><span><?= (new DateTimeImmutable('now',new DateTimeZone('Europe/London')))->format('F') ?> table →</span></a><a href="/leagues?global=1&amp;table=season"><strong>Season</strong><span>Full season table →</span></a></div><?php if($uid<1):?><p class="flowmuted">Save your first prediction to join in.</p><?php elseif(!$listed):?><p class="flowmuted">Your row is visible only to you until you predict in two matchweeks or add an email.</p><?php endif;?></section>
<?php }
// Signed-in home: one slim line, then straight into the matches.
function renderPlayerHome(PDO $db,int $uid,array $user,array $week,array $leagues,DateTimeImmutable $start,DateTimeImmutable $end,array $pred):void {
 if(!empty($_GET['screen'])||$uid<1)return;
 $q=$db->prepare('SELECT COALESCE(SUM(p.points),0) FROM predictions p JOIN fixtures f ON f.id=p.fixture_id WHERE p.user_id=? AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?)');
 $q->execute([$uid,$start->format('c'),$end->format('c')]);$points=(int)$q->fetchColumn();$n=count($leagues);$form=pcRecentForm($db,$uid,5);
 ?>
<section class="flowhome flowstrip" aria-label="Your season"><p class="flowhello">Hi, <strong><?=htmlspecialchars((string)$user['display_name'])?></strong></p><a href="/leagues?global=1&amp;table=<?=(new DateTimeImmutable('now',new DateTimeZone('Europe/London')))->format('Y-m')?>&amp;focus=me#my-league-position"><strong><?=$points?></strong> season pts</a><a href="/leagues"><strong><?=$n?></strong> <span class="wideonly">friend </span><?=$n===1?'league':'leagues'?></a><?php if($form):?><a class="formlink" href="/my-results?tab=performance">Form <?=pcFormStrip($form)?></a><?php endif;?></section>
<?php }
// Leagues and the wider competition, under the matches.
function renderPlayerHomeLeagues(PDO $db,int $uid,array $leagues,DateTimeImmutable $start,DateTimeImmutable $end):void {
 if(!empty($_GET['screen'])||$uid<1)return;
 ?>
<section class="flowhome flowleagues" aria-label="My leagues"><h2>My leagues</h2><div class="flowleaguegrid"><a class="flowleague" href="/leagues?global=1"><strong>Overall competition</strong><span>Everyone, including bots</span><b>View table →</b></a><?php foreach(array_slice($leagues,0,3) as $l):$standing=flowLeagueStanding($db,(int)$l['id'],$uid,$start,$end);?><article class="flowleague"><strong><?=htmlspecialchars($l['name'])?></strong><span>Season #<?=$standing['rank']?> · <?=$standing['pts']?> pts · <?=(int)$l['member_count']?> members</span><div><a href="/leagues?league=<?=(int)$l['id']?>">View league →</a><button class="textbtn" type="button" data-name="<?=htmlspecialchars($l['name'],ENT_QUOTES)?>" data-code="<?=htmlspecialchars($l['code'],ENT_QUOTES)?>" onclick="shareLeague(this.dataset.name,this.dataset.code)">Invite friends</button></div></article><?php endforeach;?></div><?php if(!$leagues):?><p class="flowmuted"><a href="/leagues#lname">Create a league</a> and invite your friends, or <a href="/leagues#lcode">join with a code</a>.</p><?php endif;?><div class="homefeatureactions"><a class="ghost" href="/can-you-beat-sim1">Can you beat SIM1? →</a><a class="ghost" href="/recap">Player recaps →</a></div></section>
<?php }
