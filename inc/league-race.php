<?php
declare(strict_types=1);
require_once __DIR__.'/live-table.php'; // pcOrdinal()
// "League race": each member's position in a friends league after every gameweek, drawn as lines. Styles: assets/charts.css;
// tap/hover and the picture card: assets/share-cards.js. $members comes from friendLeagueProgress() so both always agree.
function pcLeagueRace(PDO $db,int $leagueId,array $members,DateTimeImmutable $start,DateTimeImmutable $end):?array{
 if(count($members)<2)return null;
 $sum=function()use($db,$leagueId,$start,$end):array{
  $q=$db->prepare("SELECT p.user_id,g.gameweek,SUM(COALESCE(p.points,0)) pts FROM predictions p JOIN fixtures f ON f.id=p.fixture_id JOIN fixture_gameweeks g ON g.fixture_id=f.id JOIN league_members m ON m.user_id=p.user_id AND m.league_id=?
  WHERE f.status='FT' AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?) AND julianday(f.kickoff_utc)<=julianday('now') GROUP BY p.user_id,g.gameweek ORDER BY g.gameweek");
  $q->execute([$leagueId,$start->format('c'),$end->format('c')]);$got=[];
  foreach($q as $r)$got[(int)$r['gameweek']][(int)$r['user_id']]=(int)$r['pts'];return $got;
 };
 $got=count($members)>50?pcCached($db,'race-'.$leagueId.'-'.sha1($start->format('c').$end->format('c')),$sum,sha1(implode(',',array_column($members,'id')))):$sum();
 $weeks=array_keys($got);if(count($weeks)<2)return null;
 $players=[];foreach($members as $m)$players[(int)$m['id']]=['name'=>(string)$m['display_name'],'you'=>!empty($m['is_you']),'bot'=>(int)$m['is_bot'],'id'=>(int)$m['id'],'pts'=>0,'cum'=>[],'pos'=>[],'rank'=>[]];
 foreach($weeks as $w){
  foreach($players as $id=>&$p){$p['pts']+=$got[$w][$id]??0;$p['cum'][]=$p['pts'];}unset($p);
  $order=array_values($players);usort($order,fn($a,$b)=>($b['pts']<=>$a['pts'])?:($a['bot']<=>$b['bot'])?:($a['id']<=>$b['id']));
  $prev=null;$rank=0;foreach($order as $i=>$o){if($prev!==$o['pts'])$rank=$i+1;$prev=$o['pts'];$players[$o['id']]['pos'][]=$i+1;$players[$o['id']]['rank'][]=$rank;}
 }
 // Colour belongs to the player, not the place: you are always blue, others by the order they signed up. Past six, grey.
 $ids=array_keys($players);sort($ids);$n=0;foreach($ids as $id)$players[$id]['colour']=$players[$id]['you']?'you':(++$n<=5?'p'.$n:'rest');
 $players=array_values($players);usort($players,fn($a,$b)=>end($a['pos'])<=>end($b['pos']));
 return ['weeks'=>$weeks,'players'=>$players];
}
function pcLeagueRaceSummary(array $race):string{
 $last=count($race['weeks'])-1;
 foreach($race['players'] as $p)if($p['you']){
  $now=$p['rank'][$last];$was=$p['rank'][0];$gw=$race['weeks'][0];$joint=count(array_filter($race['players'],fn($o)=>$o['rank'][$last]===$now))>1?'joint ':'';
  $ahead=null;foreach($race['players'] as $o)if($o['pts']>$p['pts'])$ahead=$o;$d=$ahead?$ahead['pts']-$p['pts']:0;$gap=$ahead?', '.$d.' point'.($d===1?'':'s').' behind '.$ahead['name']:'';
  return 'You are '.$joint.pcOrdinal($now).($now<$was?', up from '.pcOrdinal($was).' after gameweek '.$gw:($now>$was?', down from '.pcOrdinal($was).' after gameweek '.$gw:$gap)).'.';
 }
 [$a,$b]=$race['players'];$gap=$a['pts']-$b['pts'];
 return $gap?$a['name'].' leads by '.$gap.' point'.($gap===1?'':'s').'.':$a['name'].' and '.$b['name'].' are level at the top.';
}
function pcLeagueRaceHtml(?array $race,array $league,string $title,bool $share,string $tag='section',string $class='leaguerace'):string{
 if(!$race)return '';
 $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$w=$race['weeks'];$cols=count($w);$n=count($race['players']);$row=$n<=8?38:22;$big=$n>30;if($big)$share=false; // too many lines to draw or share: the top ten and you as a table
 $listed=$big?array_values(array_filter($race['players'],fn($p,$i)=>$i<10||$p['you'],ARRAY_FILTER_USE_BOTH)):$race['players'];
 $x=fn(int $i)=>round(100*$i/($cols-1),2);$y=fn(int $pos)=>round(100*($pos-.5)/$n,3);
 $h='<'.$tag.' class="'.$class.'"><div class="racehead"><h2>League race</h2>';
 if($share)$h.='<button type="button" class="sharecardbtn" data-card="league">Share the race</button>';
 $h.='</div><p class="racesummary">'.$e(pcLeagueRaceSummary($race)).'</p>';
 if(!$big){$svg='';$dots='';$labels='';$axis='';
 for($i=1;$i<=$n;$i++)$axis.='<span style="top:'.$y($i).'%">'.$i.'</span>';
 foreach([false,true] as $you)foreach($race['players'] as $p){if($p['you']!==$you)continue; // you on top
  $pts=[];foreach($p['pos'] as $i=>$pos)$pts[]=$x($i).','.$y($pos);
  $svg.='<polyline class="rl-'.$p['colour'].'" points="'.implode(' ',$pts).'"/>';
  foreach($p['pos'] as $i=>$pos)$dots.='<i class="rc-'.$p['colour'].'" style="left:'.$x($i).'%;top:'.$y($pos).'%"></i>';}
 foreach($race['players'] as $p)$labels.='<span'.($p['you']?' class="you"':'').' style="top:'.$y(end($p['pos'])).'%"><i class="rc-'.$p['colour'].'"></i><em>'.$e($p['name']).'</em><b>'.$p['pts'].'</b></span>';
 $hits='';foreach($w as $i=>$gw){
  $at=$race['players'];usort($at,fn($a,$b)=>$a['pos'][$i]<=>$b['pos'][$i]);
  $text='After gameweek '.$gw.': '.implode(', ',array_map(fn($p)=>$p['rank'][$i].' '.($p['you']?'you':$p['name']).' ('.$p['cum'][$i].')',array_slice($at,0,8))).($n>8?' …':'');
  $hits.='<button type="button" style="left:'.$x($i).'%;width:'.round(100/($cols-1),2).'%" data-x="'.$x($i).'" data-text="'.$e($text).'" aria-label="'.$e($text).'"></button>';}
 $chart='<div class="racechart" style="grid-template-rows:'.($row*$n).'px auto"><div class="raceaxis" aria-hidden="true">'.$axis.'</div><div class="raceplot"><div class="racecursor" hidden></div><svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">'.$svg.'</svg><div aria-hidden="true">'.$dots.'</div><div class="racehits">'.$hits.'</div></div><div class="racelabels" aria-hidden="true">'.$labels.'</div><div class="racex" aria-hidden="true"><span>GW '.$w[0].'</span><span>GW '.$w[$cols-1].'</span></div></div><p class="raceread" aria-live="polite">Tap or hover on the graph to see a gameweek.</p>';
 $h.=$n>12?'<details class="charttable"><summary>Show the graph for all '.$n.' players</summary>'.$chart.'</details>':$chart;}
 $h.='<details class="charttable"><summary>'.($big?'Show the top ten'.($listed[count($listed)-1]['you']&&count($listed)>10?' and you':''):'Show as a table').'</summary><div class="racetable"><table><thead><tr><th scope="col">Player</th>';
 foreach($w as $gw)$h.='<th scope="col">GW '.$gw.'</th>';
 $h.='</tr></thead><tbody>';
 foreach($listed as $p){$h.='<tr><th scope="row">'.$e($p['name']).'</th>';foreach($p['rank'] as $i=>$r)$h.='<td><b>'.$r.'</b><small>'.$p['cum'][$i].' pts</small></td>';$h.='</tr>';}
 $h.='</tbody></table></div></details><p class="racenote">Positions after each gameweek, from finished matches. Players level on points share a position'.($big?'':' but are drawn one above the other').'.</p>';
 if($share){
  $data=['league'=>(string)$league['name'],'url'=>pcLeagueInviteUrl((string)$league['code']),'title'=>$title,'weeks'=>$w,'players'=>array_map(fn($p)=>['name'=>$p['name'],'you'=>$p['you'],'colour'=>$p['colour'],'pts'=>$p['pts'],'pos'=>$p['pos'],'rank'=>end($p['rank'])],$race['players'])];
  $h.='<script type="application/json" class="carddata">'.json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).'</script>';
 }
 return $h.'</'.$tag.'>';
}
