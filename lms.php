<?php
declare(strict_types=1);
// /last-man-standing: pick one team to win each gameweek. Rules and workings in inc/lms.php.
require_once __DIR__.'/inc/config.php';
require_once __DIR__.'/inc/listing.php';
require_once __DIR__.'/clubs.php';
require_once __DIR__.'/inc/lms.php';
require_once __DIR__.'/password-auth.php';
require_once __DIR__.'/player-nav.php';
date_default_timezone_set('Europe/London');
$db=new PDO('sqlite:'.pc_db_path(),null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>10]);
$user=pc_user_from_cookie($db);$uid=(int)($user['id']??0);
header('Cache-Control: private, no-store');
$season=pcSeasonYear();$ready=pcLmsReady($db);
$league=is_string($_GET['league']??null)?(int)$_GET['league']:0;
$error=null;
if($ready&&$_SERVER['REQUEST_METHOD']==='POST'){
 if(!pc_csrf_ok($_POST))$error='Please try that again.';
 elseif($uid<1&&trim((string)($_POST['website']??''))!=='')$error='Please try that again.'; // hidden box that only a bot fills in
 else{
  $made=0;
  $error=pcLmsSave($db,$season,$uid,(int)($_POST['gameweek']??0),(string)($_POST['team']??''),null,$uid>0?null:function()use($db,&$made){$r=pcLmsGuest($db,(string)($_POST['name']??''));if(is_int($r))$made=$r;return $r;});
  if($error===null&&$made)pc_start_session($db,$made,false);
 }
 if($error===null){header('Location: /last-man-standing?saved=1'.($league?'&league='.$league:''),true,303);exit;}
}
$csrf=pc_csrf_token();$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$data=$ready?pcLmsLoad($db,$season):['weeks'=>[],'picks'=>[],'state'=>null];
['weeks'=>$weeks,'picks'=>$picks,'state'=>$s]=$data;
$now=time();$gw=$s['week']??null;$week=$gw?$weeks[$gw]:null;
$mine=$gw?($picks[$gw][$uid]??null):null;
$entered=$s&&in_array($uid,$s['entrants'],true);$out=$s['out'][$uid]??null;
$canPlay=$week&&($s['joining']||($uid>0&&$entered&&!$out));
$guest=$uid>0&&empty($user['email']);
$locked=$mine!==null&&($m=pcLmsMatch($week,$mine))&&$m['ko']<=$now&&!pcLmsOff($m,$week);
$q=$db->prepare('SELECT l.id,l.name,l.code FROM league_members x JOIN leagues l ON l.id=x.league_id WHERE x.user_id=? ORDER BY l.name');$q->execute([$uid]);
$leagues=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $l)$leagues[(int)$l['id']]=$l;
if(!isset($leagues[$league]))$league=0;

// Everyone in this game (or those in one league): still in first, then by how long they lasted.
$people=[];$ids=$s?$s['entrants']:[];
foreach($s['past']??[] as $p)$ids=array_merge($ids,$p['winners']);
if($ids){
 $in=implode(',',array_map('intval',array_unique($ids)));
 $q=$db->prepare("SELECT u.id,u.display_name,u.supported_club,1 shown,".($league?'EXISTS(SELECT 1 FROM league_members m WHERE m.league_id='.$league.' AND m.user_id=u.id)':'1')." inscope FROM users u WHERE u.id IN ($in)");
 $q->execute();foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)$people[(int)$r['id']]=$r;
}
$rows=[];foreach($s['entrants']??[] as $id)if(isset($people[$id])&&$people[$id]['shown']&&$people[$id]['inscope'])$rows[$id]=$people[$id];
uksort($rows,fn($a,$b)=>[isset($s['out'][$a]),-($s['out'][$a]['week']??0),$a!==$uid,strtolower($rows[$a]['display_name'])]<=>[isset($s['out'][$b]),-($s['out'][$b]['week']??0),$b!==$uid,strtolower($rows[$b]['display_name'])]);
$entrants=count($s['entrants']??[]);$left=$entrants-count($s['out']??[]);
$crest=fn(string $t)=>'<img src="/club-logo.php?team='.urlencode($t).'" alt="" width="30" height="30" loading="lazy">';
$button=function(array $f,string $team)use($canPlay,$locked,$mine,$s,$uid,$gw,$week,$now,$e,$crest):string{
 $used=$s['used'][$uid][$team]??null;$used=$used===$gw?null:$used;
 $started=$f['ko']<=$now||pcLmsOff($f,$week)||pcLmsFinal($f);$chosen=$mine===$team;
 $first=pcLmsMatch($week,$team)['id']===$f['id'];
 $off=!$canPlay||$locked||$started||$used!==null||!$first;
 $note=$chosen?'Your pick':($used!==null?'Used GW'.$used:'');
 return '<button type="submit" name="team" value="'.$e($team).'" class="lmsteam'.($chosen?' chosen':'').($used!==null?' used':'').'"'.($off?' disabled':'').($chosen?' aria-pressed="true"':'').'>'.$crest($team).'<span><strong>'.$e($team).'</strong>'.($note!==''?'<small>'.$note.'</small>':'').'</span></button>';
};
$say='';
if($week){
 if($uid<1)$say=$canPlay?'<b>Choose a name, then tap the team you think will win.</b> No sign-up needed.':'This game has already started. You can join the next one.';
 elseif($out)$say='You’re out. '.($out['team']===null?'No pick was made':$e($out['team']).' didn’t win').' in gameweek '.(int)$out['week'].'. The next game starts when this one has a winner.';
 elseif($mine!==null)$say='✓ <b>'.$e($mine).'</b> to win.'.($locked?' Good luck.':' You can change it until they kick off.');
 elseif($canPlay)$say=$entered?'<b>You’re still in.</b> Pick your team for gameweek '.$gw.'.':'<b>Pick a team to join.</b>';
 else $say='This game has already started. You can join the next one.';
}
$fonts='';foreach(['barlow-500','barlow-600','barlow-700','barlow-condensed-700'] as $x)$fonts.='<link rel="preload" href="/assets/fonts/'.$x.'.woff2" as="font" type="font/woff2" crossorigin>';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Free Premier League Last Man Standing Game | PredictionComp</title><meta name="description" content="Play Last Man Standing free online with friends. Pick one Premier League team to win each gameweek, never the same team twice, and outlast everyone. No entry fee, no betting."><meta property="og:type" content="website"><meta property="og:site_name" content="PredictionComp"><meta property="og:title" content="Free Premier League Last Man Standing Game | PredictionComp"><meta property="og:description" content="Play Last Man Standing free online with friends. Pick one Premier League team to win each gameweek, never the same team twice, and outlast everyone. No entry fee, no betting."><meta property="og:url" content="https://predictioncomp.com/last-man-standing"><meta property="og:image" content="https://predictioncomp.com/assets/og-image.png"><meta name="twitter:card" content="summary_large_image"><?php if($_GET):?><meta name="robots" content="noindex,follow"><?php endif;?><link rel="canonical" href="https://predictioncomp.com/last-man-standing"><meta name="theme-color" content="#0a0f17"><link rel="icon" href="/favicon.svg"><?=$fonts?><link rel="stylesheet" href="/player-nav.css?v=14"><link rel="stylesheet" href="/assets/theme.css?v=20261227"><link rel="stylesheet" href="/assets/mobile.css?v=2"><link rel="stylesheet" href="/assets/lms.css?v=4"></head><body><header class="siteheader"><?php siteHeaderNavigation($uid?(string)$user['display_name']:'Sign in');?></header><main class="lmspage pageframe">
<h1>Last Man Standing</h1><p class="lmsrule">Pick one team to win each gameweek. If they win you’re through; a draw or defeat and you’re out. You can’t pick the same team twice. The last one left wins the <a href="/awards?award=lms_winner">Last one standing</a> award.</p>
<?php if(!$week):?><p class="lmsempty">The next game opens when the next gameweek’s fixtures are in.</p>
<?php else:?>
<p class="lmsstatus"><b>Game <?=(int)$s['game']?></b> · <?=ucfirst(pcLmsWhen($week,$gw,(int)$s['start']))?> · <?=$entrants?($s['joining']?$entrants.($entrants===1?' player':' players').' in so far':$left.' of '.$entrants.' still in'):'Open now'?></p>
<div class="lmscols"><section aria-label="Your pick">
<?php if($error):?><p class="lmssay bad" role="alert"><?=$e($error)?></p><?php endif;?>
<p class="lmssay<?=$out?' out':''?>" role="status"><?=$say?></p><?php if($guest):?><p class="lmsnote">You’re playing as a guest. <a href="/account">Add an email</a> to keep your place on any device.</p><?php endif;?>
<form method="post" action="/last-man-standing<?=$league?'?league='.$league:''?>"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="gameweek" value="<?=$gw?>">
<?php if($uid<1&&$canPlay):?><button type="submit" disabled hidden></button><div class="lmsname"><label for="lmsname">Your name</label><input id="lmsname" name="name" minlength="2" maxlength="<?=PC_NAME_MAX?>" autocomplete="nickname" required value="<?=$e(is_string($_POST['name']??null)?$_POST['name']:pc_suggest_name($db))?>"><input class="lmshp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true"><p>Other players see this name. Already play? <a href="/account">Sign in</a>.</p></div><?php endif;?>
<?php $day='';foreach($week['fixtures'] as $f):$d=(new DateTimeImmutable('@'.$f['ko']))->setTimezone(new DateTimeZone('Europe/London'));if($d->format('l j F')!==$day):$day=$d->format('l j F');?><h2><?=$day?></h2><?php endif;?>
<div class="lmsmatch"><?=$button($f,$f['home'])?><span class="lmsmid"><?php if(pcLmsFinal($f)):?><b><?=(int)$f['home_score']?>–<?=(int)$f['away_score']?></b><?php elseif(pcLmsOff($f,$week)):?>Off<?php elseif($f['ko']<=$now):?>Live<?php else:?><?=$d->format('H:i')?><?php endif;?></span><?=$button($f,$f['away'])?></div>
<?php endforeach;?></form></section>
<section class="lmstable" aria-label="Players"><h2>Who’s left</h2>
<?php if($leagues):?><form method="get" class="lmsleague"><label for="lmsleague">Show</label><select id="lmsleague" name="league" onchange="this.form.submit()"><option value="0">Everyone</option><?php foreach($leagues as $id=>$l):?><option value="<?=$id?>"<?=$id===$league?' selected':''?>><?=$e($l['name'])?></option><?php endforeach;?></select><noscript><button>Go</button></noscript></form><?php endif;?>
<?php if(!$rows):?><p class="lmsempty">Nobody <?=$league?'in this league ':''?>has joined yet. Be the first.</p>
<?php else:?><ul><?php foreach($rows as $id=>$r):$o=$s['out'][$id]??null;$t=$picks[$gw][$id]??null;$m=$t?pcLmsMatch($week,$t):null;$seen=$t&&($id===$uid||($m&&$m['ko']<=$now));?>
<li class="<?=$o?'out':''?><?=$id===$uid?' me':''?>"><span><?=pcFanName($r['supported_club'],false,$e($r['display_name']))?></span><em><?php if($o):?>Out GW<?=(int)$o['week']?><?=$o['team']?' · '.$e($o['team']):' · no pick'?><?php elseif($seen):?><?=$e($t)?><?php elseif($t):?>Picked ✓<?php else:?>Yet to pick<?php endif;?></em></li><?php endforeach;?></ul><p class="lmsnote">Other players’ picks show when that team kicks off.</p><?php endif;?>
<?php if($leagues):$l=$league?$leagues[$league]:reset($leagues);?><p><button type="button" class="lmsinvite" data-code="<?=$e($l['code'])?>">Invite <?=$e($l['name'])?> mates</button></p><?php endif;?>
</section></div><?php endif;?>
<?php if($uid<1):?><section class="lmshow"><h2>How to play Last Man Standing</h2>
<ol><li>Pick one Premier League team you think will win this gameweek.</li><li>If they win, you’re through to the next week. A draw or defeat and you’re out.</li><li>You can’t use the same team twice, so save some for later.</li><li>The last player left wins. Then a new game starts and everyone can join again.</li></ol>
<h2>Is it free?</h2><p>Yes. There’s no entry fee, no prize money and no betting. It’s for bragging rights.</p>
<h2>Can I play with friends or work mates?</h2><p>Yes. <a href="/leagues">Create a league</a>, send them the link, and see who in your group is still standing.</p>
<h2>What if I miss a week?</h2><p>No pick means you’re out, so choose before your team kicks off.</p></section><?php endif;?>
<?php if($s&&$s['past']):?><section class="lmspast"><h2>Past winners</h2><ul><?php foreach(array_reverse($s['past']) as $p):$names=[];foreach($p['winners'] as $id)if(isset($people[$id]))$names[]=$people[$id]['shown']?$people[$id]['display_name']:'A new player';?><li><b>Game <?=(int)$p['game']?></b> <span><?=$names?$e(implode(', ',$names)):'No winner'?></span> <em>GW<?=(int)$p['start']?>–<?=(int)$p['end']?> · <?=(int)$p['entrants']?> played</em></li><?php endforeach;?></ul></section><?php endif;?>
</main><?php siteFooter();?><script src="/assets/lms.js?v=1"></script><?php playerNavigation();?></body></html>
