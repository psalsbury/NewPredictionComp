<?php
declare(strict_types=1);
// Player awards, worked out by bin/awards.py (player_awards table). Display helpers only.
require_once __DIR__.'/bot-name.php';
function pcAwardsTable(PDO $db):bool{static $has=null;return $has??=(bool)$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='player_awards'")->fetchColumn();}
function pcAwardsFor(PDO $db,int $userId,int $limit=30,bool $all=false):array{
 if($userId<1||!pcAwardsTable($db))return [];
 $q=$db->prepare('SELECT award,period,label,detail,fixture_id FROM player_awards WHERE user_id=? ORDER BY awarded_at DESC,period DESC LIMIT '.($all?(int)$limit:(int)$limit*6));$q->execute([$userId]);
 $rows=$q->fetchAll(PDO::FETCH_ASSOC);return $all?$rows:array_slice(pcAwardsCondensed($rows),0,$limit);
}
// Short lists show only the hardest bot level a player beat each gameweek, or just Top of the Bots if they beat them all. /awards shows every one.
function pcAwardsCondensed(array $rows):array{
 $best=[];$key=fn($a)=>$a['period'].'|'.($a['display_name']??'');
 foreach($rows as $a){if($a['award']==='top_week')$best[$key($a)]=0;elseif(preg_match('/^beat_sim(\d)$/',$a['award'],$m))$best[$key($a)]=min($best[$key($a)]??9,(int)$m[1]);}
 return array_values(array_filter($rows,fn($a)=>!str_starts_with($a['award'],'beat_sim')||$a['award']==='beat_sim'.$best[$key($a)]));
}
// Awards for a recap period: $period like 'gw:2026-9' or 'month:2026-10'; listed players only. Joker jackpots
// and lone wolves are keyed by fixture, so pass the period's fixture ids to include them.
function pcAwardsForPeriod(PDO $db,string $period,array $fixtureIds=[]):array{
 if(!pcAwardsTable($db))return [];
 $ids=implode(',',array_map('intval',$fixtureIds))?:'0';
 $q=$db->prepare("SELECT a.award,a.period,a.label,a.detail,a.fixture_id,u.display_name FROM player_awards a JOIN users u ON u.id=a.user_id
  WHERE (a.period=? OR (a.award IN ('joker_hit','lone_wolf') AND a.fixture_id IN ($ids))) AND ".pc_listed_sql()." ORDER BY a.award,u.display_name");
 $q->execute([$period]);return pcAwardsCondensed($q->fetchAll(PDO::FETCH_ASSOC));
}
// The same award won by several players becomes one badge: "Sam, Jo, Alex and 12 others".
function pcAwardsGrouped(array $awards):array{
 $by=[];foreach($awards as $a)$by[$a['award'].'|'.$a['label']][]=$a;
 return array_values(array_map(function(array $g){$names=[];foreach($g as $a)$names[$a['display_name']]=($names[$a['display_name']]??0)+1;
  return ['display_name'=>pcNames(array_map(fn($n,$c)=>$n.($c>1?' ×'.$c:''),array_map('strval',array_keys($names)),$names)),'detail'=>count($g)===1?$g[0]['detail']:count($names).' players']+$g[0];},$by));
}
// One small label per award: "×2" for repeats, or the winner's name in a recap. The full detail is on /awards.
function pcAwardBadge(array $a,bool $withName=false,int $times=1):string{
 $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
 return '<li class="awardbadge award-'.$e($a['award']).'" title="'.$e($a['detail']).'"><b>'.pcAwardArt($a['award'],22).$e($a['label']).($times>1?' <i>×'.$times.'</i>':'').'</b>'.($withName?'<small>'.$e($a['display_name']).'</small>':'').'</li>';
}
function pcAwardsHtml(array $awards,string $title='Your awards',string $empty=''):string{
 if(!$awards&&$empty==='')return '';
 $n=array_count_values(array_column($awards,'award'));$first=[];foreach($awards as $a)$first[$a['award']]??=$a;
 return '<section class="awardsbox"><h3>'.htmlspecialchars($title).' <a href="/awards">See all →</a></h3>'.($awards?'<ul class="awardlist">'.implode('',array_map(fn($a)=>pcAwardBadge($a,false,$n[$a['award']]),$first)).'</ul>':'<p class="awardsempty">'.htmlspecialchars($empty).'</p>').'</section>';
}
// Every award there is, in the order the awards page shows them: key => [icon, name, a few words, group, how to win it].
function pcAwardCatalogue():array{return [
 'top_week'=>['','Gameweek No. 1','Beat every bot in a gameweek','bots','Score more points than every single bot in a gameweek.'],
 'top_month'=>['','Monthly No. 1','Beat every bot in a month','bots','Score more points than every single bot in a calendar month.'],
 'top_season'=>['','Season No. 1','Beat every bot all season','bots','Score more points than every single bot over the whole season.'],
 'beat_sim5'=>['','Beat the Random bots','Easiest','levels','Outscore every Random bot in a gameweek.'],
 'beat_sim4'=>['','Beat the Basic bots','Easy','levels','Outscore every Basic bot in a gameweek.'],
 'beat_sim3'=>['','Beat the Standard bots','Medium','levels','Outscore every Standard bot in a gameweek.'],
 'beat_sim2'=>['','Beat the Strong bots','Hard','levels','Outscore every Strong bot in a gameweek.'],
 'beat_sim1'=>['','Beat the Expert bots','Hardest','levels','Outscore every Expert bot in a gameweek.'],
 'gw_winner'=>['🥇','Gameweek winner','Top player of the week','players','Score the most points of any player in a gameweek.'],
 'hat_trick'=>['🔥','Hat-trick','3 exact scores in a week','players','Get three or more exact scores in one gameweek.'],
 'perfect'=>['💯','Perfect week','Every result right','players','Get every result right in a gameweek (at least 8 matches).'],
 'joker_hit'=>['🃏','Joker jackpot','Exact score on your joker','players','Get the exact score on your joker match.'],
 'lone_wolf'=>['🐺','Lone wolf','Exact score nobody else picked','players','Be the only one on the whole site, bots included, to pick the exact score.'],
 'sim1_slayer'=>['🤖','Bot slayer','Beat the Expert bots 3 weeks running','players','Beat the average Expert bot three gameweeks running.'],
 'month_best'=>['🏆','Player of the month','Top player of the month','players','Score the most points of any real player in a month (at least 5 picks). Bots are not included.'],
 'month_shot'=>['🎯','Exact score of the month','The boldest correct score','players','Call the most unlikely exact score of the month.'],
];}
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
function pcSimLevelIcon(int $level,int $size=112,bool $beaten=true):string{
 [$fill,$edge]=[1=>['#d95926','#ffb08c'],2=>['#9085e9','#d3cdff'],3=>['#3987e5','#a9cdf8'],4=>['#199e70','#8fe0c3'],5=>['#71879a','#c6d2dc']][$level]??['#71879a','#c6d2dc'];
 $s='<svg class="simlevel" viewBox="0 0 120 120" width="'.$size.'" height="'.$size.'" aria-hidden="true" focusable="false"><path d="M60 4 108 30v60L60 116 12 90V30z" fill="'.$fill.'" stroke="'.$edge.'" stroke-width="5" stroke-linejoin="round"/>';
 $up=$size>=60?0:10; // the small version has no ribbon, so the face sits in the middle
 $s.='<g transform="translate(0 '.$up.')"><path d="M60 32l-7-10" stroke="#f5f8fa" stroke-width="4" stroke-linecap="round"/><circle cx="51" cy="19" r="4.5" fill="#f4c542"/><rect x="30" y="46" width="8" height="16" rx="4" fill="#0c1520"/><rect x="82" y="46" width="8" height="16" rx="4" fill="#0c1520"/><rect x="36" y="32" width="48" height="44" rx="11" fill="#eef3f7"/>'
  .($beaten?'<path d="M45 44l9 9m0-9l-9 9M66 44l9 9m0-9l-9 9" stroke="#0c1520" stroke-width="4" stroke-linecap="round"/><path d="M50 67q10-8 20 0" fill="none" stroke="#0c1520" stroke-width="4" stroke-linecap="round"/></g>'
  :'<circle cx="50" cy="48" r="5" fill="#0c1520"/><circle cx="70" cy="48" r="5" fill="#0c1520"/><path d="M48 60q12 12 24 0" fill="none" stroke="#0c1520" stroke-width="4" stroke-linecap="round"/></g>');
 if($size>=60)$s.='<path d="M10 80h100l-7 12 7 12H10l7-12z" fill="#0c1520"/><text x="60" y="99" text-anchor="middle" font-family="Barlow Condensed,Arial Narrow,sans-serif" font-weight="700" font-size="19" letter-spacing=".5" fill="#fff">'.strtoupper(pcBotLevelWord($level)).'</text>';
 return $s.'</svg>';
}
// Drawn artwork for the bot awards; '' for awards that use an emoji.
function pcAwardArt(string $award,int $size=112):string{return str_starts_with($award,'top_')?pcTopBotsIcon($award,$size):(str_starts_with($award,'beat_sim')?pcSimLevelIcon((int)substr($award,8),$size):'');}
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
