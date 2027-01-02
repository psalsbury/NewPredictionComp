<?php
declare(strict_types=1);
// Player awards, worked out by bin/awards.py (player_awards table). Display helpers only.
require_once __DIR__.'/bot-name.php';
function pcAwardsTable(PDO $db):bool{static $has=null;return $has??=(bool)$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='player_awards'")->fetchColumn();}
function pcAwardsFor(PDO $db,int $userId,int $limit=30,bool $all=false):array{
 if($userId<1||!pcAwardsTable($db))return [];
 $q=$db->prepare('SELECT award,period,label,detail,fixture_id FROM player_awards WHERE user_id=? ORDER BY awarded_at DESC,period DESC LIMIT '.($all?(int)$limit:(int)$limit*6));$q->execute([$userId]);
 $rows=$q->fetchAll(PDO::FETCH_ASSOC);return $all?$rows:array_slice(pcAwardsCondensed(array_filter($rows,fn($a)=>!in_array($a['award'],PC_FIRST_AWARDS,true))),0,$limit);
}
// Short lists show only the hardest bot level a player beat each gameweek, or just Top of the Bots if they beat them all. /awards shows every one.
function pcAwardsCondensed(array $rows):array{
 $best=[];$key=fn($a)=>$a['period'].'|'.($a['display_name']??'');
 foreach($rows as $a){if($a['award']==='top_week')$best[$key($a)]=0;elseif(preg_match('/^beat_sim(\d)$/',$a['award'],$m))$best[$key($a)]=min($best[$key($a)]??9,(int)$m[1]);}
 return array_values(array_filter($rows,fn($a)=>!str_starts_with($a['award'],'beat_sim')||$a['award']==='beat_sim'.$best[$key($a)]));
}
// Awards for a recap period: $period like 'gw:2026-9' or 'month:2026-10'; listed players only. Joker jackpots,
// lone wolves and shock results are keyed by fixture, so pass the period's fixture ids to include them.
function pcAwardsForPeriod(PDO $db,string $period,array $fixtureIds=[]):array{
 if(!pcAwardsTable($db))return [];
 $ids=implode(',',array_map('intval',$fixtureIds))?:'0';
 $q=$db->prepare("SELECT a.award,a.period,a.label,a.detail,a.fixture_id,u.display_name FROM player_awards a JOIN users u ON u.id=a.user_id
  WHERE (a.period=? OR (a.award IN ('joker_hit','lone_wolf','shock') AND a.fixture_id IN ($ids))) AND ".pc_listed_sql()." ORDER BY a.award,u.display_name");
 $q->execute([$period]);return pcAwardsCondensed(array_filter($q->fetchAll(PDO::FETCH_ASSOC),fn($a)=>!in_array($a['award'],PC_FIRST_AWARDS,true)));
}
// The same award won by several players becomes one badge: "Sam, Jo, Alex and 12 others".
function pcAwardsGrouped(array $awards):array{
 $by=[];foreach($awards as $a)$by[$a['award'].'|'.$a['label']][]=$a;
 return array_values(array_map(function(array $g){$names=[];foreach($g as $a)$names[$a['display_name']]=($names[$a['display_name']]??0)+1;
  return ['display_name'=>pcNames(array_map(fn($n,$c)=>$n.($c>1?' ×'.$c:''),array_map('strval',array_keys($names)),$names)),'detail'=>count($g)===1?$g[0]['detail']:count($names).' players']+$g[0];},$by));
}
// One tile per award, all the same size: picture, name, then who won it (or $note). Tapping it opens the award's
// description on top of the page (assets/award-pop.js), or on /awards without JavaScript.
function pcAwardBadge(array $a,string $note=''):string{
 $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$k=(string)$a['award'];
 return '<li><a class="awardbadge" href="/awards?award='.$e($k).'" data-award-pop="'.$e($k).'" aria-haspopup="dialog">'.pcAwardIcon($k,40).'<b>'.$e(pcAwardCatalogue()[$k][1]??$a['label']).'</b>'.($note!==''?'<small>'.$e($note).'</small>':'').'</a></li>';
}
// The pop-up with the full story of one award. $won, $winners, $race and $progress come from the helpers below.
function pcAwardPopup(string $k,array $won,array $winners,array $race,array $progress,string $player):string{
 $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
 [,$name,,$group,$how]=pcAwardCatalogue()[$k];$mine=$won[$k]??[];$n=count($mine);$holders=(int)($winners[$k]??0);
 $h='<dialog id="award-'.$k.'" class="awardpop'.($group==='bots'?' botspop':'').'" aria-labelledby="award-'.$k.'-name"><div class="award"><button type="button" class="awardclose" aria-label="Close">×</button><div class="awardart">'.pcAwardIcon($k).'</div><h2 id="award-'.$k.'-name">'.$e($name).'</h2><p>'.$e($how).'</p>';
 if(isset($race[$k])){$r=$race[$k];$h.='<p class="awardrace">'.$e($r['label']).': '.($r['me']!==null?'you <b>'.$r['me'].'</b>, ':'').$e($r['who']).' <b>'.$r['bot'].'</b></p>';}
 if(!$n&&isset($progress[$k]))$h.='<p class="awardrace">You: <b>'.min($progress[$k][0],$progress[$k][1]).'</b> of '.$progress[$k][1].'</p>';
 if($n){$h.='<h3>You won it</h3><ul>';foreach($mine as $a)$h.='<li>'.$e($a['detail']).'</li>';$h.='</ul>';}
 $h.='<p class="awardholders">'.($holders?'Won by '.$holders.' player'.($holders===1?'':'s'):'Nobody has won this yet').'<br>'.($k==='cup_winner'?'FA Cup ties only':'Premier League matches only').'</p>';
 if($n)$h.='<button type="button" class="sharecardbtn" data-card="award" data-player="'.$e($player).'" data-award="'.$e($group==='bots'?'Top of the Bots: '.$name:$name).'" data-detail="'.$e($mine[0]['detail']).'" data-how="'.$e($how).'">Share</button>';
 return $h.'</div></dialog>';
}
// Every award there is, in the order the awards page shows them: key => [icon, name, a few words, group, how to win it].
function pcAwardCatalogue():array{return [
 'top_week'=>['','Gameweek No. 1','Beat every bot in a gameweek','bots','Score more points than every single bot in a gameweek.'],
 'top_month'=>['','Monthly No. 1','Beat every bot in a month','bots','Score more points than every single bot in a calendar month.'],
 'top_season'=>['','Season No. 1','Beat every bot all season','bots','Score more points than every single bot over the whole season.'],
 'beat_sim5'=>['','Beat the Random bots','In a gameweek','easy','Outscore every Random bot in a gameweek.'],
 'beat_sim4'=>['','Beat the Basic bots','In a gameweek','easy','Outscore every Basic bot in a gameweek.'],
 'first_exact'=>['⚽','Bullseye','Your first exact score','easy','Get an exact score for the first time.'],
 'five_right'=>['🖐️','High five','5 right results in a gameweek','easy','Get five or more results right in one gameweek.'],
 'six_right'=>['🎲','Super six','6 right results in a gameweek','easy','Get six or more results right in one gameweek.'],
 'double_top'=>['✌️','Double top','2 exact scores in a gameweek','easy','Get two or more exact scores in one gameweek.'],
 'full_set'=>['🧩','Full set','Home win, draw and away win','easy','Get a home win, a draw and an away win right in one gameweek.'],
 'joker_right'=>['😄','Joker joy','Right result on your joker','easy','Get the result right on your joker match.'],
 'streak_5'=>['📈','On a run','Play 5 gameweeks in a row','easy','Make at least one prediction in five gameweeks in a row.'],
 'beat_sim3'=>['','Beat the Standard bots','In a gameweek','medium','Outscore every Standard bot in a gameweek.'],
 'bots_5'=>['','Bot basher','Beat the bots in 5 gameweeks','medium','Outscore all the bots at any one level, in 5 different gameweeks. They don’t have to be in a row.'],
 'gw_winner'=>['🥇','Gameweek winner','Top player of the week','medium','Score the most points of any player in a gameweek.'],
 'hat_trick'=>['🔥','Hat-trick','3 exact scores in a gameweek','medium','Get three or more exact scores in one gameweek.'],
 'joker_hit'=>['🃏','Joker jackpot','Exact score on your joker','medium','Get the exact score on your joker match.'],
 'streak_10'=>['🗓️','Never miss','Play 10 gameweeks in a row','medium','Make at least one prediction in ten gameweeks in a row.'],
 'shock'=>['😲','Shock caller','Right about a surprise result','medium','Get a result right that had a 1 in 4 chance or less.'],
 'exact_10'=>['🔟','Perfect ten','10 exact scores','medium','Get 10 exact scores in total.'],
 'regular'=>['📅','Regular','Pick every match for 5 gameweeks','medium','Predict every match in 5 different gameweeks. They don’t have to be in a row.'],
 'beat_sim2'=>['','Beat the Strong bots','In a gameweek','hard','Outscore every Strong bot in a gameweek.'],
 'beat_sim1'=>['','Beat the Expert bots','In a gameweek','hard','Outscore every Expert bot in a gameweek.'],
 'bots_10'=>['','Bot master','Beat the bots in 10 gameweeks','hard','Outscore all the bots at any one level, in 10 different gameweeks. They don’t have to be in a row.'],
 'sim1_slayer'=>['🤖','Bot slayer','Beat the Expert bots 3 weeks running','hard','Beat the average Expert bot three gameweeks running.'],
 'lms_winner'=>['🧍','Last one standing','Win Last Man Standing','hard','Be the last player left in a game of Last Man Standing, against everyone playing. Shared if the last ones go out together.'],
 'cup_winner'=>['🏆','FA Cup winner','Top the FA Cup table','hard','Finish top of the FA Cup table among real players, once the final has been played. Level on points goes to most exact scores; still level shares it. Bots are not included.'],
 'lone_wolf'=>['🐺','Lone wolf','Exact score nobody else picked','hard','Be the only one on the whole site, bots included, to pick the exact score.'],
 'perfect'=>['💯','Perfect week','Every result right','hard','Get every result right in a gameweek (at least 8 matches).'],
 'month_best'=>['🏆','Player of the month','Top player of the month','hard','Score the most points of any real player in a month (at least 5 picks). Bots are not included.'],
 'month_shot'=>['🎯','Exact score of the month','The boldest correct score','hard','Call the most unlikely exact score of the month.'],
];}
// Easy awards given once; the awards page shows them, recaps and other players' short lists leave them out.
const PC_FIRST_AWARDS=['first_exact','five_right','six_right','double_top','full_set','joker_right','streak_5'];
// How far a player is towards the awards that count up: key => [so far, needed].
function pcAwardProgress(PDO $db,int $uid,array $won):array{
 if($uid<1)return [];
 $weeks=[];foreach(['beat_sim1','beat_sim2','beat_sim3','beat_sim4','beat_sim5'] as $k)foreach($won[$k]??[] as $a)$weeks[$a['period']]=1;
 $final="f.status IN ('FT','AET','PEN') AND f.home_score IS NOT NULL";
 $q=$db->prepare("SELECT COUNT(*) FROM predictions p JOIN fixtures f ON f.id=p.fixture_id WHERE p.user_id=? AND $final AND p.home_score=f.home_score AND p.away_score=f.away_score");$q->execute([$uid]);$exact=(int)$q->fetchColumn();
 $q=$db->prepare("SELECT COUNT(*) FROM (SELECT 1 FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id LEFT JOIN predictions p ON p.fixture_id=f.id AND p.user_id=? GROUP BY g.season,g.gameweek HAVING SUM($final)>=8 AND SUM($final)=SUM($final AND p.user_id IS NOT NULL) AND SUM(NOT($final) AND f.status NOT IN ('PST','CANC','ABD'))=0)");$q->execute([$uid]);$full=(int)$q->fetchColumn();
 return ['bots_5'=>[count($weeks),5],'bots_10'=>[count($weeks),10],'exact_10'=>[$exact,10],'regular'=>[$full,5]];
}
// Top of the Bots artwork: a robot DJ on a record. Black vinyl = gameweek, silver disc = month, gold disc = season.
function pcTopBotsIcon(string $award,int $size=112):string{
 [$disc,$groove,$edge]=['top_week'=>['#17131f','#3a3150','#ff4f9a'],'top_month'=>['#c3ced8','#8f9dab','#f4f8fb'],'top_season'=>['#e8b72f','#b18312','#ffe28a']][$award]??['#17131f','#3a3150','#ff4f9a'];
 $s='<svg class="topbots" viewBox="0 0 120 120" width="'.$size.'" height="'.$size.'" aria-hidden="true" focusable="false">';
 $s.='<circle cx="60" cy="60" r="58" fill="'.$disc.'" stroke="'.$edge.'" stroke-width="3"/>';
 foreach([52,47,42] as $r)$s.='<circle cx="60" cy="60" r="'.$r.'" fill="none" stroke="'.$groove.'" stroke-width="1.6"/>';
 // 1970s stripes round the label
 foreach([[37,'#e8413c'],[33.5,'#f58a2c'],[30,'#ffd23f'],[26.5,'#35c4c9']] as [$r,$c])$s.='<circle cx="60" cy="60" r="'.$r.'" fill="'.$c.'"/>';
 $s.='<circle cx="60" cy="60" r="23.5" fill="#2a1650"/>';
 // robot: aerial, headphones, face, eyes, equaliser mouth
 $s.='<path d="M60 44v-8" stroke="#f5f8fa" stroke-width="3" stroke-linecap="round"/><circle cx="60" cy="34" r="3.6" fill="#ff4f9a"/>'
  .'<path d="M41 60a19 19 0 0 1 38 0" fill="none" stroke="#ff4f9a" stroke-width="4"/>'
  .'<rect x="44" y="44" width="32" height="30" rx="8" fill="#dfe8ee"/><rect x="37" y="53" width="8" height="15" rx="4" fill="#ff4f9a"/><rect x="75" y="53" width="8" height="15" rx="4" fill="#ff4f9a"/>'
  .'<circle cx="53" cy="55" r="4.4" fill="#2a1650"/><circle cx="67" cy="55" r="4.4" fill="#2a1650"/><circle cx="54.4" cy="53.6" r="1.4" fill="#fff"/><circle cx="68.4" cy="53.6" r="1.4" fill="#fff"/>'
  .'<path d="M51 70v-4M55.5 70v-7M60 70v-5M64.5 70v-8M69 70v-4" stroke="#e8413c" stroke-width="2.6" stroke-linecap="round"/>';
 if($size>=60)$s.='<path d="M14 84h92l-7 11 7 11H14l7-11z" fill="#ff4f9a"/><text x="60" y="101" text-anchor="middle" font-family="Barlow Condensed,Arial Narrow,sans-serif" font-weight="700" font-size="17" letter-spacing=".6" fill="#fff">'.(['top_week'=>'NUMBER 1','top_month'=>'SILVER DISC','top_season'=>'GOLD DISC'][$award]??'').'</text>';
 return $s.'</svg>';
}
// Bot level artwork: a beaten robot (crossed-out eyes; a smiling one with $beaten=false) on a badge, one colour per level.
// Levels 50 and 100 are the silver and gold badges for beating the bots in 5 and 10 gameweeks.
function pcSimLevelIcon(int $level,int $size=112,bool $beaten=true):string{
 [$fill,$edge]=[1=>['#d95926','#ffb08c'],2=>['#9085e9','#d3cdff'],3=>['#3987e5','#a9cdf8'],4=>['#199e70','#8fe0c3'],5=>['#71879a','#c6d2dc'],50=>['#a9b8c4','#f4f8fb'],100=>['#d9a520','#ffe9a3']][$level]??['#71879a','#c6d2dc'];
 $s='<svg class="simlevel" viewBox="0 0 120 120" width="'.$size.'" height="'.$size.'" aria-hidden="true" focusable="false"><path d="M60 4 108 30v60L60 116 12 90V30z" fill="'.$fill.'" stroke="'.$edge.'" stroke-width="5" stroke-linejoin="round"/>';
 $up=$size>=60?0:10; // the small version has no ribbon, so the face sits in the middle
 $s.='<g transform="translate(0 '.$up.')"><path d="M60 32l-7-10" stroke="#f5f8fa" stroke-width="4" stroke-linecap="round"/><circle cx="51" cy="19" r="4.5" fill="#f4c542"/><rect x="30" y="46" width="8" height="16" rx="4" fill="#0c1520"/><rect x="82" y="46" width="8" height="16" rx="4" fill="#0c1520"/><rect x="36" y="32" width="48" height="44" rx="11" fill="#eef3f7"/>'
  .($beaten?'<path d="M45 44l9 9m0-9l-9 9M66 44l9 9m0-9l-9 9" stroke="#0c1520" stroke-width="4" stroke-linecap="round"/><path d="M50 67q10-8 20 0" fill="none" stroke="#0c1520" stroke-width="4" stroke-linecap="round"/></g>'
  :'<circle cx="50" cy="48" r="5" fill="#0c1520"/><circle cx="70" cy="48" r="5" fill="#0c1520"/><path d="M48 60q12 12 24 0" fill="none" stroke="#0c1520" stroke-width="4" stroke-linecap="round"/></g>');
 if($size>=60)$s.='<path d="M10 80h100l-7 12 7 12H10l7-12z" fill="#0c1520"/><text x="60" y="99" text-anchor="middle" font-family="Barlow Condensed,Arial Narrow,sans-serif" font-weight="700" font-size="19" letter-spacing=".5" fill="#fff">'.([50=>'5 WEEKS',100=>'10 WEEKS'][$level]??strtoupper(pcBotLevelWord($level))).'</text>';
 return $s.'</svg>';
}
// Drawn artwork for the bot awards; '' for awards that use an emoji.
function pcAwardArt(string $award,int $size=112):string{return str_starts_with($award,'top_')?pcTopBotsIcon($award,$size):(str_starts_with($award,'beat_sim')?pcSimLevelIcon((int)substr($award,8),$size):(str_starts_with($award,'bots_')?pcSimLevelIcon(10*(int)substr($award,5),$size):''));}
function pcAwardIcon(string $award,int $size=112):string{return pcAwardArt($award,$size)?:'<span class="awardemoji" aria-hidden="true">'.(pcAwardCatalogue()[$award][0]??'🏅').'</span>';}
// How many listed players hold each award.
function pcAwardWinners(PDO $db):array{
 if(!pcAwardsTable($db))return [];
 return $db->query('SELECT a.award,COUNT(DISTINCT a.user_id) FROM player_awards a JOIN users u ON u.id=a.user_id WHERE '.pc_listed_sql().' GROUP BY a.award')->fetchAll(PDO::FETCH_KEY_PAIR);
}
// The race so far for the bot awards: ['top_week'=>['label'=>..,'who'=>'top bot','bot'=>points,'me'=>?points],...].
function pcTopBotsRace(PDO $db,int $uid):array{
 $final="f.status IN ('FT','AET','PEN') AND f.home_score IS NOT NULL";
 $gw=$db->query("SELECT g.season,g.gameweek FROM fixtures f JOIN fixture_gameweeks g ON g.fixture_id=f.id WHERE $final ORDER BY julianday(f.kickoff_utc) DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
 if(!$gw)return [];
 $tz=new DateTimeZone('Europe/London');$start=new DateTimeImmutable('first day of this month 00:00',$tz);
 $scopes=['top_week'=>['Gameweek '.$gw['gameweek'],'g.season=? AND g.gameweek=?',[$gw['season'],$gw['gameweek']]],
  'top_month'=>[$start->format('F').' so far','julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?)',[$start->format('c'),$start->modify('+1 month')->format('c')]],
  'top_season'=>['Season so far','g.season=?',[$gw['season']]]];
 $out=[];
 foreach($scopes as $k=>[$label,$where,$args]){
  $q=$db->prepare("SELECT p.user_id,COALESCE(u.is_bot,0) bot,COALESCE(u.bot_grade,5) grade,SUM(COALESCE(p.points,0)) pts FROM predictions p JOIN users u ON u.id=p.user_id JOIN fixtures f ON f.id=p.fixture_id LEFT JOIN fixture_gameweeks g ON g.fixture_id=f.id WHERE $final AND $where AND (u.is_bot=1 OR u.id=?) GROUP BY p.user_id");
  $q->execute([...$args,$uid]);$bot=null;$me=null;$levels=[];
  foreach($q as $r){if((int)$r['bot']){$bot=max($bot??0,(int)$r['pts']);$g=(int)$r['grade'];$levels[$g]=max($levels[$g]??0,(int)$r['pts']);}else $me=(int)$r['pts'];}
  if($bot!==null)$out[$k]=['label'=>$label,'who'=>'top bot','bot'=>$bot,'me'=>$me];
  if($k==='top_week')foreach($levels as $g=>$pts)$out['beat_sim'.$g]=['label'=>$label,'who'=>'best '.pcBotLabel((int)$g),'bot'=>$pts,'me'=>$me];
 }
 return $out;
}

// Only the awards won in the period a table is showing: a gameweek, a month, or the whole season ($period as in player_results).
function pcAwardsInPeriod(PDO $db,array $rows,string $period,int $year,DateTimeImmutable $start,DateTimeImmutable $end):array{
 if($period==='season')return array_slice($rows,0,12);
 $utc=new DateTimeZone('UTC');$from=$start->setTimezone($utc)->format('Y-m-d H:i:s');$to=$end->setTimezone($utc)->format('Y-m-d H:i:s');
 $periods=[];$fixtures=[];
 if(preg_match('/^gw(\d{1,2})$/',$period,$m)){
  $periods['gw:'.$year.'-'.(int)$m[1]]=1;
  $q=$db->prepare('SELECT fixture_id FROM fixture_gameweeks WHERE season=? AND gameweek=?');$q->execute([$year,(int)$m[1]]);
  foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id)$fixtures[(int)$id]=1;
 }else{
  $periods['month:'.$period]=1;
  $q=$db->prepare("SELECT f.id FROM fixtures f WHERE julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?)");$q->execute([$from,$to]);
  foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id)$fixtures[(int)$id]=1;
  // a gameweek's awards belong to the month it finished in
  $q=$db->prepare("SELECT g.gameweek,MAX(f.kickoff_utc) FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id WHERE g.season=? AND COALESCE(f.status,'')<>'SIM' GROUP BY g.gameweek");$q->execute([$year]);
  foreach($q->fetchAll(PDO::FETCH_NUM) as [$gw,$last])if(strtotime($last.' UTC')>=strtotime($from.' UTC')&&strtotime($last.' UTC')<strtotime($to.' UTC'))$periods['gw:'.$year.'-'.(int)$gw]=1;
 }
 return array_slice(array_values(array_filter($rows,fn($a)=>isset($periods[$a['period']])||(!empty($a['fixture_id'])&&isset($fixtures[(int)$a['fixture_id']])))),0,12);
}
