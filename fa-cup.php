<?php
declare(strict_types=1);
// /fa-cup: pick the scores, see results and the cup table. POST ?api=save stores one pick.
require_once __DIR__.'/inc/config.php';
require_once __DIR__.'/inc/listing.php';
require_once __DIR__.'/clubs.php';
require_once __DIR__.'/inc/cup.php';
require_once __DIR__.'/inc/bot-name.php';
require_once __DIR__.'/player-nav.php';
date_default_timezone_set('Europe/London');
$db=new PDO('sqlite:'.pc_db_path(),null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>10]);
$user=pc_user_from_cookie($db);$uid=(int)($user['id']??0);
header('Cache-Control: private, no-store');
if(isset($_GET['api'])){
 header('Content-Type: application/json');$in=json_decode((string)file_get_contents('php://input'),true);$in=is_array($in)?$in:[];
 $error=!pc_csrf_ok($in)?[403,'Please refresh the page and try again.']:($uid<1?[401,'Sign in to save your picks.']:($_GET['api']!=='save'?[404,'Not found']:pcCupSave($db,$uid,(int)($in['id']??0),$in['home']??null,$in['away']??null)));
 if($error)http_response_code($error[0]);echo json_encode($error?['ok'=>false,'error'=>$error[1]]:['ok'=>true]);exit;
}
$csrf=pc_csrf_token();$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$season=pcSeasonYear();$rounds=pcCupReady($db)?pcCupRounds($db,$season):[];
$round=is_string($_GET['round']??null)&&isset($rounds[(int)$_GET['round']])?(int)$_GET['round']:pcCupCurrent($rounds);
$ties=$round?pcCupTies($db,$season,$round,$uid):[];$picks=$round?pcCupPicks($db,$season,$round,$uid):[];
$mine=$db->prepare('SELECT l.id,l.name FROM league_members m JOIN leagues l ON l.id=m.league_id WHERE m.user_id=? ORDER BY l.name');$mine->execute([$uid]);$leagues=$mine->fetchAll(PDO::FETCH_KEY_PAIR);
$league=is_string($_GET['league']??null)&&isset($leagues[(int)$_GET['league']])?(int)$_GET['league']:0;
$table=$rounds?pcCupTable($db,$season,$uid,$league):[];$begun=(bool)array_filter($table,fn($r)=>$r['played']>0);
$open=array_filter($ties,'pcCupOpen');$saved=count(array_filter($open,fn($f)=>$f['pick_home']!==null));$live=(bool)array_filter($ties,fn($f)=>$f['status']==='LIVE');
$url=fn(int $r,int $l)=>'/fa-cup'.(($q=http_build_query(array_filter(['round'=>$r===pcCupCurrent($rounds)?0:$r,'league'=>$l])))?'?'.$q:'');
$crest=function(string $club,?string $logo)use($e):string{
 $own=pcClubCatalog()['clubs'][pcClubName($club)]['badge']??null;
 $path=(string)parse_url((string)$logo,PHP_URL_PATH);$espn=fn(string $p)=>'https://a.espncdn.com/combiner/i?img='.rawurlencode($p).'&h=80&w=80';
 // ESPN has most badges drawn for dark backgrounds; where it has none, fall back to the usual one.
 $src=$own?'/club-logo.php?team='.urlencode(pcClubName($club)):($logo?$espn(str_replace('/500/','/500-dark/',$path)):'');
 return $src===''?'<span class="cupcrest"></span>':'<img class="cupcrest" src="'.$e($src).'"'.($own?'':' data-plain="'.$e($espn($path)).'" onerror="this.onerror=null;this.classList.add(\'plain\');this.src=this.dataset.plain"').' alt="" width="30" height="30" loading="lazy">';
};
$label=fn(array $r)=>$r['bot']?' <small class="simbadge">'.$e(pcBotLabel((int)$r['grade'])).'</small>':'';
$people=count(array_filter($table,fn($r)=>!$r['bot']));
$tie=function(array $f)use($e,$crest,$uid,$picks,$label):string{
 $open=pcCupOpen($f);$has=$f['pick_home']!==null;$done=in_array($f['status'],PC_CUP_DONE,true)&&$f['home_score']!==null;$on=$f['status']==='LIVE';
 $ko=(new DateTimeImmutable($f['kickoff_utc']))->setTimezone(new DateTimeZone('Europe/London'));$score=$done||$on;
 $state=$done?($f['status']==='AET'?'After extra time':($f['status']==='PEN'?'Penalties':'Full time')):($on?'Live '.$e($f['clock']??''):($f['status']==='PST'?'Postponed':$ko->format('H:i')));
 $h='<li class="cuptie'.($open&&$uid?' canpick':'').'" data-tie="'.(int)$f['id'].'"><div class="cupmeta"><span'.($on?' class="on"':'').'>'.$state.'</span>';
 if($open&&$uid)$h.='<span class="cupsaved" role="status">'.($has?'✓ Saved':'').'</span>';
 elseif($done&&$has)$h.='<b class="cuppts p'.(int)$f['points'].'">'.($f['points']>0?'+':'').(int)$f['points'].'</b>';
 $h.='</div>';
 foreach(['home','away'] as $s){
  $name=$e(pcClubName($f[$s]));$h.='<div class="cupside '.$s.'">'.$crest($f[$s],$f[$s.'_logo']).'<strong>'.$name.'</strong>';
  if($open&&$uid)$h.='<span class="cupstep"><button type="button" data-side="'.$s.'" data-by="-1" aria-label="'.$name.': one fewer">−</button><output data-score="'.$s.'">'.($has?(int)$f['pick_'.$s]:'–').'</output><button type="button" data-side="'.$s.'" data-by="1" aria-label="'.$name.': one more">+</button></span>';
  elseif($score)$h.='<b class="cupscore">'.(int)$f[$s.'_score'].($f['status']==='PEN'&&$f[$s.'_pens']!==null?' <small>('.(int)$f[$s.'_pens'].')</small>':'').'</b>';
  $h.='</div>';
 }
 if(!$open&&$uid)$h.='<p class="cupmine">'.($has?'Your pick <b>'.(int)$f['pick_home'].'–'.(int)$f['pick_away'].'</b>':'No pick').'</p>';
 if(!$open&&($all=$picks[(int)$f['id']]??[])){
  $h.='<details class="cupall"><summary>Everyone’s picks ('.count($all).')</summary><ul>';
  foreach(array_slice($all,0,50) as $p)$h.='<li><span>'.($p['me']?'You':$e($p['name']).$label($p)).'</span><b>'.(int)$p['h'].'–'.(int)$p['a'].'</b></li>';
  $h.='</ul></details>';
 }
 return $h.'</li>';
};
$days=[];foreach($ties as $f)$days[(new DateTimeImmutable($f['kickoff_utc']))->setTimezone(new DateTimeZone('Europe/London'))->format('l j F')][]=$f;
$fonts='';foreach(['barlow-500','barlow-600','barlow-700','barlow-condensed-700'] as $x)$fonts.='<link rel="preload" href="/assets/fonts/'.$x.'.woff2" as="font" type="font/woff2" crossorigin>';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>FA Cup predictions | PredictionComp</title><meta name="description" content="Predict the FA Cup scores for free and see where you finish in the cup table."><?php if($_GET):?><meta name="robots" content="noindex,follow"><?php endif;?><link rel="canonical" href="https://predictioncomp.com/fa-cup"><meta name="theme-color" content="#0a0f17"><link rel="icon" href="/favicon.svg"><?=$fonts?><link rel="stylesheet" href="/player-nav.css?v=14"><link rel="stylesheet" href="/assets/theme.css?v=20261227"><link rel="stylesheet" href="/assets/mobile.css?v=1"><link rel="stylesheet" href="/assets/cup.css?v=4"></head><body><header class="siteheader"><?php siteHeaderNavigation($uid?(string)$user['display_name']:'Sign in');?></header><main class="cuppage pageframe" data-csrf="<?=$csrf?>">
<p class="note"><a href="/">PredictionComp</a> / FA Cup</p><h1>FA Cup</h1><p class="cuprule">5 points for the exact score, 3 for the right result. Extra time counts, penalties don’t. Top the cup table to win the <a href="/awards?award=cup_winner">FA Cup winner</a> award.</p>
<?php if(!$rounds):?><p class="cupempty">The ties will show here once the third round is drawn.</p>
<?php else:?><div class="cupbar"><nav class="cuptabs" aria-label="FA Cup"><a href="#cupties">Matches</a><a href="#cuptable">Table</a></nav><?php if(count($rounds)>1):?><nav class="cuprounds" aria-label="Rounds"><?php foreach($rounds as $n=>$r):?><a href="<?=$e($url($n,$league))?>"<?=$n===$round?' aria-current="page"':''?>><?=PC_CUP_ROUNDS[$n]?></a><?php endforeach;?></nav><?php endif;?></div>
<div class="cupcols"><section id="cupties" data-live="<?=$live?1:0?>" aria-label="<?=PC_CUP_ROUNDS[$round]?>">
<?php if($open&&$uid):?><p class="cupprogress" role="status"><?=PC_CUP_ROUNDS[$round]?> · <b id="cupcount"><?=$saved?></b> of <?=count($open)?> picked</p><?php elseif($open):?><p class="cupprogress"><a class="btn" href="/account">Sign in to play</a></p><?php endif;?>
<?php foreach($days as $day=>$list):?><h2><?=$e($day)?></h2><ul class="cuplist"><?php foreach($list as $f)echo $tie($f);?></ul><?php endforeach;?>
</section><section id="cuptable" aria-label="Cup table"><h2>Cup table</h2>
<?php if($leagues):?><label class="cupleague"><span>Show</span><select onchange="location.href=this.value"><option value="<?=$e($url($round,0))?>#cuptable">Everyone</option><?php foreach($leagues as $id=>$name):?><option value="<?=$e($url($round,(int)$id))?>#cuptable"<?=(int)$id===$league?' selected':''?>><?=$e($name)?></option><?php endforeach;?></select></label><?php endif;?>
<?php if(!$begun):?><p class="cupempty"><?=$people?$people.' player'.($people===1?' has':'s have').' picked so far. ':''?>Points start on <?=(new DateTimeImmutable($rounds[array_key_first($rounds)]['first']))->setTimezone(new DateTimeZone('Europe/London'))->format('l j F')?>.</p>
<?php else:?><table><thead><tr><th scope="col">#</th><th scope="col">Player</th><th scope="col">Exact</th><th scope="col">Pts</th></tr></thead><tbody><?php foreach($table as $i=>$r):if($i>=50&&(int)$r['id']!==$uid)continue;?><tr<?=(int)$r['id']===$uid?' class="me"':''?>><td><?=$r['rank']?></td><td><?=pcFanName($r['supported_club'],(bool)$r['bot'],$e($r['display_name'])).$label($r)?></td><td><?=(int)$r['exact']?></td><td><b><?=(int)$r['pts']?></b></td></tr><?php endforeach;?></tbody></table><?php endif;?>
</section></div><?php endif;?>
</main><?php siteFooter();?><script src="/assets/cup.js?v=2"></script><?php playerNavigation();?></body></html>
