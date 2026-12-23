<?php
declare(strict_types=1);
// The /can-you-beat-the-bots page. Top: which bot levels you beat (inc/bot-levels.php). Below: best calls, tips and,
// tucked away, the detailed stats, which compare players with the SIM1 average on the matches they predicted.
require_once __DIR__.'/listing.php';
require_once __DIR__.'/recap.php';
require_once __DIR__.'/score-odds.php';
require_once __DIR__.'/scoring.php';
require_once __DIR__.'/charts.php';
require_once __DIR__.'/bot-levels.php';

function sim1ChallengeData(PDO $db,array $rows):?array{
 $done=[];foreach($rows as $f)if(pcIsFinished($f)&&strtotime($f['kickoff_utc'])<=time()&&pcIsScored($db,(int)$f['id']))$done[(int)$f['id']]=$f;
 if(!$done)return null;
 $ids=implode(',',array_keys($done));
 $bots=$db->query("SELECT u.id,u.display_name,p.fixture_id,p.home_score,p.away_score,".PC_RAW_POINTS_SQL." points FROM predictions p JOIN users u ON u.id=p.user_id WHERE p.fixture_id IN ($ids) AND u.is_bot=1 AND u.bot_grade=1 AND p.points IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
 if(!$bots)return null;
 $sim=[];$squad=[];$botPts=[];$botName=[];$scorelines=[];$simPicks=0;$simDraws=0;
 foreach($bots as $b){$fid=(int)$b['fixture_id'];$pts=(int)$b['points'];
  $sim[$fid]['pts'][]=$pts;$line=$b['home_score'].'–'.$b['away_score'];$sim[$fid]['lines'][$line]=($sim[$fid]['lines'][$line]??0)+1;
  $id=(int)$b['id'];$botPts[$id][$fid]=$pts;$botName[$id]=$b['display_name'];if(!isset($squad[$id]))$squad[$id]=['id'=>$id,'name'=>$b['display_name'],'points'=>0,'exact'=>0,'correct'=>0,'picks'=>0];
  $squad[$id]['points']+=$pts;$squad[$id]['exact']+=(int)($pts===5);$squad[$id]['correct']+=(int)($pts>0);$squad[$id]['picks']++;
  $scorelines[$line]=($scorelines[$line]??0)+1;$simPicks++;$simDraws+=(int)((int)$b['home_score']===(int)$b['away_score']);
 }
 foreach($sim as $fid=>&$m){$m['avg']=array_sum($m['pts'])/count($m['pts']);$m['max']=max($m['pts']);arsort($m['lines']);$m['pick']=array_key_first($m['lines']);}unset($m);
 usort($squad,fn($a,$b)=>[$b['points'],$b['exact']]<=>[$a['points'],$a['exact']]);
 arsort($scorelines);
 $humans=$db->query("SELECT u.id,u.display_name,p.fixture_id,p.home_score,p.away_score,".PC_RAW_POINTS_SQL." points FROM predictions p JOIN users u ON u.id=p.user_id WHERE p.fixture_id IN ($ids) AND COALESCE(u.is_bot,0)=0 AND p.points IS NOT NULL AND ".pc_listed_sql()." ORDER BY p.fixture_id,u.id",PDO::FETCH_ASSOC);
 $cs=pcScorePrices($db,array_keys($done));
 $players=[];$match=[];$giant=[];$hTotal=0;$sTotal=0.0;$cmp=0;
 foreach($humans as $h){$fid=(int)$h['fixture_id'];if(!isset($sim[$fid]))continue;$pts=(int)$h['points'];$avg=$sim[$fid]['avg'];
  $id=(int)$h['id'];if(!isset($players[$id]))$players[$id]=['id'=>$id,'name'=>$h['display_name'],'picks'=>0,'points'=>0,'sim'=>0.0,'w'=>0,'d'=>0,'l'=>0,'fids'=>[]];
  $p=&$players[$id];$p['picks']++;$p['points']+=$pts;$p['sim']+=$avg;$p['fids'][]=$fid;
  if($pts>$avg+1e-9)$p['w']++;elseif($pts<$avg-1e-9)$p['l']++;else $p['d']++;unset($p);
  $match[$fid]['h'][]=$pts;$hTotal+=$pts;$sTotal+=$avg;$cmp++;
  if($pts>0&&$pts>$sim[$fid]['max'])$giant[]=['name'=>$h['display_name'],'fixture'=>$done[$fid],'pred'=>$h['home_score'].'–'.$h['away_score'],'pts'=>$pts,'simPick'=>$sim[$fid]['pick'],'cs'=>$pts===5?($cs[$fid][$h['home_score'].'-'.$h['away_score']]??null):null,'simMax'=>$sim[$fid]['max']];
 }
 // Match-by-match scoreboard: the average real player v the average Expert bot on each match.
 $board=['humans'=>0,'level'=>0,'sim'=>0];
 foreach($match as $fid=>$m){$avg=array_sum($m['h'])/count($m['h']);$board[$avg>$sim[$fid]['avg']+1e-9?'humans':($avg<$sim[$fid]['avg']-1e-9?'sim':'level')]++;}
 foreach($players as &$p){$p['diff']=$p['points']-$p['sim'];$p['rate']=$p['diff']/$p['picks'];
  // Highest-scoring single Expert bot on the same matches the player predicted.
  $tot=[];foreach($botPts as $bid=>$bp){$t=0;foreach($p['fids'] as $f)$t+=$bp[$f]??0;$tot[$bid]=$t;}
  $p['best']=$tot?max($tot):0;$top=array_keys($tot,$p['best'],true);$p['bestName']=count($top)===1?$botName[$top[0]]:(count($top)===count($tot)?'all '.count($top).' tied':count($top).' tied');
  unset($p['fids']);}unset($p);
 $players=array_values($players);
 usort($players,fn($a,$b)=>[$b['diff'],$b['points']]<=>[$a['diff'],$a['points']]);
 usort($giant,fn($a,$b)=>[$b['pts'],$b['fixture']['kickoff_utc']]<=>[$a['pts'],$a['fixture']['kickoff_utc']]);
 // Blind spots: matches where no Expert bot scored; how did real players do?
 $blind=[];foreach($sim as $fid=>$m)if($m['max']===0){$h=$match[$fid]['h']??[];$blind[]=['fixture'=>$done[$fid],'pick'=>$m['pick'],'picks'=>count($h),'right'=>count(array_filter($h,fn($x)=>$x>0))];}
 usort($blind,fn($a,$b)=>[$b['right'],$b['picks']]<=>[$a['right'],$a['picks']]);
 $draws=count(array_filter($done,fn($f)=>(int)$f['home_score']===(int)$f['away_score']));
 return ['matches'=>count($done),'squad'=>$squad,'players'=>$players,'board'=>$board,'hAvg'=>$cmp?$hTotal/$cmp:0,'sAvg'=>$cmp?$sTotal/$cmp:0,'giant'=>$giant,'blind'=>$blind,'scorelines'=>array_slice($scorelines,0,3,true),'simPicks'=>$simPicks,'simDrawPct'=>round(100*$simDraws/$simPicks),'drawPct'=>round(100*$draws/count($done)),'simExactPct'=>round(100*array_sum(array_column($squad,'exact'))/$simPicks),'simCorrectPct'=>round(100*array_sum(array_column($squad,'correct'))/$simPicks)];
}

// Mirrors PERSONAS in bin/bot_strategy.py (keyed by users.id).
function sim1Personas():array{return [
 1=>['The Long Game','Two seasons of form; slow to change its mind and backs the likeliest score.'],
 9=>['The Form Guide','Only the last six games count, and it predicts the goals that form suggests.'],
 11=>['The Streak Chaser','Hot scorers score more and leaky defences leak more, so it often goes high.'],
 14=>['The Market Reader','Trusts the bookmakers’ prices above everything else.'],
 21=>['The Home & Away Specialist','Home record at home, away record away; backs a draw in tight games.'],
];}

function renderSim1Challenge(PDO $db,array $rows,string $label,bool $ongoing,int $uid=0,bool $signedIn=false,string $key='',int $page=0):string{
 $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
 $make=function()use($db,$rows):array{$l=pcBotLadder($db,$rows,0);if(!$l)return ['ladder'=>null,'d'=>null,'ms'=>null];
  $d=sim1ChallengeData($db,$rows);if($d){$d['giants']=count($d['giant']);$d['giant']=array_slice($d['giant'],0,4);$d['blinds']=count($d['blind']);$d['blind']=array_slice($d['blind'],0,4);}
  $ms=pcMarketStats($db,array_map(fn($f)=>(int)$f['id'],$rows));return ['ladder'=>$l,'d'=>$d,'ms'=>['matches'=>$ms['matches'],'humans'=>$ms['humans'],'sim'=>$ms['sim'],'bookie'=>$ms['bookie']]];};
 ['ladder'=>$ladder,'d'=>$d,'ms'=>$ms]=$key!==''&&pcBotLadderIds($rows)?pcCached($db,'bots-'.$key,$make):$make();
 if($ladder)$ladder=pcBotLadderFor($db,$ladder,$rows,$uid);
 if(!$ladder)return '<section class="panel s1card"><h2>Nothing to show yet</h2><p>Scores appear here once matches have finished.</p></section>';
 $h=renderBotLadder($ladder,$label,$ongoing,$signedIn).renderBotLadderPlayers($ladder,$uid,$ongoing,$page,fn(int $p)=>'/can-you-beat-the-bots?period='.$key.'&players='.$p.'#players');
 if(!$d)return $h;
 $fx=fn($f)=>'<a href="/fixtures/'.(int)$f['id'].'">'.$e($f['home'].' '.$f['home_score'].'–'.$f['away_score'].' '.$f['away']).'</a>';
 $h.='<div class="s1grid"><section class="panel s1card"><h2>Best calls against the Expert bots</h2>';
 if(!$d['giant'])$h.='<p>Nobody has outscored all five Expert bots on a match'.($ongoing?' yet':'').'.</p>';
 else{$h.='<p class="note">Players who outscored all five Expert bots on a match.</p><ul class="s1list">';
  foreach($d['giant'] as $g)$h.='<li>'.$fx($g['fixture']).'<br><strong>'.$e($g['name']).'</strong> said '.$e($g['pred']).($g['pts']===5?' <span class="s1badge">Exact</span>':'').' · most Expert bots said '.$e($g['simPick']).'</li>';
  $h.='</ul>'.($d['giants']>4?'<p class="note">And '.($d['giants']-4).' more.</p>':'');}
 $lines=array_map(fn($l)=>'<strong>'.$e($l).'</strong>',array_keys($d['scorelines']));$last=array_pop($lines);
 $h.='</section><section class="panel s1card"><h2>How to beat the Expert bots</h2><ul class="s1list"><li>Their favourite scores: '.($lines?implode(', ',$lines).' and ':'').$last.'.</li>'
  .'<li>It said draw <strong>'.$d['simDrawPct'].'%</strong> of the time. <strong>'.$d['drawPct'].'%</strong> of matches were draws.</li>'
  .'<li>It got <strong>'.$d['simCorrectPct'].'%</strong> of results right, and <strong>'.$d['simExactPct'].'%</strong> of exact scores.</li></ul>'
  .($d['simDrawPct']+5<$d['drawPct']?'<p class="s1tip">Tip: a well-chosen draw is one of the best ways to beat it.</p>':'').'</section></div>';
 // Everything below is for people who like numbers.
 $h.='<details class="s1more"><summary>More Expert bot stats</summary><div class="s1grid">';
 $mineAt=array_search($uid,array_column($d['players'],'id'),true);[$bars,$trim]=pcTrimChart(array_map(fn($p)=>[$p['name'],$p['diff'],$p['name'].' '.$p['points'].', Expert bots '.number_format($p['sim'],1).' ('.$p['picks'].' matches)'],$d['players']),$mineAt===false?null:$mineAt);
 if($d['players'])$h.='<section class="panel s1card s1wide"><h2>Same matches only</h2><p class="note">Your points against the average of the five Expert bots, on just the matches you predicted. A missed match doesn’t count against you. Jokers are left out.'.($trim?' '.$trim:'').'</p>'
  .pcDivergingBars($bars).'<div class="chartkey"><span><i class="cs-you"></i>Points ahead of the Expert bots</span><span><i class="cs-sim"></i>Points behind the Expert bots</span></div></section>';
 if($ms['matches']){$pm=fn($p,$n)=>$n?number_format($p/$n,2):'–';
  $h.='<section class="panel s1card"><h2>Points per match</h2>'.pcPlainBars([['Real players',$hp=$ms['humans']['n']?$ms['humans']['points']/$ms['humans']['n']:0,$pm($ms['humans']['points'],$ms['humans']['n']),'you'],['Expert bots',$sp=$ms['sim']['n']?$ms['sim']['points']/$ms['sim']['n']:0,$pm($ms['sim']['points'],$ms['sim']['n']),'sim'],['The Bookie',$bp=$ms['bookie']['points']/$ms['matches'],$pm($ms['bookie']['points'],$ms['matches']),'bookie']],max($hp,$sp,$bp,0.01)).'<p class="note">The Bookie always picks the bookmakers’ favourite score.</p></section>';}
 $h.='<section class="panel s1card"><h2>The Expert bots got these wrong</h2>';
 if(!$d['blind'])$h.='<p>At least one Expert bot scored on every match.</p>';
 else{$h.='<p class="note">No Expert bot scored on '.$d['blinds'].' of '.$d['matches'].' matches.</p><ul class="s1list">';
  foreach($d['blind'] as $m)$h.='<li>'.$fx($m['fixture']).'<br><span class="note">Most said '.$e($m['pick']).'. '.($m['picks']?($m['right']?$m['right'].' of '.$m['picks'].' real player'.($m['picks']===1?'':'s').' got the result right':'No real player got it right either'):'No real players predicted it').'.</span></li>';
  $h.='</ul>';}
 $h.='</section><section class="panel s1card s1wide"><h2>The five Expert bots</h2><ol class="s1squad">';
 $pers=sim1Personas();
 foreach($d['squad'] as $s){$ps=$pers[$s['id']]??null;$h.='<li><span>'.$e($s['name']).'</span><b>'.$s['points'].' pts</b><small>'.$s['exact'].' exact · '.$s['correct'].' results</small>'.($ps?'<div class="s1style"><strong>'.$e($ps[0]).'</strong> · '.$e($ps[1]).'</div>':'').'</li>';}
 return $h.'</ol><p class="note">Jokers are left out here.</p></section></div></details>';
}
