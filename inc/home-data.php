<?php
declare(strict_types=1);
// Everything the homepage template needs: fixtures, picks, history, leaderboards.
// Browse complete official matchweeks, including rearranged fixtures.
$fixtureSeason=pcSeasonYear();
require_once PC_ROOT.'/inc/periods.php';
$fixtureWeeks=pc_gameweek_spans($db,$fixtureSeason);$weekNumbers=array_keys($fixtureWeeks);
$q=$db->prepare("SELECT g.gameweek FROM fixtures f JOIN fixture_gameweeks g ON g.fixture_id=f.id WHERE g.season=? AND julianday(f.kickoff_utc)>julianday('now') AND COALESCE(f.status,'NS') NOT IN ('FT','AET','PEN','CANC','ABD','SIM') ORDER BY julianday(f.kickoff_utc),f.id LIMIT 1");
$q->execute([$fixtureSeason]);$defaultWeek=(int)($q->fetchColumn()?:end($weekNumbers));
// Keep the current official gameweek on the home screen through the UK
// calendar day of its final fixture. Move to the next gameweek tomorrow,
// not immediately when the last match kicks off or finishes.
$todayUK=(new DateTimeImmutable('now',new DateTimeZone('Europe/London')))->format('Y-m-d');
$activeWeek=null;$ukDay=fn(int $t)=>(new DateTimeImmutable('@'.$t))->setTimezone(new DateTimeZone('Europe/London'))->format('Y-m-d');
foreach($fixtureWeeks as $weekNumber=>$span)if($ukDay($span['first'])<=$todayUK&&$ukDay($span['last'])>=$todayUK){$activeWeek=$weekNumber;break;}
// Between gameweeks, a moved match keeps its own gameweek on screen on the day it is played.
if($activeWeek===null){
 $q=$db->prepare("SELECT g.gameweek,f.kickoff_utc FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id WHERE g.season=? AND ABS(julianday(f.kickoff_utc)-julianday('now'))<2 AND COALESCE(f.status,'NS') NOT IN ('PST','CANC','ABD') ORDER BY julianday(f.kickoff_utc)");
 $q->execute([$fixtureSeason]);foreach($q as $r)if($ukDay((new DateTimeImmutable($r['kickoff_utc'],new DateTimeZone('UTC')))->getTimestamp())===$todayUK){$activeWeek=(int)$r['gameweek'];break;}
}
// But once every match in it has started, someone with no picks in it has nothing to do there: show them the next one.
if($activeWeek!==null&&$activeWeek!==$defaultWeek){
 $q=$db->prepare("SELECT SUM(julianday(f.kickoff_utc)>julianday('now') AND COALESCE(f.status,'NS') NOT IN ('PST','CANC','ABD','SUSP','TBD','FT','AET','PEN','SIM')) still_open,COUNT(p.fixture_id) picks FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id LEFT JOIN predictions p ON p.fixture_id=f.id AND p.user_id=? WHERE g.season=? AND g.gameweek=?");
 $q->execute([$uid,$fixtureSeason,$activeWeek]);$a=$q->fetch(PDO::FETCH_ASSOC);
 if((int)$a['still_open']>0||(int)$a['picks']>0)$defaultWeek=$activeWeek;
}
$selectedFixtureWeek=(int)($_GET['matchweek']??$defaultWeek);
$fixtureTarget=(int)($_GET['fixture']??0);
if($fixtureTarget>0){$q=$db->prepare('SELECT gameweek FROM fixture_gameweeks WHERE season=? AND fixture_id=?');$q->execute([$fixtureSeason,$fixtureTarget]);$selectedFixtureWeek=(int)($q->fetchColumn()?:$selectedFixtureWeek);}
if(!in_array($selectedFixtureWeek,$weekNumbers,true))$selectedFixtureWeek=$defaultWeek;
$weekIndex=array_search($selectedFixtureWeek,$weekNumbers,true);
$previousFixtureWeek=$weekIndex!==false&&$weekIndex>0?$weekNumbers[$weekIndex-1]:null;
$nextFixtureWeek=$weekIndex!==false&&isset($weekNumbers[$weekIndex+1])?$weekNumbers[$weekIndex+1]:null;
$q=$db->prepare('SELECT f.* FROM fixtures f JOIN fixture_gameweeks g ON g.fixture_id=f.id WHERE g.season=? AND g.gameweek=? ORDER BY julianday(f.kickoff_utc),f.id');
$q->execute([$fixtureSeason,$selectedFixtureWeek]);$fixtures=$q->fetchAll(PDO::FETCH_ASSOC);
$fixtureCount=count($fixtures);$fixturePage=0;
// Live scores for matches in progress (filled every minute by live_scores.py; display only).
$liveScores=[];
if($fixtures){try{$ids=implode(',',array_map(fn($f)=>(int)$f['id'],$fixtures));foreach($db->query("SELECT * FROM live_scores WHERE fixture_id IN ($ids)") as $r)$liveScores[(int)$r['fixture_id']]=$r;}catch(Throwable $e){$liveScores=[];}}
$fixtureWeekRange='';
if($fixtures){$first=(new DateTimeImmutable($fixtures[0]['kickoff_utc']))->setTimezone(new DateTimeZone('Europe/London'));$last=(new DateTimeImmutable($fixtures[count($fixtures)-1]['kickoff_utc']))->setTimezone(new DateTimeZone('Europe/London'));$fixtureWeekRange=$first->format('D j M').($first->format('Y-m-d')!==$last->format('Y-m-d')?' – '.$last->format('D j M'):'');}
// First-time visitors on a plain homepage see the next three open matches; the rest are one tap away.
// $dayExtra marks UK days whose matches are all hidden, so the template can hide the whole day without CSS :has().
$collapseFixtures=false;$fixtureExtra=[];$dayExtra=[];$openFixtureCount=0;
if($uid<1&&!$_GET){
 foreach($fixtures as $f){
  $isOpen=strtotime($f['kickoff_utc'])>time()&&!in_array($f['status'],['PST','CANC','ABD','SUSP','TBD'],true);
  $extra=!$isOpen||$openFixtureCount>=3;if($isOpen)$openFixtureCount++;$fixtureExtra[(int)$f['id']]=$extra;
  $day=(new DateTimeImmutable($f['kickoff_utc'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/London'))->format('Y-m-d');
  $dayExtra[$day]=($dayExtra[$day]??true)&&$extra;
 }
 $collapseFixtures=$openFixtureCount>3;if(!$collapseFixtures){$fixtureExtra=[];$dayExtra=[];}
}
// After signing in from an invite, land on the predictions with the league alongside (same as the other invite routes).
$afterSignIn='/?signed_in=1#predict';
if(!empty($_SESSION['pending_league_code'])){$q=$db->prepare('SELECT id FROM leagues WHERE code=?');$q->execute([(string)$_SESSION['pending_league_code']]);$pendingLeagueId=(int)$q->fetchColumn();$afterSignIn=$pendingLeagueId?'/?joined_league=1&league='.$pendingLeagueId.'#predict':'/leagues';}
$ps=$db->prepare('SELECT fixture_id,home_score,away_score FROM predictions WHERE user_id=?');$ps->execute([$uid]);$pred=[];foreach($ps as $p)$pred[$p['fixture_id']]=[$p['home_score'],$p['away_score']];
// Jokers (one per gameweek, double points): $jokers[fixture_id]=true; $jokerWeeks['season-gw'] for the picker.
$jokers=[];$jokerWeeks=[];$fixtureGw=[];
$jq=$db->prepare("SELECT p.fixture_id,g.season,g.gameweek,f.home,f.away,julianday(f.kickoff_utc)<=julianday('now') started FROM predictions p JOIN fixtures f ON f.id=p.fixture_id LEFT JOIN fixture_gameweeks g ON g.fixture_id=p.fixture_id WHERE p.user_id=? AND p.joker=1");$jq->execute([$uid]);
foreach($jq as $j){$jokers[(int)$j['fixture_id']]=true;if($j['season']!==null)$jokerWeeks[$j['season'].'-'.$j['gameweek']]=['fixture'=>(int)$j['fixture_id'],'started'=>(bool)$j['started'],'label'=>pcClubName($j['home'],$db).' v '.pcClubName($j['away'],$db)];}
require_once PC_ROOT.'/inc/pick-insights.php';$pickInsights=pcPickInsights($db,array_map(fn($f)=>(int)$f['id'],$fixtures),$uid);
if($fixtures){$gq=$db->query('SELECT fixture_id,season,gameweek FROM fixture_gameweeks WHERE fixture_id IN ('.implode(',',array_map(fn($f)=>(int)$f['id'],$fixtures)).')');foreach($gq as $g)$fixtureGw[(int)$g['fixture_id']]=$g['season'].'-'.$g['gameweek'];}
require PC_ROOT.'/player-nav.php';
require_once PC_ROOT.'/data-status.php';
require PC_ROOT.'/matchweek.php';
$matchweek=matchweekSummary($db,$pred,time(),['fixtures'=>$fixtures,'label'=>'Matchweek '.$selectedFixtureWeek.' · '.$fixtureSeason.'/'.substr((string)($fixtureSeason+1),2)]);
// My results screen: one Season / Month / Gameweek period drives all three tabs (?period=season|YYYY-MM|gwN).
$resultsPeriod=null;$historyScope='';$historyParams=[$uid];
if(($_GET['screen']??'')==='results'&&$uid>0){
 require_once PC_ROOT.'/inc/periods.php';
 $rpKey=is_string($_GET['period']??null)?$_GET['period']:'';
 // Old £1-a-match links used odds_period=season:Y / month:Y-m / week:Y:N.
 if($rpKey===''&&is_string($_GET['odds_period']??null)){$o=$_GET['odds_period'];$rpKey=preg_match('/^month:(\d{4}-\d{2})$/',$o,$m)?$m[1]:(preg_match('/^week:\d{4}:(\d+)$/',$o,$m)?'gw'.$m[1]:'season');}
 $resultsPeriod=pc_period($db,pcSeasonYear(),$rpKey);
 if($resultsPeriod&&$resultsPeriod['started']){
  // Remember Season / Month / Gameweek (the type, not which one) for the next plain /my-results visit.
  if(($_COOKIE['pc_results_view']??'')!==$resultsPeriod['kind']&&!headers_sent())setcookie('pc_results_view',$resultsPeriod['kind'],['expires'=>time()+31536000]+PC_COOKIE_OPTS);
 }else{
  // No period in the link: open the latest one of the last used type, or the latest gameweek.
  $rpKind=$_COOKIE['pc_results_view']??'gameweek';$resultsPeriod=null;
  if($rpKind==='month'){$rpMonths=pc_periods_of($db,pcSeasonYear(),'month');$resultsPeriod=$rpMonths?end($rpMonths):null;}
  elseif($rpKind!=='season')$resultsPeriod=pc_current_gameweek($db,pcSeasonYear());
  $resultsPeriod=$resultsPeriod?:pc_period($db,pcSeasonYear(),'season');
 }
 $utc=fn($d)=>$d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
 $resultsPeriod['start_utc']=$utc($resultsPeriod['start']);$resultsPeriod['end_utc']=$utc($resultsPeriod['end']);
 $historyScope=" AND julianday(f.kickoff_utc)>=julianday(?) AND julianday(f.kickoff_utc)<julianday(?)".pc_period_fixture_sql($resultsPeriod,'f');
 $historyParams=[$uid,$resultsPeriod['start_utc'],$resultsPeriod['end_utc']];
}
$historyStmt=$db->prepare("SELECT f.id fixture_id,f.round,f.kickoff_utc,f.home,f.away,f.home_score actual_home,f.away_score actual_away,f.status,p.home_score predicted_home,p.away_score predicted_away,COALESCE(p.points,0) points,p.joker
 FROM predictions p JOIN fixtures f ON f.id=p.fixture_id
 WHERE p.user_id=? AND julianday(f.kickoff_utc)<=julianday('now') AND COALESCE(f.status,'')<>'SIM'$historyScope
 ORDER BY f.kickoff_utc DESC LIMIT ".($resultsPeriod?400:100));
$historyStmt->execute($historyParams);$predictionHistory=$historyStmt->fetchAll(PDO::FETCH_ASSOC);
$ukNow=new DateTimeImmutable('now',new DateTimeZone('Europe/London'));
$seasonYear=pcSeasonYear();
$seasonStart=new DateTimeImmutable($seasonYear.'-08-01 00:00:00',new DateTimeZone('Europe/London'));
$seasonEnd=$seasonStart->modify('+10 months');
require PC_ROOT.'/performance.php';
$performance=$uid>0?personalPerformance($db,$uid,$seasonYear,$resultsPeriod):null;
$guestListed=true;
if($uid>0&&empty($user['email'])){$q=$db->prepare('SELECT COUNT(*) FROM users u WHERE u.id=? AND '.pc_listed_sql());$q->execute([$uid]);$guestListed=(bool)$q->fetchColumn();}
require_once PC_ROOT.'/inc/periods.php';
$leaderPeriodList=pc_periods($db,$seasonYear);
$leaderPeriods=[];foreach($leaderPeriodList as $k=>$pp)$leaderPeriods[$k]=[$pp['short'],$pp['start'],$pp['end']];
$currentLeagueMonth=$ukNow->format('Y-m');
if(!isset($leaderPeriods[$currentLeagueMonth])){
 $monthStart=$ukNow->modify('first day of this month')->setTime(0,0);
 $leaderPeriods[$currentLeagueMonth]=[$monthStart->format('M'),$monthStart,$monthStart->modify('+1 month')];
 $leaderPeriodList[$currentLeagueMonth]=['key'=>$currentLeagueMonth,'kind'=>'month','title'=>$monthStart->format('F Y'),'short'=>$monthStart->format('M'),'start'=>$monthStart,'end'=>$monthStart->modify('+1 month'),'season'=>$seasonYear,'gw'=>null,'range'=>'','started'=>true];
}
// League pages open on the latest gameweek; Month and Season are one tap away.
$leaderDefault=$currentLeagueMonth;
if(($_GET['screen']??'')==='leagues'&&($latestGw=pc_current_gameweek($db,$seasonYear)))$leaderDefault=$latestGw['key'];
$leaderPeriod=is_string($_GET['table']??null)?$_GET['table']:$leaderDefault;
if(!isset($leaderPeriodList[$leaderPeriod])||!$leaderPeriodList[$leaderPeriod]['started'])$leaderPeriod=$leaderDefault;
$leaderPeriodInfo=$leaderPeriodList[$leaderPeriod];
$leaderTitle=$leaderPeriodInfo['title'];$leaderStart=$leaderPeriodInfo['start'];$leaderEnd=$leaderPeriodInfo['end'];
$leaderFixtureSql=pc_period_fixture_sql($leaderPeriodInfo,'f');
$leagues=$db->prepare("SELECT l.id,l.name,l.code,l.owner_user_id,(SELECT COUNT(*) FROM league_members mc WHERE mc.league_id=l.id) member_count FROM leagues l JOIN league_members m ON m.league_id=l.id WHERE m.user_id=? ORDER BY l.created_at DESC");$leagues->execute([$uid]);$myLeagues=$leagues->fetchAll(PDO::FETCH_ASSOC);
$selectedLeagueId=(int)($_GET['league']??0);$selectedLeague=null;
foreach($myLeagues as $ml){if((int)$ml['id']===$selectedLeagueId){$selectedLeague=$ml;break;}}
if(!$selectedLeague)$selectedLeagueId=0;
$leaderScope=$selectedLeagueId?' WHERE u.id IN (SELECT user_id FROM league_members WHERE league_id='.(int)$selectedLeagueId.')':' WHERE ('.pc_listed_sql().' OR u.id='.$uid.')';
$leaderScopeQuery=$selectedLeagueId?'&league='.$selectedLeagueId:((($_GET['screen']??'')==='leagues')?'&global=1':'');
$leaderPageSize=20;
$leaderCount=(int)$db->query('SELECT COUNT(*) FROM users u'.$leaderScope)->fetchColumn();
$leaderPages=max(1,(int)ceil($leaderCount/$leaderPageSize));
$leaderPage=max(1,min($leaderPages,(int)($_GET['page']??1)));
$leaderOffset=($leaderPage-1)*$leaderPageSize;
$leaderSql="SELECT u.id,u.display_name,u.supported_club,CASE WHEN ".pc_listed_sql()." THEN 1 ELSE 0 END listed,CAST(COALESCE(u.is_bot,0) AS INTEGER) is_bot,CAST(COALESCE(u.bot_grade,5) AS INTEGER) bot_grade,COALESCE(t.pts,0) pts
 FROM users u LEFT JOIN ".pcTotalsSql($db,$leaderStart,$leaderEnd,$leaderFixtureSql)." t ON t.user_id=u.id
 ".$leaderScope." ORDER BY pts DESC,u.is_bot ASC,u.id LIMIT ".$leaderPageSize." OFFSET ".$leaderOffset;
// Locate the current player's page using the same ordering as the table.
$leaderFocusMe=$uid>0&&((($_GET['focus']??'')==='me')||((($_GET['screen']??'')==='leagues')&&!isset($_GET['page'])));
if($leaderFocusMe&&!$selectedLeagueId){
 $positionSql=preg_replace('/ LIMIT [0-9]+ OFFSET [0-9]+$/','',$leaderSql);
 $positionStmt=$db->prepare($positionSql);
 $positionStmt->execute();
 foreach($positionStmt->fetchAll(PDO::FETCH_ASSOC) as $index=>$entry){
  if((int)$entry['id']===$uid){
   $leaderPage=intdiv($index,$leaderPageSize)+1;
   $leaderOffset=($leaderPage-1)*$leaderPageSize;
   $leaderSql=preg_replace('/ LIMIT [0-9]+ OFFSET [0-9]+$/',' LIMIT '.$leaderPageSize.' OFFSET '.$leaderOffset,$leaderSql);
   break;
  }
 }
}
$leaderStmt=$db->prepare($leaderSql);
$leaderStmt->execute();
$leaders=$leaderStmt->fetchAll(PDO::FETCH_ASSOC);
// Live table (matches in progress).
require_once PC_ROOT.'/inc/live-table.php';
$liveTable=pcLiveTable($db,$uid,$selectedLeagueId,$leaderStart,$leaderEnd,$leaderFixtureSql);
$friendProgress=null;
if($selectedLeagueId){
 $friendProgress=friendLeagueProgress($db,$selectedLeagueId,$uid,$leaderStart,$leaderEnd,$leaderFixtureSql);
 if($leaderFocusMe){
  foreach($friendProgress['members'] as $index=>$entry){
   if((int)$entry['id']===$uid){$leaderPage=intdiv($index,$leaderPageSize)+1;$leaderOffset=($leaderPage-1)*$leaderPageSize;break;}
  }
 }
 $leaders=array_slice($friendProgress['members'],$leaderOffset,$leaderPageSize);
}
