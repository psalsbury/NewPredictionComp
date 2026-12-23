<?php
require_once __DIR__.'/inc/charts.php';
function predictionPoints(int $h,int $a,int $actualH,int $actualA):int{
 return pc_points($h,$a,$actualH,$actualA);
}
function personalPerformance(PDO $db,int $uid,int $year,?array $period=null):array{
 // $period: a pc_periods() entry with start_utc/end_utc (the My results period picker); null = the whole season.
 $start=$period['start_utc']??$year.'-07-01T00:00:00Z';$end=$period['end_utc']??($year+1).'-07-01T00:00:00Z';
 $scope=$period&&function_exists('pc_period_fixture_sql')?pc_period_fixture_sql($period,'f'):'';
 $q=$db->prepare("SELECT f.id,f.kickoff_utc,f.home_score actual_home,f.away_score actual_away,p.home_score,p.away_score FROM predictions p JOIN fixtures f ON f.id=p.fixture_id WHERE p.user_id=? AND f.status='FT' AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?) AND julianday(f.kickoff_utc)<=julianday('now')$scope ORDER BY julianday(f.kickoff_utc)");
 $q->execute([$uid,$start,$end]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
 $q=$db->prepare("SELECT p.fixture_id,p.home_score,p.away_score FROM predictions p JOIN users u ON u.id=p.user_id JOIN fixtures f ON f.id=p.fixture_id WHERE u.is_bot=1 AND u.bot_grade=1 AND u.id<>? AND f.status='FT' AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?) AND julianday(f.kickoff_utc)<=julianday('now')$scope");
 $q->execute([$uid,$start,$end]);$bots=[];foreach($q as $b)$bots[(int)$b['fixture_id']][]=$b;
 $stats=['played'=>0,'points'=>0,'exact'=>0,'resultOnly'=>0,'correct'=>0,'accuracy'=>0,'monthly'=>[],'sim'=>['compared'=>0,'wins'=>0,'ties'=>0,'losses'=>0]];
 foreach($rows as $r){
 $h=(int)$r['actual_home'];$a=(int)$r['actual_away'];$pts=predictionPoints((int)$r['home_score'],(int)$r['away_score'],$h,$a);
 $key=(new DateTimeImmutable($r['kickoff_utc'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/London'))->format('Y-m');
 if(!isset($stats['monthly'][$key]))$stats['monthly'][$key]=['label'=>date('M Y',strtotime($key.'-01')),'played'=>0,'points'=>0,'exact'=>0,'correct'=>0];
 $stats['played']++;$stats['points']+=$pts;$stats['monthly'][$key]['played']++;$stats['monthly'][$key]['points']+=$pts;
 if($pts===5){$stats['exact']++;$stats['monthly'][$key]['exact']++;}elseif($pts===3)$stats['resultOnly']++;
 if($pts>0){$stats['correct']++;$stats['monthly'][$key]['correct']++;}
 if(isset($bots[(int)$r['id']])){
 $sum=0;$n=count($bots[(int)$r['id']]);foreach($bots[(int)$r['id']] as $b)$sum+=predictionPoints((int)$b['home_score'],(int)$b['away_score'],$h,$a);
 $stats['sim']['compared']++;$stats['sim'][$pts*$n>$sum?'wins':($pts*$n===$sum?'ties':'losses')]++;
 }}
 $stats['form']=pcRecentForm($db,$uid);
 $stats['season']=seasonVsSim1($db,$uid,$year);
 $stats['table']=yourTable($db,$uid,$year);
 $stats['habits']=predictionHabits($db,$uid,$year);
 $stats['whatif']=whatIf($db,$uid,$year);
 $stats['records']=seasonRecords($db,$uid,$year);
 $stats['accuracy']=$stats['played']?round(100*$stats['correct']/$stats['played']):0;return $stats;
}
// Running season totals, gameweek by gameweek: the player against the Expert bots' average on the same matches.
function seasonVsSim1(PDO $db,int $uid,int $year):array{
 $q=$db->prepare("SELECT g.gameweek,f.id,f.home_score ah,f.away_score aa,p.home_score ph,p.away_score pa,b.home_score bh,b.away_score ba
  FROM predictions p JOIN fixtures f ON f.id=p.fixture_id JOIN fixture_gameweeks g ON g.fixture_id=f.id
  JOIN predictions b ON b.fixture_id=f.id AND b.user_id<>p.user_id JOIN users u ON u.id=b.user_id AND u.is_bot=1 AND u.bot_grade=1
  WHERE p.user_id=? AND g.season=? AND f.status='FT' AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL ORDER BY g.gameweek,f.id");
 $q->execute([$uid,$year]);$m=[];
 foreach($q as $r){$id=(int)$r['id'];$h=(int)$r['ah'];$a=(int)$r['aa'];
  $m[$id]??=['gw'=>(int)$r['gameweek'],'you'=>predictionPoints((int)$r['ph'],(int)$r['pa'],$h,$a),'sim'=>[]];
  $m[$id]['sim'][]=predictionPoints((int)$r['bh'],(int)$r['ba'],$h,$a);}
 if(!$m)return [];
 $weeks=[];foreach($m as $x){$weeks[$x['gw']]??=[0,0.0];$weeks[$x['gw']][0]+=$x['you'];$weeks[$x['gw']][1]+=array_sum($x['sim'])/count($x['sim']);}
 $you=0;$sim=0.0;$out=[];
 for($gw=min(array_keys($weeks));$gw<=max(array_keys($weeks));$gw++){[$y,$s]=$weeks[$gw]??[0,0.0];$you+=$y;$sim+=$s;
  $out[]=['gw'=>$gw,'week'=>$y,'simWeek'=>round($s,1),'you'=>$you,'sim'=>round($sim,1),'played'=>isset($weeks[$gw])];}
 return $out;
}
function renderSeasonRace(array $w):void{
 if(!$w)return;
 $n=count($w);$last=$w[$n-1];$gap=round($last['you']-$last['sim'],1);$num=fn($v)=>rtrim(rtrim(number_format((float)$v,1),'0'),'.');
 $summary=$gap>0?'You are '.$num($gap).($num($gap)==='1'?' point':' points').' ahead of the Expert bots.':($gap<0?'You are '.$num(-$gap).($num(-$gap)==='1'?' point':' points').' behind the Expert bots.':'You are level with the Expert bots.');
 echo '<section class="performancepanel seasonrace"><h3>Season race: you v the Expert bots</h3><p class="sgsummary">'.$summary.'</p>';
 echo '<div class="sglegend"><span><i class="sgyou"></i>You <b>'.$last['you'].'</b></span><span><i class="sgsim"></i>Expert bots’ average <b>'.$num($last['sim']).'</b></span></div>';
 if($n>1){
  $top=max(array_map(fn($p)=>max($p['you'],$p['sim']),$w));
  $step=1;foreach([1,2,5,10,20,25,50,100,200,250,500,1000] as $step)if($step*4>=$top)break;
  $max=$step*4;$x=fn($i)=>round(100*$i/($n-1),2);$y=fn($v)=>round(100-100*$v/$max,2);
  $line=function(string $k)use($w,$x,$y){$p=[];foreach($w as $i=>$r)$p[]=$x($i).','.$y($r[$k]);return implode(' ',$p);};
  echo '<div class="sgchart"><div class="sgplot">';
  for($t=0;$t<=4;$t++)echo '<div class="sggrid" style="bottom:'.($t*25).'%"><span>'.($t*$step).'</span></div>';
  echo '<svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><polyline class="sgsim" points="'.$line('sim').'"/><polyline class="sgyou" points="'.$line('you').'"/></svg>';
  echo '<div class="sgcursor" hidden></div>';
  foreach(['sim','you'] as $k)echo '<i class="sgdot sg'.$k.'" style="left:100%;top:'.$y($last[$k]).'%"></i>';
  echo '<div class="sghits">';
  foreach($w as $i=>$r){$left=max(0,$x($i)-50/($n-1));$right=min(100,$x($i)+50/($n-1));
   $text='Gameweek '.$r['gw'].': you '.$r['you'].($r['played']?' (+'.$r['week'].')':' (no picks)').', Expert bots '.$num($r['sim']).($r['played']?' (+'.$num($r['simWeek']).')':'');
   echo '<button type="button" class="sghit" style="left:'.$left.'%;width:'.($right-$left).'%" data-x="'.$x($i).'" data-text="'.htmlspecialchars($text,ENT_QUOTES).'" aria-label="'.htmlspecialchars($text,ENT_QUOTES).'"></button>';}
  echo '</div></div><div class="sgx"><span>GW '.$w[0]['gw'].'</span><span>GW '.$last['gw'].'</span></div></div>';
  echo '<p class="sgread" aria-live="polite">Tap or hover on the graph to see a gameweek.</p>';
  echo '<details class="sgtable"><summary>Show as a table</summary><table><thead><tr><th>Gameweek</th><th>You</th><th>Expert bots</th><th>Your total</th><th>Bots’ total</th></tr></thead><tbody>';
  foreach($w as $r)echo '<tr><td>'.$r['gw'].'</td><td>'.($r['played']?$r['week']:'–').'</td><td>'.($r['played']?$num($r['simWeek']):'–').'</td><td>'.$r['you'].'</td><td>'.$num($r['sim']).'</td></tr>';
  echo '</tbody></table></details>';
 }else echo '<p>The graph appears once you have results from two gameweeks.</p>';
 echo '<p class="performancenote">“Expert bots” is the average of our five hardest bots. Only matches you predicted count, without jokers.</p></section>';
}
// Points in each gameweek: a column for the player and a line across it for the Expert bots' average.
function renderWeekPoints(array $w):void{
 $n=count($w);if($n<2)return;$num=fn($v)=>pcChNum((float)$v);
 $top=max(array_map(fn($p)=>max($p['week'],$p['simWeek']),$w));
 $step=1;foreach([1,2,3,4,5,6,8,10,15,20,25,50] as $step)if($step*4>=$top)break;$max=$step*4;
 $beat=count(array_filter($w,fn($r)=>$r['played']&&$r['week']>$r['simWeek']));$played=count(array_filter($w,fn($r)=>$r['played']));
 $slot=100/$n;$mid=fn($i)=>round($slot*($i+.5),2);
 echo '<section class="performancepanel seasonrace sgweeks"><h3>Points each gameweek</h3><p class="sgsummary">You beat the Expert bots in '.$beat.' of '.$played.' gameweeks.</p>';
 echo '<div class="sglegend"><span><i class="wkyou"></i>You</span><span><i class="sgsim"></i>Expert bots’ average</span></div><div class="sgchart"><div class="sgplot">';
 for($t=0;$t<=4;$t++)echo '<div class="sggrid" style="bottom:'.($t*25).'%"><span>'.($t*$step).'</span></div>';
 echo '<div class="sgcursor" hidden></div>';
 foreach($w as $i=>$r){if(!$r['played'])continue;
  if($r['week']>0)echo '<i class="wkcol" style="left:'.$mid($i).'%;width:'.round($slot*.62,2).'%;height:'.round(100*$r['week']/$max,2).'%"></i>';
  echo '<i class="wksim" style="left:'.$mid($i).'%;width:'.round($slot*.84,2).'%;bottom:'.round(100*$r['simWeek']/$max,2).'%"></i>';}
 echo '<div class="sghits">';
 foreach($w as $i=>$r){$text='Gameweek '.$r['gw'].': '.($r['played']?'you '.$r['week'].', Expert bots '.$num($r['simWeek']):'no picks');
  echo '<button type="button" class="sghit" style="left:'.round($slot*$i,2).'%;width:'.round($slot,2).'%" data-x="'.$mid($i).'" data-text="'.pcCh($text).'" aria-label="'.pcCh($text).'"></button>';}
 echo '</div></div><div class="sgx"><span>GW '.$w[0]['gw'].'</span><span>GW '.$w[$n-1]['gw'].'</span></div></div>';
 echo '<p class="sgread" aria-live="polite">Tap or hover on the graph to see a gameweek.</p></section>';
}
function renderForm(array $s):void{
 if(empty($s['form']))return;
 echo '<section class="performancepanel formpanel"><h3>Your last '.count($s['form']).' predictions</h3>'.pcFormStrip($s['form']).'<div class="splitkey" aria-hidden="true"><span><i class="cs-exact"></i>5 exact score</span><span><i class="cs-right"></i>3 right result</span><span><i class="cs-miss"></i>0 missed</span></div><p class="performancenote">Newest on the right.</p></section>';
}
// "Your Premier League": the real table with the player's scores in place of the results they predicted.
function yourTable(PDO $db,int $uid,int $year):?array{
 require_once __DIR__.'/standings.php';
 $start=$year.'-07-01T00:00:00Z';$end=($year+1).'-07-01T00:00:00Z';
 $q=$db->prepare("SELECT f.id,p.home_score,p.away_score FROM predictions p JOIN fixtures f ON f.id=p.fixture_id WHERE p.user_id=? AND f.status='FT' AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?)");
 $q->execute([$uid,$start,$end]);$mine=[];foreach($q as $r)$mine[(int)$r['id']]=[(int)$r['home_score'],(int)$r['away_score']];
 if(!$mine)return null;
 $real=leagueStandings($db,$start,$end);$yours=leagueStandings($db,$start,$end,$mine);
 $actual=[];foreach($real['rows'] as $r)$actual[$r['team']]=$r;
 $rows=[];foreach($yours['rows'] as $r)$rows[]=['team'=>$r['team'],'pos'=>$r['position'],'pts'=>$r['pts'],'real'=>$actual[$r['team']]['position'],'realPts'=>$actual[$r['team']]['pts']];
 return ['rows'=>$rows,'used'=>count($mine),'matches'=>$real['matches']];
}
function renderYourTable(?array $t):void{
 if(!$t)return;$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
 $right=count(array_filter($t['rows'],fn($r)=>$r['pos']===$r['real']));
 $off=$t['rows'];usort($off,fn($a,$b)=>abs($b['real']-$b['pos'])<=>abs($a['real']-$a['pos']));$big=$off[0];
 echo '<section class="performancepanel yourtable"><h3>Your Premier League</h3><p>The table if your scores had come true. ';
 echo $right.' of '.count($t['rows']).' clubs '.($right===1?'is':'are').' in the right place.';
 if($big['real']!==$big['pos'])echo ' Biggest difference: '.$e($big['team']).', '.$e(pcPlace($big['pos'])).' in yours and '.$e(pcPlace($big['real'])).' in real life.';
 echo '</p><table><thead><tr><th>#</th><th>Club</th><th>Pts</th><th>Real</th><th>Real pts</th></tr></thead><tbody>';
 foreach($t['rows'] as $r){$d=$r['real']-$r['pos'];
  $move=$d>0?'<small class="ytup" title="Higher in your table">▲'.$d.'</small>':($d<0?'<small class="ytdown" title="Lower in your table">▼'.(-$d).'</small>':'<small class="ytsame" title="Same place">=</small>');
  echo '<tr><td>'.$r['pos'].'</td><td class="ytclub">'.$e($r['team']).' '.$move.'</td><td><b>'.$r['pts'].'</b></td><td>'.$r['real'].'</td><td>'.$r['realPts'].'</td></tr>';}
 echo '</tbody></table><p class="performancenote">Uses your score for the '.$t['used'].' of '.$t['matches'].' finished matches you predicted, and the real result for the rest. ▲ means you have the club higher than it really is.</p></section>';
}
function pcPlace(int $n):string{return $n.(($n%100>=11&&$n%100<=13)?'th':(['st','nd','rd'][($n%10)-1]??'th'));}
// The player's prediction habits this season, from finished matches they predicted.
function predictionHabits(PDO $db,int $uid,int $year):?array{
 require_once dirname(__FILE__).'/clubs.php';
 $q=$db->prepare("SELECT f.home,f.away,f.home_score ah,f.away_score aa,p.home_score ph,p.away_score pa FROM predictions p JOIN fixtures f ON f.id=p.fixture_id WHERE p.user_id=? AND f.status='FT' AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?)");
 $q->execute([$uid,$year.'-07-01T00:00:00Z',($year+1).'-07-01T00:00:00Z']);
 $n=0;$scores=[];$picked=[0,0,0];$happened=[0,0,0];$goals=0;$real=0;$clubs=[];
 $side=fn($h,$a)=>$h>$a?0:($h===$a?1:2);
 foreach($q as $r){$ph=(int)$r['ph'];$pa=(int)$r['pa'];$ah=(int)$r['ah'];$aa=(int)$r['aa'];$n++;
  $k=$ph.'–'.$pa;$scores[$k]??=['score'=>$k,'used'=>0,'hit'=>0];$scores[$k]['used']++;if($ph===$ah&&$pa===$aa)$scores[$k]['hit']++;
  $picked[$side($ph,$pa)]++;$happened[$side($ah,$aa)]++;$goals+=$ph+$pa;$real+=$ah+$aa;
  $pts=predictionPoints($ph,$pa,$ah,$aa);
  foreach([$r['home'],$r['away']] as $name){$c=pcClubName($name,$db);$clubs[$c]??=['club'=>$c,'n'=>0,'right'=>0,'pts'=>0];$clubs[$c]['n']++;$clubs[$c]['right']+=(int)($pts>0);$clubs[$c]['pts']+=$pts;}
 }
 if(!$n)return null;
 $scores=array_values($scores);usort($scores,fn($a,$b)=>[$b['used'],$b['hit'],$a['score']]<=>[$a['used'],$a['hit'],$b['score']]);
 // A club needs a few matches before it can count as your best or worst.
 $ranked=array_values(array_filter($clubs,fn($c)=>$c['n']>=4));
 usort($ranked,fn($a,$b)=>[$b['right']/$b['n'],$b['pts']/$b['n'],$a['club']]<=>[$a['right']/$a['n'],$a['pts']/$a['n'],$b['club']]);
 $take=min(3,intdiv(count($ranked),2));
 return ['n'=>$n,'scores'=>array_slice($scores,0,5),'picked'=>$picked,'happened'=>$happened,'goals'=>$goals/$n,'realGoals'=>$real/$n,
  'best'=>array_slice($ranked,0,$take),'worst'=>$take?array_reverse(array_slice($ranked,-$take)):[]];
}
function renderHabits(?array $h):void{
 if(!$h)return;$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$pc=fn($v)=>(int)round(100*$v/$h['n']);
 echo '<section class="performancepanel habits"><h3>Your prediction habits</h3>';
 if($h['n']<10){echo '<p>These appear once 10 matches you predicted have finished. You have '.$h['n'].' so far.</p></section>';return;}
 echo '<h4>Favourite scores</h4><table><thead><tr><th>You picked</th><th>Times</th><th>Came in</th></tr></thead><tbody>';
 foreach($h['scores'] as $s)echo '<tr><td>'.$e($s['score']).'</td><td>'.$s['used'].'</td><td>'.$s['hit'].'</td></tr>';
 echo '</tbody></table><h4>Home, draw or away</h4>';
 $hda=fn($c)=>[['Home win',$c[0],'home'],['Draw',$c[1],'draw'],['Away win',$c[2],'away']];
 echo '<div class="splitrow"><small>You picked</small>'.pcSplitBar('You picked',$hda($h['picked']),true,false).'</div><div class="splitrow"><small>It happened</small>'.pcSplitBar('It happened',$hda($h['happened']),true,false).'</div><div class="splitkey" aria-hidden="true"><span><i class="cs-home"></i>Home win</span><span><i class="cs-draw"></i>Draw</span><span><i class="cs-away"></i>Away win</span></div>';
 echo '<p>You predict '.number_format($h['goals'],1).' goals a match; there have been '.number_format($h['realGoals'],1).'.</p><details class="charttable"><summary>Show as a table</summary><table><thead><tr><th>Result</th><th>You picked</th><th>It happened</th></tr></thead><tbody>';
 foreach(['Home win','Draw','Away win'] as $i=>$label)echo '<tr><td>'.$label.'</td><td>'.$pc($h['picked'][$i]).'%</td><td>'.$pc($h['happened'][$i]).'%</td></tr>';
 echo '<tr><td>Goals per match</td><td>'.number_format($h['goals'],1).'</td><td>'.number_format($h['realGoals'],1).'</td></tr></tbody></table></details>';
 foreach(['best'=>'Clubs you read best','worst'=>'Clubs you read worst'] as $key=>$title){
  if(!$h[$key])continue;
  echo '<h4>'.$title.'</h4>'.pcPlainBars(array_map(fn($c)=>[$c['club'],$c['right']/$c['n'],$c['right'].' of '.$c['n'],'you'],$h[$key]),1);}
 echo '<p class="performancenote">This season, from the '.$h['n'].' finished matches you predicted. Joker doubles are not counted. A club needs 4 of your predictions to be ranked.</p></section>';
}
// "What if": how other ways of picking would have scored on the matches the player predicted.
// Each way is compared with the player's own points on exactly the matches it can pick.
function whatIf(PDO $db,int $uid,int $year):?array{
 require_once __DIR__.'/inc/score-odds.php';
 $where="f.status='FT' AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?)";
 $range=[$year.'-07-01T00:00:00Z',($year+1).'-07-01T00:00:00Z'];
 $q=$db->prepare("SELECT f.id,f.home_score ah,f.away_score aa,p.home_score ph,p.away_score pa FROM predictions p JOIN fixtures f ON f.id=p.fixture_id WHERE p.user_id=? AND $where");
 $q->execute([$uid,...$range]);$mine=[];foreach($q as $r)$mine[(int)$r['id']]=$r;
 if(!$mine)return null;$in=implode(',',array_keys($mine));
 $bots=[];foreach($db->query("SELECT p.fixture_id,p.home_score,p.away_score FROM predictions p JOIN users u ON u.id=p.user_id WHERE p.fixture_id IN ($in) AND u.is_bot=1 AND u.bot_grade=1 AND u.id<>".$uid) as $r)$bots[(int)$r['fixture_id']][]=[(int)$r['home_score'],(int)$r['away_score']];
 $others=pcCached($db,'crowd-'.$year,function()use($db,$where,$range){ // every listed player's picks: [match][score]=>how many
  $q=$db->prepare("SELECT p.fixture_id,p.home_score,p.away_score FROM fixtures f JOIN predictions p ON p.fixture_id=f.id JOIN users u ON u.id=p.user_id WHERE $where AND COALESCE(u.is_bot,0)=0 AND ".pc_listed_sql().' ORDER BY p.fixture_id,p.user_id');
  $q->execute($range);$c=[];foreach($q as $r){$k=(int)$r['home_score'].'-'.(int)$r['away_score'];$c[(int)$r['fixture_id']][$k]=($c[(int)$r['fixture_id']][$k]??0)+1;}return $c;});
 $q=$db->prepare('SELECT 1 FROM users u WHERE u.id=? AND '.pc_listed_sql());$q->execute([$uid]); // your own pick isn't part of the crowd
 if($q->fetchColumn())foreach($mine as $fid=>$r){$k=(int)$r['ph'].'-'.(int)$r['pa'];if(($others[$fid][$k]??0)>1)$others[$fid][$k]--;else unset($others[$fid][$k]);}
 $models=pcScoreModels($db,array_keys($mine));
 $ways=[];foreach(['two'=>'Always 2–1','one'=>'Always 1–1','crowd'=>'Following the crowd','bookie'=>"Bookies’ favourite score",'sim'=>'Expert bots’ average'] as $k=>$label)$ways[$k]=['label'=>$label,'n'=>0,'them'=>0.0,'you'=>0];
 foreach($mine as $fid=>$r){$x=(int)$r['ah'];$y=(int)$r['aa'];$you=predictionPoints((int)$r['ph'],(int)$r['pa'],$x,$y);
  $add=function(string $k,float $pts)use(&$ways,$you){$ways[$k]['n']++;$ways[$k]['them']+=$pts;$ways[$k]['you']+=$you;};
  $add('two',predictionPoints(2,1,$x,$y));$add('one',predictionPoints(1,1,$x,$y));
  // The crowd: the most popular result among other real players, then its most popular score. Needs two of them.
  if(array_sum($others[$fid]??[])>=2){$res=[];$lines=[];foreach($others[$fid] as $line=>$c){[$h,$a]=array_map('intval',explode('-',(string)$line));$o=$h<=>$a;$res[$o]=($res[$o]??0)+$c;$lines[$o][$line]=$c;}
   arsort($res);$top=$lines[array_key_first($res)];arsort($top);[$h,$a]=array_map('intval',explode('-',(string)array_key_first($top)));$add('crowd',predictionPoints($h,$a,$x,$y));}
  if(!empty($models[$fid]['fav'])){[$h,$a]=array_map('intval',explode('-',$models[$fid]['fav']));$add('bookie',predictionPoints($h,$a,$x,$y));}
  if(!empty($bots[$fid])){$sum=0;foreach($bots[$fid] as [$h,$a])$sum+=predictionPoints($h,$a,$x,$y);$add('sim',$sum/count($bots[$fid]));}
 }
 return ['n'=>count($mine),'ways'=>array_values(array_filter($ways,fn($w)=>$w['n']>0))];
}
function renderWhatIf(?array $w):void{
 if(!$w)return;$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$num=fn($v)=>rtrim(rtrim(number_format((float)$v,1),'0'),'.');
 echo '<section class="performancepanel whatif"><h3>What if?</h3>';
 if($w['n']<10){echo '<p>This appears once 10 matches you predicted have finished. You have '.$w['n'].' so far.</p></section>';return;}
 $beaten=count(array_filter($w['ways'],fn($x)=>$x['you']-$x['them']>0.05));
 echo '<p>Your own picks beat '.$beaten.' of these '.count($w['ways']).' ways of picking.</p>'.pcDivergingBars(array_map(fn($x)=>[$x['label'],$x['you']-$x['them'],'You '.$x['you'].', '.$x['label'].' '.$num($x['them']).' ('.$x['n'].' matches)'],$w['ways'])).'<div class="chartkey"><span><i class="cs-you"></i>Points you were ahead</span><span><i class="cs-sim"></i>Points you were behind</span></div><details class="charttable"><summary>Show as a table</summary><table><thead><tr><th>Instead of your picks</th><th>Matches</th><th>It scored</th><th>You scored</th></tr></thead><tbody>';
 foreach($w['ways'] as $x){$d=$x['you']-$x['them'];$cls=$d>0.05?'wiwon':($d<-0.05?'wilost':'');
  echo '<tr class="'.$cls.'"><td>'.$e($x['label']).'</td><td>'.$x['n'].'</td><td><b>'.$num($x['them']).'</b></td><td>'.$x['you'].'</td></tr>';}
 echo '</tbody></table></details><p class="performancenote">Each row counts only matches you predicted. The crowd needs two other players, and the bookies’ pick needs stored prices, so those rows can cover fewer matches. No jokers.</p></section>';
}
// The player's season records, from finished matches they predicted. Points are raw 5/3/0.
function seasonRecords(PDO $db,int $uid,int $year):?array{
 require_once __DIR__.'/inc/recap.php';
 $q=$db->prepare("SELECT f.id,f.home,f.away,f.kickoff_utc,f.home_score ah,f.away_score aa,p.home_score,p.away_score,g.gameweek,o.home price_home,o.draw price_draw,o.away price_away,o.observed_at,o.fetched_at
  FROM predictions p JOIN fixtures f ON f.id=p.fixture_id LEFT JOIN fixture_gameweeks g ON g.fixture_id=f.id LEFT JOIN fixture_odds o ON o.fixture_id=f.id
  WHERE p.user_id=? AND f.status='FT' AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?) ORDER BY julianday(f.kickoff_utc),f.id");
 $q->execute([$uid,$year.'-07-01T00:00:00Z',($year+1).'-07-01T00:00:00Z']);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
 if(!$rows)return null;
 $exactPrices=pcScorePrices($db,array_column($rows,'id'));
 $weeks=[];$run=0;$bestRun=0;$exactRun=0;$bestExactRun=0;$bold=null;$long=null;
 foreach($rows as $r){$ph=(int)$r['home_score'];$pa=(int)$r['away_score'];$h=(int)$r['ah'];$a=(int)$r['aa'];$pts=predictionPoints($ph,$pa,$h,$a);
  if($r['gameweek']!==null){$g=(int)$r['gameweek'];$weeks[$g]??=['gw'=>$g,'pts'=>0,'right'=>0,'n'=>0];$weeks[$g]['pts']+=$pts;$weeks[$g]['right']+=(int)($pts>0);$weeks[$g]['n']++;}
  $run=$pts>0?$run+1:0;$bestRun=max($bestRun,$run);$exactRun=$pts===5?$exactRun+1:0;$bestExactRun=max($bestExactRun,$exactRun);
  $match=pcClubName($r['home'],$db).' '.$h.'–'.$a.' '.pcClubName($r['away'],$db);
  if($pts>0){$p=recapPrice($r);if($p!==null&&($bold===null||$p>$bold['price']))$bold=['price'=>$p,'match'=>$match,'pick'=>$ph.'–'.$pa];}
  if($pts===5){$p=$exactPrices[(int)$r['id']][$ph.'-'.$pa]??null;if($p!==null&&($long===null||$p>$long['price']))$long=['price'=>$p,'match'=>$match];}
 }
 // Most points in a gameweek; the later week wins a tie.
 $best=null;foreach($weeks as $w)if($best===null||$w['pts']>$best['pts']||($w['pts']===$best['pts']&&$w['gw']>$best['gw']))$best=$w;
 return ['best'=>$best,'run'=>$bestRun,'current'=>$run,'exactRun'=>$bestExactRun,'bold'=>$bold,'long'=>$long];
}
function renderRecords(?array $r):void{
 if(!$r)return;$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$odds=fn($v)=>rtrim(rtrim(number_format((float)$v,2),'0'),'.');
 $items=[];
 if($r['best'])$items[]=['Best gameweek',$r['best']['pts'].' points','Gameweek '.$r['best']['gw'].' · '.$r['best']['right'].' of '.$r['best']['n'].' results right'];
 $items[]=['Longest correct run',$r['run'].' in a row',$r['current']>0?'Your current run is '.$r['current'].'.':'Your current run is over.'];
 if($r['exactRun']>1)$items[]=['Exact scores in a row',(string)$r['exactRun'],''];
 if($r['bold'])$items[]=['Boldest correct call','Odds '.$odds($r['bold']['price']),$r['bold']['match'].' (you said '.$r['bold']['pick'].')'];
 if($r['long'])$items[]=['Longest-odds exact score','Odds '.$odds($r['long']['price']),$r['long']['match']];
 echo '<section class="performancepanel records"><h3>Your records</h3><dl>';
 foreach($items as [$label,$value,$detail])echo '<div><dt>'.$e($label).'</dt><dd><strong>'.$e($value).'</strong>'.($detail!==''?'<span>'.$e($detail).'</span>':'').'</dd></div>';
 echo '</dl><p class="performancenote">This season, from matches you predicted. No jokers. Odds are decimal, taken before kick-off, and cover only matches with stored prices.</p></section>';
}
// Buttons that scroll to the season sections; only for sections this player will actually see.
function renderPerformanceJumps(array $s):void{
 $links=array_filter(['seasonrace'=>!empty($s['season'])?'Season graph':null,'habits'=>!empty($s['habits'])?'Habits':null,'whatif'=>!empty($s['whatif'])?'What if':null,'records'=>!empty($s['records'])?'Records':null,'yourtable'=>!empty($s['table'])?'Your table':null]);
 if(count($links)<2)return;
 echo '<nav class="perfjumps" aria-label="Jump to">';
 foreach($links as $target=>$text)echo '<button type="button" data-jump="'.$target.'">'.$text.'</button>';
 echo '</nav>';
}
function renderPersonalPerformance(array $s,?string $label=null):void{
 renderPerformanceJumps($s);
 echo '<div class="performanceintro">'.htmlspecialchars($label??'Your season so far').' · Completed matches you predicted</div>';
 if(!$s['played']){renderForm($s);renderSeasonRace($s['season']??[]);renderWeekPoints($s['season']??[]);renderHabits($s['habits']??null);renderWhatIf($s['whatif']??null);renderRecords($s['records']??null);renderYourTable($s['table']??null);echo '<div class="emptyhistory">'.($label===null?'Your performance will appear after your first predicted match finishes.':'No finished matches you predicted in this period yet. Pick another period above.').'</div>';return;}
 echo '<div class="performancegrid">';
 foreach([[$s['points'],'Points'],[$s['exact'].' / '.$s['played'],'Exact scores'],[$s['correct'].' / '.$s['played'],'Correct results'],[$s['accuracy'].'%','Result accuracy']] as [$value,$label])echo '<div><strong>'.htmlspecialchars((string)$value).'</strong><span>'.$label.'</span></div>';
 echo '</div>'.pcSplitBar('How your predictions did',[['Exact score',$s['exact'],'exact'],['Right result only',$s['resultOnly'],'right'],['Missed',$s['played']-$s['correct'],'miss']],false).'<p class="performancenote">Correct results include exact scores.</p>';
 renderForm($s);renderSeasonRace($s['season']??[]);renderWeekPoints($s['season']??[]);renderHabits($s['habits']??null);renderWhatIf($s['whatif']??null);renderRecords($s['records']??null);renderYourTable($s['table']??null);
 $sim=$s['sim'];echo '<section class="performancepanel"><h3>You v the Expert bots, match by match</h3>';
 if(!$sim['compared'])echo '<p>Nothing to compare yet.</p>';
 else {echo pcSplitBar('Matches won',[['You won',$sim['wins'],'you'],['Level',$sim['ties'],'level'],['Expert bots won',$sim['losses'],'sim']],false);}
 echo '<p class="performancenote">Expert is our hardest level of bot. You win a match by scoring more than their average. <a href="/can-you-beat-the-bots">Which levels have you beaten? →</a></p></section>';
 echo '<section class="performancepanel"><h3>Monthly progress</h3><div class="performancemonths">';
 foreach($s['monthly'] as $m){$acc=round(100*$m['correct']/$m['played']);$share=round(100*$m['points']/($m['played']*5));echo '<div class="performancemonth"><div><strong>'.htmlspecialchars($m['label']).'</strong><b>'.$m['points'].' pts</b></div><div class="performancebar" role="img" aria-label="'.$m['points'].' of '.($m['played']*5).' possible points"><span style="width:'.$share.'%"></span></div><small>'.$m['played'].' matches · '.$m['exact'].' exact · '.$acc.'% correct results · '.number_format($m['points']/$m['played'],1).' pts per match</small></div>';}
 echo '</div><p class="performancenote">Bars show the share of possible points earned. Points per match helps compare months with different numbers of games.</p></section>';
}
