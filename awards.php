<?php
declare(strict_types=1);
// /awards: every award, and which ones the signed-in player has won.
require_once __DIR__.'/inc/config.php';
require_once __DIR__.'/inc/listing.php';
require_once __DIR__.'/inc/session.php';
require_once __DIR__.'/inc/awards.php';
require_once __DIR__.'/player-nav.php';
date_default_timezone_set('Europe/London');
$db=new PDO('sqlite:'.pc_db_path(),null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>10]);
$user=pc_user_from_cookie($db);$uid=(int)($user['id']??0);
header('Cache-Control: private, no-store');
$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$all=pcAwardCatalogue();$won=[];foreach(pcAwardsFor($db,$uid,2000,true) as $a)if(isset($all[$a['award']]))$won[$a['award']][]=$a;
$winners=pcAwardWinners($db);$race=pcTopBotsRace($db,$uid);$progress=pcAwardProgress($db,$uid,$won);
$groups=['bots'=>'Top of the Bots','easy'=>'Easy','medium'=>'Medium','hard'=>'Hard'];
// A tile shows the picture, the name and a few words; everything else is in the pop-up it opens.
$tile=function(string $k)use($all,$won,$progress,$e):string{
 [,$name,$short]=$all[$k];$n=count($won[$k]??[]);$p=$progress[$k]??null;
 return '<li><button type="button" class="award '.($n?'got':'notyet').'" data-award-pop="'.$k.'" aria-haspopup="dialog">'.($n?'<span class="awardwon"><span aria-hidden="true">'.($n>1?'×'.$n:'✓').'</span><span class="sr">Won'.($n>1?' '.$n.' times':'').'</span></span>':($p&&$p[0]>0?'<span class="awardsofar">'.min($p[0],$p[1]).' of '.$p[1].'</span>':'')).'<span class="awardart'.(pcAwardArt($k)!==''?' drawn':'').'">'.pcAwardIcon($k).'</span><strong>'.$e($name).'</strong><small>'.$e($short).'</small></button></li>';
};
$popup=fn(string $k):string=>pcAwardPopup($k,$won,$winners,$race,$progress,(string)($user['display_name']??''));
$ask=is_string($_GET['award']??null)&&isset($all[$_GET['award']])?$_GET['award']:'';
if($ask!==''&&isset($_GET['pop'])){header('X-Robots-Tag: noindex');echo $popup($ask);exit;} // just the pop-up, for assets/award-pop.js
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Awards | PredictionComp</title><meta name="robots" content="noindex,follow"><meta name="theme-color" content="#0a0f17"><link rel="icon" href="/favicon.svg"><link rel="preload" href="/assets/fonts/barlow-500.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/fonts/barlow-600.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/fonts/barlow-700.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/fonts/barlow-condensed-700.woff2" as="font" type="font/woff2" crossorigin><link rel="stylesheet" href="/player-nav.css?v=14"><link rel="stylesheet" href="/assets/theme.css?v=20261019"><link rel="stylesheet" href="/assets/mobile.css?v=1"><link rel="stylesheet" href="/assets/award-pop.css?v=1"><link rel="stylesheet" href="/assets/awards.css?v=5"><script src="/assets/week-card.js?v=4" defer></script><script src="/assets/share-cards.js?v=1" defer></script><script src="/assets/award-pop.js?v=1" defer></script></head><body><header class="siteheader"><?php siteHeaderNavigation($uid?(string)$user['display_name']:'Sign in');?></header><main class="awardspage resultspage"<?=$ask!==''?' data-award-open="'.$ask.'"':''?>><?=resultsNavigation('/awards')?>
<h1>Awards</h1>
<?php if($uid):?><p class="awardcount"><strong><?=count($won)?></strong> of <?=count($all)?> won</p><div class="awardbar" aria-hidden="true"><span style="width:<?=round(100*count($won)/count($all))?>%"></span></div>
<?php else:?><p class="awardcount"><a href="/account">Sign in</a> to see yours.</p><?php endif;?>
<?php foreach($groups as $g=>$title):$in=array_keys(array_filter($all,fn($a)=>$a[3]===$g));?><section class="awardgroup group-<?=$g?>"><div class="awardhead"><h2><?=$e($title)?></h2><?php if($uid&&$g!=='bots'):?><span><?=count(array_intersect($in,array_keys($won)))?> of <?=count($in)?></span><?php endif;?></div><ul class="awardgrid"><?php foreach($in as $k)echo $tile($k);?></ul></section><?php endforeach;?>
<?php foreach($all as $k=>$a)echo $popup($k);?>
</main><footer><a href="/about">About</a> · <a href="/how-it-works">How it works</a> · <a href="/privacy">Privacy Policy</a> · <a href="/contact">Contact</a></footer><?php playerNavigation();?></body></html>
