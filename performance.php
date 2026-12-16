<?php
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
 $stats['season']=seasonVsSim1($db,$uid,$year);
 $stats['table']=yourTable($db,$uid,$year);
 $stats['accuracy']=$stats['played']?round(100*$stats['correct']/$stats['played']):0;return $stats;
}
// Running season totals, gameweek by gameweek: the player against the SIM1 average on the same matches.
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
 $summary=$gap>0?'You are '.$num($gap).($num($gap)==='1'?' point':' points').' ahead of SIM1.':($gap<0?'You are '.$num(-$gap).($num(-$gap)==='1'?' point':' points').' behind SIM1.':'You are level with SIM1.');
 echo '<section class="performancepanel seasonrace"><h3>Season race: you v SIM1</h3><p class="sgsummary">'.$summary.'</p>';
 echo '<div class="sglegend"><span><i class="sgyou"></i>You <b>'.$last['you'].'</b></span><span><i class="sgsim"></i>SIM1 average <b>'.$num($last['sim']).'</b></span></div>';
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
   $text='Gameweek '.$r['gw'].': you '.$r['you'].($r['played']?' (+'.$r['week'].')':' (no picks)').', SIM1 '.$num($r['sim']).($r['played']?' (+'.$num($r['simWeek']).')':'');
   echo '<button type="button" class="sghit" style="left:'.$left.'%;width:'.($right-$left).'%" data-x="'.$x($i).'" data-text="'.htmlspecialchars($text,ENT_QUOTES).'" aria-label="'.htmlspecialchars($text,ENT_QUOTES).'"></button>';}
  echo '</div></div><div class="sgx"><span>GW '.$w[0]['gw'].'</span><span>GW '.$last['gw'].'</span></div></div>';
  echo '<p class="sgread" aria-live="polite">Tap or hover on the graph to see a gameweek.</p>';
  echo '<details class="sgtable"><summary>Show as a table</summary><table><thead><tr><th>Gameweek</th><th>You</th><th>SIM1</th><th>Your total</th><th>SIM1 total</th></tr></thead><tbody>';
  foreach($w as $r)echo '<tr><td>'.$r['gw'].'</td><td>'.($r['played']?$r['week']:'–').'</td><td>'.($r['played']?$num($r['simWeek']):'–').'</td><td>'.$r['you'].'</td><td>'.$num($r['sim']).'</td></tr>';
  echo '</tbody></table></details>';
 }else echo '<p>The graph appears once you have results from two gameweeks.</p>';
 echo '<p class="performancenote">The whole season, counting only matches you predicted. SIM1 is the average of the five expert bots. Joker doubles are left out on both sides.</p></section>';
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
function renderPersonalPerformance(array $s,?string $label=null):void{
 echo '<div class="performanceintro">'.htmlspecialchars($label??'Your season so far').' · Completed matches you predicted</div>';
 if(!$s['played']){renderSeasonRace($s['season']??[]);renderYourTable($s['table']??null);echo '<div class="emptyhistory">'.($label===null?'Your performance will appear after your first predicted match finishes.':'No finished matches you predicted in this period yet. Pick another period above.').'</div>';return;}
 echo '<div class="performancegrid">';
 foreach([[$s['points'],'Points'],[$s['exact'].' / '.$s['played'],'Exact scores'],[$s['correct'].' / '.$s['played'],'Correct results'],[$s['accuracy'].'%','Result accuracy']] as [$value,$label])echo '<div><strong>'.htmlspecialchars((string)$value).'</strong><span>'.$label.'</span></div>';
 echo '</div><p class="performancenote">Correct results include exact scores. '.$s['resultOnly'].' earned 3 points for the result without the exact score.</p>';
 renderSeasonRace($s['season']??[]);renderYourTable($s['table']??null);
 $sim=$s['sim'];echo '<section class="performancepanel"><h3>Beat SIM1</h3>';
 if(!$sim['compared'])echo '<p>No completed matches with both your prediction and SIM1 predictions yet.</p>';
 else {echo '<div class="simheadline"><strong>'.round(100*$sim['wins']/$sim['compared']).'%</strong><span>beat the SIM1 average</span></div><p>'.$sim['wins'].' wins · '.$sim['ties'].' ties · '.$sim['losses'].' losses across '.$sim['compared'].' matches.</p>';}
 echo '<p class="performancenote">Your points versus the average points earned by SIM1 bots on each same match. Only matches with both predictions count.</p></section>';
 echo '<section class="performancepanel"><h3>Monthly progress</h3><div class="performancemonths">';
 foreach($s['monthly'] as $m){$acc=round(100*$m['correct']/$m['played']);$share=round(100*$m['points']/($m['played']*5));echo '<div class="performancemonth"><div><strong>'.htmlspecialchars($m['label']).'</strong><b>'.$m['points'].' pts</b></div><div class="performancebar" role="img" aria-label="'.$m['points'].' of '.($m['played']*5).' possible points"><span style="width:'.$share.'%"></span></div><small>'.$m['played'].' matches · '.$m['exact'].' exact · '.$acc.'% correct results · '.number_format($m['points']/$m['played'],1).' pts per match</small></div>';}
 echo '</div><p class="performancenote">Bars show the share of possible points earned. Points per match helps compare months with different numbers of games.</p></section>';
}
