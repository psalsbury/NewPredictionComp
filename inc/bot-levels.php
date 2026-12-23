<?php
declare(strict_types=1);
// The five bot levels, and the one rule for beating them: score more than every bot at that level.
// Same rule and same points (jokers included) as the Beat SIM1–SIM5 awards in bin/awards.py and the league tables.
require_once __DIR__.'/bot-name.php';
require_once __DIR__.'/scoring.php';
require_once __DIR__.'/listing.php';
require_once __DIR__.'/awards.php';
function pcBotLevels():array{return [
 1=>['Expert','Studies form, home and away records and pre-match odds. The hardest to beat.'],
 2=>['Strong','Uses the same information as Expert, but takes more chances.'],
 3=>['Standard','Half homework, half hunch.'],
 4=>['Basic','Mostly guesses, leaning towards the likely winner.'],
 5=>['Random','Ignores form completely and guesses.'],
];}
// The levels as list items; info.php opens each one up to show its bots.
function pcBotLevelItems():string{
 $h='';foreach(pcBotLevels() as $g=>[$name,$text])$h.='<li><strong>'.$name.' bots</strong><br>'.$text.'</li>';return $h;
}
// Totals over the finished, scored matches in $rows: the best bot at each level, and every listed player (plus $uid).
function pcBotLadderIds(array $rows):array{
 $ids=[];foreach($rows as $f)if(in_array($f['status'],['FT','AET','PEN'],true)&&$f['home_score']!==null&&$f['away_score']!==null&&strtotime($f['kickoff_utc'])<=time())$ids[]=(int)$f['id'];
 return $ids;
}
// The shared ladder with one player's own result picked out; adds them if they are too new to be on it.
function pcBotLadderFor(PDO $db,array $d,array $rows,int $uid):array{
 if($uid<1)return $d;
 foreach($d['players'] as $p)if($p['id']===$uid){$d['me']=$p;return $d;}
 $q=$db->prepare('SELECT u.display_name name,COUNT(*) picks,SUM(p.points) pts FROM predictions p JOIN users u ON u.id=p.user_id WHERE u.id=? AND COALESCE(u.is_bot,0)=0 AND p.points IS NOT NULL AND p.fixture_id IN ('.implode(',',pcBotLadderIds($rows)).') GROUP BY u.id');
 $q->execute([$uid]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)return $d;
 $pts=(int)$r['pts'];$d['me']=['id'=>$uid,'name'=>$r['name'],'pts'=>$pts,'picks'=>(int)$r['picks'],'beat'=>array_keys(array_filter($d['levels'],fn($l)=>$pts>$l['pts']))];
 $d['players'][]=$d['me'];usort($d['players'],fn($a,$b)=>$b['pts']<=>$a['pts']);return $d;
}
function pcBotLadder(PDO $db,array $rows,int $uid):?array{
 $ids=pcBotLadderIds($rows);if(!$ids)return null;
 $q=$db->prepare('SELECT u.id,u.display_name name,COALESCE(u.is_bot,0) bot,COALESCE(u.bot_grade,5) grade,COUNT(*) picks,SUM(p.points) pts FROM predictions p JOIN users u ON u.id=p.user_id
  WHERE p.points IS NOT NULL AND p.fixture_id IN ('.implode(',',$ids).') AND (u.is_bot=1 OR u.id=? OR '.pc_listed_sql().') GROUP BY u.id ORDER BY pts DESC,u.display_name COLLATE NOCASE');
 $q->execute([$uid]);$levels=[];$players=[];
 foreach($q as $r){$pts=(int)$r['pts'];
  if((int)$r['bot']){$g=max(1,min(5,(int)$r['grade']));if(!isset($levels[$g]))$levels[$g]=['pts'=>$pts,'names'=>[]];if($levels[$g]['pts']===$pts)$levels[$g]['names'][]=$r['name'];}
  else $players[]=['id'=>(int)$r['id'],'name'=>$r['name'],'pts'=>$pts,'picks'=>(int)$r['picks']];}
 if(!$levels)return null;ksort($levels);
 $me=null;foreach($players as &$p){$p['beat']=array_keys(array_filter($levels,fn($l)=>$p['pts']>$l['pts']));if($p['id']===$uid)$me=$p;}unset($p);
 return ['matches'=>count($ids),'levels'=>$levels,'players'=>$players,'me'=>$me];
}
function pcPts(int $n):string{return $n.($n===1?' point':' points');}
// The ladder: who is being compared, then one row per level, hardest first.
function renderBotLadder(array $d,string $when,bool $ongoing,bool $signedIn):string{
 $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$me=$d['me'];$levels=$d['levels'];$n=count($levels);
 $who=$me??($signedIn?null:($d['players'][0]??null));$you=$me!==null;$h='<section class="botladder" aria-label="'.$e($when).'">'.($ongoing?'<p class="blwhen">So far</p>':'');
 if($who){
  $c=count($who['beat']);$name=$you?'You':$e($who['name']);$have=$you?($ongoing?'You are beating':'You beat'):($ongoing?$name.' is beating':$name.' beat');
  $h.='<h2>'.($c===$n?$have.' every bot!':($c?$have.' '.$c.' of the '.$n.' levels':($ongoing?'The bots are ahead':'The bots won this one'))).'</h2>';
  $h.='<p class="blyou"><i></i><strong>'.$name.'</strong> '.pcPts($who['pts']).($you?'':' · top player').'</p>';
 }elseif($signedIn)$h.='<h2>You didn’t play this one</h2><p class="blyou">Here is what each level scored.</p>';
 else $h.='<h2>What each level scored</h2>';
 $max=max(1,$who['pts']??0,...array_column($levels,'pts'));$h.='<ol class="blrows">';
 foreach($levels as $g=>$l){
  $gap=$who?$who['pts']-$l['pts']:null;$cls=$gap===null?'':($gap>0?'won':($gap===0?'level':'lost'));
  $verdict=$gap===null?$l['pts'].' pts':($gap>0?'✓ '.($ongoing?'Ahead':'Beaten'):($gap===0?'Level':(-$gap).($gap===-1?' pt':' pts').' behind'));
  $best=count($l['names'])===1?$e($l['names'][0]):count($l['names']).' bots tied';
  $h.='<li class="'.$cls.'">'.pcSimLevelIcon((int)$g,34,$gap!==null&&$gap>0).'<div class="blname"><a class="bllink" href="/beat-the-bots?level='.strtolower(pcBotLevels()[(int)$g][0]).'#'.strtolower(pcBotLevels()[(int)$g][0]).'" aria-label="Meet the '.pcBotLabel((int)$g).'s">'.pcBotLabel((int)$g).'s <span aria-hidden="true">›</span></a><small>Best: '.$best.', '.$l['pts'].' pts</small></div><b class="blverdict">'.$verdict.'</b>'
   .'<div class="blbar" aria-hidden="true"><span style="width:'.round(100*max(0,$l['pts'])/$max,2).'%"></span>'.($who?'<i style="left:'.round(100*max(0,$who['pts'])/$max,2).'%"></i>':'').'</div></li>';
 }
 $h.='</ol><p class="bltap">Tap a level to meet its bots.</p>';
 if($who)$h.='<p class="blkey"><span><i class="blbot"></i>Best bot at that level</span><span><i class="blme"></i>'.($you?'Your score':$name).'</span></p>';
 if($you&&$me['picks']<$d['matches'])$h.='<p class="blmissed">You predicted '.$me['picks'].' of the '.$d['matches'].' matches. The bots predicted them all.</p>';
 if(!$you)$h.='<a class="cta" href="/#predict">'.($signedIn?'Make your predictions':'Take on the bots').'</a>';
 return $h.'</section>';
}
// Everyone's points and the hardest level each player beat.
function renderBotLadderPlayers(array $d,int $uid,bool $ongoing,int $page=0,?callable $href=null):string{
 $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$all=$d['players'];if(!$all)return '';
 $rank=0;$last=null;$rows=[];$sim1=0;
 foreach($all as $i=>$p){if($p['pts']!==$last){$rank=$i+1;$last=$p['pts'];}$hard=$p['beat']?min($p['beat']):0;$sim1+=(int)in_array(1,$p['beat'],true);
  $rows[]=['mine'=>$p['id']===$uid,'html'=>'<tr'.($p['id']===$uid?' class="me"':'').'><td>'.$rank.'</td><td class="l">'.($p['id']===$uid?'You':$e($p['name'])).'</td><td><b>'.$p['pts'].'</b></td><td>'.($hard?'<span class="blbadge">'.pcSimLevelIcon($hard,20).pcBotLevelWord($hard).'</span>':'<span class="blnone">None</span>').'</td></tr>'];}
 $head='<table class="bltable"><thead><tr><th>#</th><th class="l">Player</th><th>Points</th><th>Hardest beaten</th></tr></thead><tbody>';
 $n=count($all);
 return '<section class="panel s1card" id="players"><h2>How everyone did</h2><p class="note">'.($sim1?$sim1.' of '.$n.' players '.($ongoing?'are beating':'beat').' the Expert bots.':'Nobody '.($ongoing?'is beating the Expert bots yet.':'beat the Expert bots this time.')).'</p>'.pcPlayerTable($rows,$head,$page,$href??fn(int $p)=>'?players='.$p.'#players').'</section>';
}
