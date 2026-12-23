<?php
declare(strict_types=1);
// /bots/expert … /bots/random: the bots at one level and their personalities. Opened by tapping a level on /can-you-beat-the-bots.
require_once __DIR__.'/inc/config.php';
require_once __DIR__.'/inc/bot-levels.php';
require_once __DIR__.'/inc/bot-face.php';
require_once __DIR__.'/player-nav.php';
$level=0;foreach(pcBotLevels() as $g=>$l)if(strtolower($l[0])===(string)($_GET['level']??''))$level=$g;
if(!$level){header('Location: /can-you-beat-the-bots',true,302);exit;}
$db=new PDO('sqlite:'.pc_db_path(),null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>10]);
$q=$db->prepare('SELECT u.id,u.display_name,b.bio FROM users u LEFT JOIN bot_profiles b ON b.user_id=u.id WHERE u.is_bot=1 AND COALESCE(u.bot_grade,5)=CAST(? AS INTEGER) ORDER BY u.display_name COLLATE NOCASE');
$q->execute([$level]);$bots=$q->fetchAll(PDO::FETCH_ASSOC);
$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');[$name,$text]=pcBotLevels()[$level];
header('Cache-Control: private, no-store');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=$name?> bots | PredictionComp</title><meta name="robots" content="noindex,follow"><meta name="theme-color" content="#0a0f17"><link rel="icon" href="/favicon.svg"><link rel="preload" href="/assets/fonts/barlow-500.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/fonts/barlow-600.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/fonts/barlow-700.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/fonts/barlow-condensed-700.woff2" as="font" type="font/woff2" crossorigin><link rel="stylesheet" href="/player-nav.css?v=13"><link rel="stylesheet" href="/assets/theme.css?v=20261019"><link rel="stylesheet" href="/assets/mobile.css?v=1"><link rel="stylesheet" href="/assets/bot-levels.css?v=4"></head><body><header class="siteheader"><?php siteHeaderNavigation();?></header><main class="botspage resultspage"><?=resultsNavigation('/can-you-beat-the-bots')?>
<h1><?=pcSimLevelIcon($level,34,false)?><?=$name?> bots</h1>
<p class="botsintro"><?=$e($text)?></p>
<ul class="botcards"><?php foreach($bots as $b):?><li><img src="<?=$e(pcBotAvatarUrl((int)$b['id']))?>" width="64" height="64" alt=""><div><h2><?=$e($b['display_name'])?></h2><p><?=$e($b['bio']?:'This bot is ready to play.')?></p></div></li><?php endforeach;?></ul>
<p class="botsback"><a href="/can-you-beat-the-bots">← Back to Beat the bots</a></p>
</main><footer><a href="/about">About</a> · <a href="/how-it-works">How it works</a> · <a href="/privacy">Privacy Policy</a> · <a href="/contact">Contact</a></footer><?php playerNavigation();?></body></html>
