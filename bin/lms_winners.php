<?php
declare(strict_types=1);
// Finished Last Man Standing games, for bin/awards.py, so the game's rules live only in inc/lms.php.
// Reads {"now":unix,"seasons":{"2026":{"weeks":…,"picks":…}}} on stdin, prints [{"season","game","end","winners","entrants"}].
$root=getenv('PREDICTIONCOMP_ROOT')?:(is_file(__DIR__.'/../inc/lms.php')?__DIR__.'/..':'/var/www/predictioncomp.com/public_html');
require $root.'/inc/lms.php';
$in=json_decode((string)stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$out=[];
foreach($in['seasons'] as $season=>$d){
 $weeks=[];
 foreach($d['weeks'] as $gw=>$fixtures){
  foreach($fixtures as &$f)$f['ko']=(int)strtotime($f['kickoff_utc']);unset($f);
  usort($fixtures,fn($a,$b)=>[$a['ko'],$a['home']]<=>[$b['ko'],$b['home']]);
  $weeks[(int)$gw]=['fixtures'=>$fixtures,'late'=>$fixtures[intdiv(count($fixtures),2)]['ko']+7*86400];
 }
 foreach(pcLmsState($weeks,$d['picks'],PC_LMS_FIRST[(int)$season]??1,(int)$in['now'])['past'] as $p)$out[]=['season'=>(int)$season]+$p;
}
echo json_encode($out);
