<?php
declare(strict_types=1);
require_once __DIR__.'/inc/bot-name.php';
require_once __DIR__.'/inc/config.php';
require_once __DIR__.'/inc/recap.php';
require_once __DIR__.'/inc/score-odds.php';
require_once __DIR__.'/inc/charts.php';
require_once __DIR__.'/inc/bot-levels.php';
require_once __DIR__.'/inc/periods.php';
require_once __DIR__.'/inc/session.php';
require_once __DIR__.'/clubs.php';
require_once __DIR__.'/bot-insights.php';
require_once __DIR__.'/player-nav.php';
header('Cache-Control: private, no-store'); // shows the signed-in player's own row
date_default_timezone_set('Europe/London');
$db=new PDO('sqlite:file:'.pc_db_path().'?mode=ro',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function re($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function rf(array $r):string{return '<a href="/fixtures/'.(int)$r['id'].'">'.re($r['home'].' '.$r['actual_home'].'–'.$r['actual_away'].' '.$r['away']).'</a>';}
// How the players got on against the bots: the best of each, then who beat which level (same rule as /can-you-beat-the-bots).
function recapBots(?array $d,bool $progress,string $pw,string $botKey):string{
 if(!$d||!$d['players'])return '';
 $top=$d['players'][0];$lead=array_values(array_filter($d['players'],fn($p)=>$p['pts']===$top['pts']));
 $max=max(array_column($d['levels'],'pts'));$bots=[];$grade=0;foreach($d['levels'] as $g=>$l)if($l['pts']===$max){$grade=$grade?:(int)$g;$bots=array_merge($bots,$l['names']);}
 $beat=[];foreach($d['players'] as $p)if($p['beat'])$beat[min($p['beat'])][]=$p['name'];ksort($beat);
 $won=$top['pts']<=>$max;$names=fn(array $n)=>count($n)>4?count($n).' players':implode(', ',$n);
 $h='<section class="panel s1card"><h2>Players v the bots</h2><p><strong>'.($won>0?($progress?'The best player is ahead of every bot.':'The best player beat every bot.'):($won<0?($progress?'The best bot is ahead of every player.':'The best bot beat every player.'):'The best player and the best bot are level.')).'</strong></p>'
  .pcPlainBars([[$names(array_column($lead,'name')),$top['pts'],$top['pts'].' pts','you'],[count($bots)===1?$bots[0].' ('.pcBotLabel((int)$grade).')':count($bots).' bots tied',$max,$max.' pts','sim']],max(1,$top['pts'],$max))
  .'<div class="chartkey"><span><i class="cs-you"></i>Best player</span><span><i class="cs-sim"></i>Best bot</span></div>';
 if($beat){$h.='<ul class="recaplevels">';foreach($beat as $g=>$who)$h.='<li><span class="blbadge">'.pcSimLevelIcon((int)$g,24).pcBotLabel((int)$g).'s</span> '.($progress?'being beaten by ':'beaten by ').re($names($who)).'</li>';$h.='</ul>';}
 else $h.='<p>'.($progress?'Nobody is beating a bot level yet.':'Nobody beat a bot level this '.$pw.'.').'</p>';
 return $h.'<p class="recapmore"><a href="/can-you-beat-the-bots?period='.re($botKey).'">See every bot level →</a></p></section>';
}
// The page's three views share the Season | Month | Gameweek picker used on Beat the bots and the league tables.
$period=in_array($_GET['period']??'',['month','season'],true)?$_GET['period']:'week';
$tz=new DateTimeZone('Europe/London');$now=new DateTimeImmutable('now',$tz);$missing=function():never{http_response_code(404);exit('Recap not found');};
$pw=['week'=>'gameweek','month'=>'month','season'=>'season'][$period];$progress=false;$awardKey='';
$between=function(DateTimeImmutable $a,DateTimeImmutable $b)use($db):array{
 $q=$db->prepare('SELECT id,status,home_score,away_score,kickoff_utc FROM fixtures WHERE julianday(kickoff_utc)>=julianday(?) AND julianday(kickoff_utc)<julianday(?)');
 $q->execute([$a->format('c'),$b->format('c')]);return $q->fetchAll(PDO::FETCH_ASSOC);
};
if($period==='month'){
 $month=$_GET['month']??$now->format('Y-m');
 if(!is_string($month)||!preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D',$month)||$month>$now->format('Y-m'))$missing();
 $start=new DateTimeImmutable($month.'-01',$tz);$fixtures=$between($start,$start->modify('+1 month'));
 $label=$start->format('F Y');$progress=$month===$now->format('Y-m');$awardKey='month:'.$month;$botKey='month:'.$month;
 $year=(int)$start->format('Y')-((int)$start->format('n')<7?1:0);$pickerKey=$month;
}elseif($period==='season'){
 $year=$_GET['season']??(string)pcSeasonYear();
 if(!is_string($year)||!preg_match('/^20[0-9]{2}$/D',$year)||(int)$year>pcSeasonYear())$missing();
 $year=(int)$year;$fixtures=$between(new DateTimeImmutable($year.'-07-01',$tz),new DateTimeImmutable(($year+1).'-07-01',$tz));
 $label='Season '.$year.'/'.substr((string)($year+1),2);$awardKey='season:'.$year;$botKey='season:'.$year;$pickerKey='season';
}else{
 // Opens on the latest gameweek with a result; the picker can also open one that has only just started.
 $latest=$db->query("SELECT g.season,g.gameweek FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id WHERE f.status IN ('FT','AET','PEN') AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL AND julianday(f.kickoff_utc)<=julianday('now') ORDER BY g.season DESC,g.gameweek DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC)?:null;
 $year=(int)($latest['season']??pcSeasonYear());$gw=(int)($latest['gameweek']??0);
 if(isset($_GET['week'])){
  if(!is_string($_GET['week'])||!ctype_digit($_GET['week']))$missing();
  $gw=(int)$_GET['week'];if(isset($_GET['season'])){if(!is_string($_GET['season'])||!preg_match('/^20[0-9]{2}$/D',$_GET['season']))$missing();$year=(int)$_GET['season'];}
  if(empty(pc_period($db,$year,'gw'.$gw)['started']))$missing();
 }
 $q=$db->prepare('SELECT f.id,f.status,f.home_score,f.away_score,f.kickoff_utc FROM fixtures f JOIN fixture_gameweeks g ON g.fixture_id=f.id WHERE g.season=? AND g.gameweek=?');
 $q->execute([$year,$gw]);$fixtures=$q->fetchAll(PDO::FETCH_ASSOC);
 $label=$gw?'Gameweek '.$gw.' · '.$year.'/'.substr((string)($year+1),2):'Weekly';$awardKey='gw:'.$year.'-'.$gw;$botKey='week:'.$year.':'.$gw;$pickerKey='gw'.$gw;
}
$recapHref=fn(string $k):string=>$k==='season'?'/recap?period=season&season='.$year:(str_starts_with($k,'gw')?'/recap?period=week&season='.$year.'&week='.substr($k,2):'/recap?period=month&month='.$k);
$done=[];
foreach($fixtures as $f){
 if(pcIsFinished($f)&&strtotime($f['kickoff_utc'])<=time())$done[]=(int)$f['id'];
 elseif(!pcIsCalledOff($f))$progress=true;
}
require_once __DIR__.'/inc/awards.php';$periodAwards=pcAwardsForPeriod($db,$awardKey,$period==='season'?[]:$done); // the season view lists season awards only
// Worked out once whenever results change, then shared by every visitor (inc/totals.php). Long lists of names are cut here.
$make=function()use($db,$fixtures,$done):array{
 $s=recapData($db,$done);$ms=pcMarketStats($db,$done);unset($s['players'],$s['matches'],$s['rare']);
 $s['exacts']=array_map(fn($x)=>['r'=>$x['entries'][0],'names'=>array_column(array_slice($x['entries'],0,4),'display_name'),'n'=>count($x['entries']),'total'=>$x['total'],'share'=>$x['share']],$s['exacts']);
 $best=[];foreach($s['best'] as $r){$k=$r['id'].'|'.$r['home_score'].'-'.$r['away_score'];$best[$k]??=['r'=>$r,'names'=>[],'n'=>0];if(++$best[$k]['n']<=4)$best[$k]['names'][]=$r['display_name'];}$s['best']=array_values($best);
 $s['hards']=count($s['hard']);$s['hard']=array_slice($s['hard'],0,3);$s['sharps']=count($s['sharp']);$s['sharp']=array_slice($s['sharp'],0,3);
 $chance=[];foreach($ms['called'] as $c)$chance[(int)$c['fixture']['id']]=pcOneIn($c['prob']); // how likely each exact score was
 $luck=array_map(fn($p)=>['id'=>$p['id'],'name'=>$p['name'],'points'=>$p['points'],'expected'=>$p['expected'],'luck'=>$p['luck']],array_values($ms['players']));usort($luck,fn($a,$b)=>$b['luck']<=>$a['luck']);
 return ['ladder'=>pcBotLadder($db,$fixtures,0),'s'=>$s,'chance'=>$chance,'luck'=>$luck];
};
['ladder'=>$ladder,'s'=>$s,'chance'=>$chance,'luck'=>$luck]=$done?pcCached($db,'recap-'.$period.'-'.$year.'-'.$pickerKey,$make):$make();
$beat=array_column($ladder['players']??[],'beat','id'); // which bot levels each player beat
$me=!empty($_COOKIE['pc_token'])?(int)(pc_user_from_cookie(new PDO('sqlite:'.pc_db_path(),null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]))['id']??0):0;
$n=fn(int $x,string $one,string $many=''):string=>$x.' '.($x===1?$one:($many?:$one.'s'));
function recapTable(array $table,array $beat,int $me,int $page,callable $href):string{
 $head='<table class="bltable"><thead><tr><th>#</th><th class="l">Player</th><th>Points</th><th class="x">Exact</th><th class="m">Results</th><th class="m">Played</th><th>Bots beaten</th></tr></thead><tbody>';$rows=[];
 foreach($table as $p){$b=$beat[$p['id']]??[];$mine=$p['id']===$me;
  $rows[]=['mine'=>$mine,'html'=>'<tr'.($mine?' class="me"':'').'><td>'.$p['rank'].'</td><td class="l">'.($mine?'You':re($p['name'])).'</td><td><b>'.$p['points'].'</b></td><td class="x">'.$p['exact'].'</td><td class="m">'.$p['correct'].'</td><td class="m">'.$p['picks'].'</td><td>'.($b?'<span class="blbadge">'.pcSimLevelIcon((int)min($b),20).pcBotLevelWord((int)min($b)).'</span>':'<span class="blnone">None</span>').'</td></tr>'];}
 return pcPlayerTable($rows,$head,$page,$href);
}
function recapExact(array $x,array $chance,bool $rarest):string{
 $r=$x['r'];return '<li>'.rf($r).($rarest?' <span class="s1badge">Rarest</span>':'').'<br><strong>'.re(pcNames($x['names'],$x['n'])).'</strong> · '.$x['n'].' of '.$x['total'].' got it'.(isset($chance[(int)$r['id']])?' · '.$chance[(int)$r['id']].' chance':'').'</li>';
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=re($label)?> recap | PredictionComp</title><meta name="robots" content="noindex,follow"><link rel="icon" href="/favicon.svg"><link rel="preload" href="/assets/fonts/barlow-500.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/fonts/barlow-600.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/fonts/barlow-700.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/fonts/barlow-condensed-700.woff2" as="font" type="font/woff2" crossorigin><link rel="stylesheet" href="/player-nav.css?v=14"><link rel="stylesheet" href="/assets/theme.css?v=20261019"><style>
*{box-sizing:border-box}body{margin:0}body>header,footer{max-width:1050px;margin:auto;padding:20px}h2{font-size:23px}p{line-height:1.65}.panel{border:1px solid var(--line-soft,#263949);padding:18px}
/* Recap only: everyone's totals, and the wider table */
.recapkicker{font-size:14px;color:var(--gold,#78d7cf);font-weight:600}
.recapstats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));margin:14px 0;padding:0 0 14px;border-bottom:1px solid var(--line,#304655)}.recapstats div{text-align:center}.recapstats dd{margin:0;font:700 26px/1.1 var(--display,system-ui);color:var(--text,#eef5f8)}.recapstats dd small{font:600 16px/1 var(--font,system-ui);color:var(--gold,#78d7cf)}.recapstats dt{margin-top:4px;font-size:13px;color:var(--text-2,#b4c7d2)}.recapstats div{display:flex;flex-direction:column-reverse;justify-content:flex-end}
.recapmore{margin:10px 0 0}.recaplevels{list-style:none;margin:14px 0 0;padding:0}.recaplevels li{display:flex;align-items:center;gap:12px;padding:8px 0;border-top:1px solid var(--line,#304655)}.recaplevels .blbadge{flex:none}
.luckcard .divbars .behind,.luckcard .chartkey .cs-sim{background:var(--ch-flat,#71879a)}.recapend{font-size:14px;color:var(--text-2,#b4c7d2)}
main a{text-decoration:none}main a:hover{text-decoration:underline}footer{text-align:center}
@media(max-width:360px){.bltable .x{display:none}}
@media(max-width:650px){.bltable .m{display:none}.bltable .l{width:99%}.bltable th:last-child{white-space:normal;line-height:1.2}.panel.s1card{padding:18px 14px}body>header,footer{padding:16px}.recapstats dd{font-size:23px}.recapstats dt{font-size:12px}}
</style><link rel="stylesheet" href="/assets/odds.css?v=13"><link rel="stylesheet" href="/assets/charts.css?v=4"><link rel="stylesheet" href="/assets/mobile.css?v=2"><link rel="stylesheet" href="/assets/period-picker.css?v=3"><link rel="stylesheet" href="/assets/bot-levels.css?v=4"></head><body><header class="siteheader"><?php siteHeaderNavigation();?></header><main class="resultspage"><?=resultsNavigation('/recap')?><h1>Recaps</h1><p class="s1intro">Who did best, and the calls worth talking about.</p>
<?=pc_period_picker_html($db,$year,$pickerKey,$recapHref,'recap')?>
<?php if(!$s['picks']):?><section class="botladder"><h2>Nothing to show yet</h2><p>The recap appears here once matches have finished.</p></section><?php else:?>
<section class="botladder" aria-label="<?=re($label)?>"><p class="recapkicker"><?=$progress?'Leading the '.$pw.' so far':'Player of the '.$pw?></p><?php if($s['top']):$t=$s['top'][0];?><h2><?=re(count($s['top'])>3?pcNames(array_column($s['top'],'name'),null,2):implode(' & ',array_column($s['top'],'name')))?></h2><p><?=$n($t['points'],'point')?><?=count($s['top'])===1?' · '.$n($t['exact'],'exact score').' · '.$n($t['correct'],'correct result'):' each'?></p><?php else:?><h2>Nobody has scored<?=$progress?' yet':''?></h2><?php endif;?></section>
<section class="panel s1card" id="players"><h2>How everyone did</h2><dl class="recapstats"><?php foreach([[$s['picks'],$s['picks']===1?'Prediction':'Predictions',''],[$s['correct'],'Correct results',round(100*$s['correct']/$s['picks']).'%'],[$s['exact'],'Exact scores',round(100*$s['exact']/$s['picks']).'%']] as [$value,$caption,$share]):?><div><dt><?=re($caption)?></dt><dd><?=re($value)?><?=$share!==''?' <small>'.$share.'</small>':''?></dd></div><?php endforeach;?></dl><p class="note">“Bots beaten” is the hardest level each player outscored.</p><?=recapTable($s['table'],$beat,$me,pcListPage(),fn(int $p)=>$recapHref($pickerKey).'&players='.$p.'#players')?></section>
<?php if($periodAwards):?><section class="panel s1card"><h2>Awards won</h2><ul class="awardlist"><?php foreach(pcAwardsGrouped($periodAwards) as $a)echo pcAwardBadge($a,true);?></ul></section><?php endif;?>
<?=recapBots($ladder,$progress,$pw,$botKey)?>
<section class="panel s1card"><h2>Exact scores</h2><?php if(!$s['exacts']):?><p>None<?=$progress?' yet':' this '.$pw?>.</p><?php else:$rows=[];foreach($s['exacts'] as $x)$rows[]=recapExact($x,$chance,abs($x['share']-$s['exacts'][0]['share'])<1e-9);?><ul class="s1list"><?=implode('',array_slice($rows,0,5))?></ul><?php if(count($rows)>5):?><details class="charttable"><summary>Show all <?=count($rows)?> matches</summary><ul class="s1list"><?=implode('',array_slice($rows,5))?></ul></details><?php endif;endif;?></section>
<div class="s1grid"><section class="panel s1card"><h2>Boldest correct call</h2><?php if(!$s['best']):?><p>None yet.</p><?php else:?><ul class="s1list"><?php foreach(array_slice($s['best'],0,4) as $x):$r=$x['r'];?><li><?=rf($r)?><br><strong><?=re(pcNames($x['names'],$x['n']))?></strong> said <?=re($r['home_score'].'–'.$r['away_score'])?><?=recapPoints($r)===5?' <span class="s1badge">Exact</span>':''?> · odds of <?=number_format($r['price'],2)?></li><?php endforeach;?></ul><?php endif;?></section>
<section class="panel s1card"><h2>Hardest to call</h2><?php if(!$s['hard']):?><p>Not enough predictions yet.</p><?php else:?><ul class="s1list"><?php foreach($s['hard'] as $m):?><li><?=rf($m['fixture'])?><br><?=$m['correct']===0?'None of '.$m['picks'].' players':$m['correct'].' of '.$m['picks'].' players'?> got the result right</li><?php endforeach;?></ul><?php if($s['hards']>3):?><p class="note">And <?=$s['hards']-3?> more.</p><?php endif;endif;?></section></div>
<details class="s1more"><summary>More recap stats</summary><div class="s1grid"><section class="panel s1card"><h2>Best points per match</h2><?php if(!$s['sharp']):?><p>Nobody has made <?=$s['sharpMin']?> predictions yet.</p><?php else:?><ul class="s1list"><?php foreach($s['sharp'] as $p):?><li><strong><?=re($p['name'])?></strong> · <?=number_format($p['points']/$p['picks'],2)?><br><?=$p['points']?> points from <?=$p['picks']?> matches</li><?php endforeach;?></ul><?php if($s['sharps']>3):?><p class="note">And <?=$s['sharps']-3?> more.</p><?php endif;endif;?><p class="note">At least <?=$s['sharpMin']?> predictions needed.</p></section>
<?php if($s['crowd']['called']):?><section class="panel s1card"><h2>Wisdom of the crowd</h2><p>The most popular result was right in <strong><?=$s['crowd']['right']?> of <?=$s['crowd']['called']?></strong> matches.</p></section><?php endif;?>
<?php if($luck):$at=array_search($me,array_column($luck,'id'),true);[$bars,$trim]=pcTrimChart(array_map(fn($p)=>[$p['name'],$p['luck'],$p['name'].': got '.$p['points'].', picks usually earn '.number_format($p['expected'],1)],$luck),$at===false?null:$at);?><section class="panel s1card s1wide luckcard"><h2>Who got lucky?</h2><p class="note">Points won against what the odds say each player’s picks usually earn. Jokers are left out.<?=$trim?' '.$trim:''?></p><?=pcDivergingBars($bars)?><div class="chartkey"><span><i class="cs-you"></i>Lucky</span><span><i class="cs-sim"></i>Unlucky</span></div></section><?php endif;?></div></details>
<?php endif;?>
<p class="recapend">Real players only, unless a bot is named.</p></main><footer><a href="/about">About</a> · <a href="/how-it-works">How it works</a> · <a href="/privacy">Privacy Policy</a> · <a href="/contact">Contact</a></footer><?php playerNavigation();?></body></html>
