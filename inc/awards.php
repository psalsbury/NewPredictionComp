<?php
declare(strict_types=1);
// Player awards, worked out by bin/awards.py (player_awards table). Display helpers only.
function pcAwardsTable(PDO $db):bool{static $has=null;return $has??=(bool)$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='player_awards'")->fetchColumn();}
function pcAwardsFor(PDO $db,int $userId,int $limit=30):array{
 if($userId<1||!pcAwardsTable($db))return [];
 $q=$db->prepare('SELECT award,period,label,detail,fixture_id FROM player_awards WHERE user_id=? ORDER BY awarded_at DESC,period DESC LIMIT '.(int)$limit);$q->execute([$userId]);
 return $q->fetchAll(PDO::FETCH_ASSOC);
}
// Awards for a recap period: $period like 'gw:2026-9' or 'month:2026-10'; listed players only. Joker jackpots
// are keyed by fixture, so pass the period's fixture ids to include them.
function pcAwardsForPeriod(PDO $db,string $period,array $fixtureIds=[]):array{
 if(!pcAwardsTable($db))return [];
 $ids=implode(',',array_map('intval',$fixtureIds))?:'0';
 $q=$db->prepare("SELECT a.award,a.label,a.detail,a.fixture_id,u.display_name FROM player_awards a JOIN users u ON u.id=a.user_id
  WHERE (a.period=? OR (a.award='joker_hit' AND a.fixture_id IN ($ids))) AND ".pc_listed_sql()." ORDER BY a.award,u.display_name");
 $q->execute([$period]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function pcAwardBadge(array $a,bool $withName=false):string{
 $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
 return '<li class="awardbadge award-'.$e($a['award']).'" title="'.$e($a['detail']).'"><b>'.(str_starts_with($a['award'],'top_')?pcTopBotsIcon($a['award'],22):'').$e($a['label']).'</b><small>'.($withName?$e($a['display_name']).' · ':'').$e($a['detail']).'</small></li>';
}
function pcAwardsHtml(array $awards,string $title='Your awards',string $empty=''):string{
 if(!$awards)return $empty===''?'':'<section class="awardsbox"><h3>'.htmlspecialchars($title).' <a href="/awards">See all awards →</a></h3><p class="awardsempty">'.htmlspecialchars($empty).'</p></section>';
 return '<section class="awardsbox"><h3>'.htmlspecialchars($title).' <a href="/awards">See all awards →</a></h3><ul class="awardlist">'.implode('',array_map('pcAwardBadge',$awards)).'</ul></section>';
}
// Every award there is, in the order the awards page shows them: key => [icon, name, how to win it, group].
function pcAwardCatalogue():array{return [
 'top_week'=>['','Gameweek No. 1','Score more points than every single bot in a gameweek.','bots'],
 'top_month'=>['','Monthly No. 1','Score more points than every single bot in a calendar month.','bots'],
 'top_season'=>['','Season No. 1','Score more points than every single bot over the whole season.','bots'],
 'gw_winner'=>['🥇','Gameweek winner','Score the most points of any player in a gameweek.','week'],
 'hat_trick'=>['🔥','Hat-trick','Get three or more exact scores in one gameweek.','week'],
 'perfect'=>['💯','Perfect week','Get every result right in a gameweek (at least 8 matches).','week'],
 'joker_hit'=>['🃏','Joker jackpot','Get the exact score on your joker match.','week'],
 'sim1_slayer'=>['🤖','SIM1 slayer','Beat the average SIM1 bot three gameweeks running.','week'],
 'month_best'=>['🏆','Player of the month','Score the most points of any player in a month (at least 5 picks).','month'],
 'month_shot'=>['🎯','Exact score of the month','Call the most unlikely exact score of the month.','month'],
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
function pcAwardIcon(string $award,int $size=112):string{return str_starts_with($award,'top_')?pcTopBotsIcon($award,$size):'<span class="awardemoji" aria-hidden="true">'.(pcAwardCatalogue()[$award][0]??'🏅').'</span>';}
// How many listed players hold each award.
function pcAwardWinners(PDO $db):array{
 if(!pcAwardsTable($db))return [];
 return $db->query('SELECT a.award,COUNT(DISTINCT a.user_id) FROM player_awards a JOIN users u ON u.id=a.user_id WHERE '.pc_listed_sql().' GROUP BY a.award')->fetchAll(PDO::FETCH_KEY_PAIR);
}
// The race so far for the three Top of the Bots awards: ['top_week'=>['label'=>..,'bot'=>points,'me'=>?points],...].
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
  $q=$db->prepare("SELECT p.user_id,COALESCE(u.is_bot,0) bot,SUM(COALESCE(p.points,0)) pts FROM predictions p JOIN users u ON u.id=p.user_id JOIN fixtures f ON f.id=p.fixture_id LEFT JOIN fixture_gameweeks g ON g.fixture_id=f.id WHERE $final AND $where AND (u.is_bot=1 OR u.id=?) GROUP BY p.user_id");
  $q->execute([...$args,$uid]);$bot=null;$me=null;
  foreach($q as $r){if((int)$r['bot'])$bot=max($bot??0,(int)$r['pts']);else $me=(int)$r['pts'];}
  if($bot!==null)$out[$k]=['label'=>$label,'bot'=>$bot,'me'=>$me];
 }
 return $out;
}
