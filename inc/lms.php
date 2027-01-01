<?php
declare(strict_types=1);
// Last Man Standing: one team to win each gameweek, no team twice, out if it doesn't. One table (lms_picks);
// the games, who is still in and the winners are all worked out from the picks and the results, so a corrected
// result corrects the game too. Rules tested in tests/test_lms.php.
const PC_LMS_FIRST=[2026=>20]; // first gameweek of game 1 in a season (1 in any later season)
const PC_LMS_DONE=['FT','AET','PEN'];
const PC_LMS_OFF=['PST','CANC','ABD'];

function pcLmsReady(PDO $db):bool{return (bool)$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='lms_picks'")->fetchColumn();}

/** [gameweek => ['fixtures'=>[…by kick-off], 'late'=>time after which an unplayed match no longer holds the week up]] */
function pcLmsWeeks(PDO $db,int $season):array{
 $q=$db->prepare("SELECT g.gameweek,f.id,f.home,f.away,f.kickoff_utc,f.status,f.home_score,f.away_score FROM fixtures f JOIN fixture_gameweeks g ON g.fixture_id=f.id
  WHERE g.season=? AND COALESCE(f.status,'')<>'SIM' ORDER BY g.gameweek,julianday(f.kickoff_utc),f.home");
 $q->execute([$season]);$weeks=[];
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $f){$f['ko']=(int)strtotime($f['kickoff_utc']);$weeks[(int)$f['gameweek']]['fixtures'][]=$f;}
 foreach($weeks as &$w)$w['late']=$w['fixtures'][intdiv(count($w['fixtures']),2)]['ko']+7*86400;
 return $weeks;
}
function pcLmsFinal(array $f):bool{return in_array($f['status'],PC_LMS_DONE,true)&&$f['home_score']!==null;}
/** Called off, or moved more than a week past the rest of its gameweek. */
function pcLmsOff(array $f,array $week):bool{return !pcLmsFinal($f)&&(in_array($f['status'],PC_LMS_OFF,true)||$f['ko']>$week['late']);}
function pcLmsComplete(array $week):bool{
 $played=false;foreach($week['fixtures'] as $f){if(pcLmsFinal($f))$played=true;elseif(!pcLmsOff($f,$week))return false;}
 return $played;
}
/** The match a team's pick rides on: its first one in the gameweek. */
function pcLmsMatch(array $week,string $team):?array{foreach($week['fixtures'] as $f)if($f['home']===$team||$f['away']===$team)return $f;return null;}
/** 'won', 'lost' (a draw counts as lost), 'off' (no match: through, and the team can be used again) or 'wait'. */
function pcLmsOutcome(array $week,string $team):string{
 $f=pcLmsMatch($week,$team);if(!$f||pcLmsOff($f,$week))return 'off';if(!pcLmsFinal($f))return 'wait';
 $d=(int)$f['home_score']-(int)$f['away_score'];if($f['away']===$team)$d=-$d;return $d>0?'won':'lost';
}
/** True while anything in the gameweek can still be picked. */
function pcLmsOpen(array $week,int $now):bool{foreach($week['fixtures'] as $f)if($f['ko']>$now&&!pcLmsOff($f,$week)&&!pcLmsFinal($f))return true;return false;}

/**
 * Plays the season through. $picks is [gameweek][user id] => team.
 * Returns game (number), start (its first gameweek), week (gameweek now being picked, or null), joining (true in a
 * game's first week), entrants [uid], out [uid=>['week','team']], used [uid=>[team=>gameweek]] and past
 * [['game','start','end','winners'=>[uid],'entrants'=>n]].
 */
function pcLmsState(array $weeks,array $picks,int $first,?int $now=null):array{
 $now??=time();ksort($weeks);
 $s=['game'=>1,'start'=>null,'week'=>null,'joining'=>false,'entrants'=>[],'out'=>[],'used'=>[],'past'=>[]];$alive=[];
 foreach($weeks as $gw=>$week){
  if($gw<$first)continue;
  $complete=pcLmsComplete($week);
  if($s['start']===null){
   $s['start']=$gw;$s['entrants']=array_keys($picks[$gw]??[]);$s['out']=[];$s['used']=[];$alive=$s['entrants'];
   if($complete&&!$alive){$s['start']=null;continue;} // nobody joined: the game starts the week after
  }
  $before=$alive;$closed=!pcLmsOpen($week,$now);
  foreach($alive as $k=>$uid){
   $team=$picks[$gw][$uid]??null;
   if($team===null){if($closed||$complete){$s['out'][$uid]=['week'=>$gw,'team'=>null];unset($alive[$k]);}continue;}
   $r=pcLmsOutcome($week,$team);
   if($r!=='off')$s['used'][$uid][$team]=$gw;
   if($r==='lost'){$s['out'][$uid]=['week'=>$gw,'team'=>$team];unset($alive[$k]);}
  }
  if(!$complete){$s['week']=$gw;$s['joining']=$gw===$s['start'];break;}
  $solo=count($s['entrants'])<2;
  if(!$alive||(!$solo&&count($alive)===1)){
   // Everyone left going out in the same week share it.
   $s['past'][]=['game'=>$s['game'],'start'=>$s['start'],'end'=>$gw,'winners'=>$solo?[]:array_values($alive?:$before),'entrants'=>count($s['entrants'])];
   $s['game']++;$s['start']=null;$s['entrants']=[];$s['out']=[];$s['used']=[];$alive=[];
  }
 }
 // A game that has just ended waits for the next gameweek to appear in the fixtures.
 if($s['start']===null)$s['joining']=true;
 return $s;
}
function pcLmsPicks(PDO $db,int $season):array{
 $q=$db->prepare('SELECT gameweek,user_id,team FROM lms_picks WHERE season=? ORDER BY saved_at,user_id');$q->execute([$season]);
 $out=[];foreach($q->fetchAll(PDO::FETCH_NUM) as [$gw,$u,$t])$out[(int)$gw][(int)$u]=(string)$t;return $out;
}
function pcLmsLoad(PDO $db,int $season,?int $now=null):array{
 $weeks=pcLmsWeeks($db,$season);$picks=pcLmsPicks($db,$season);
 return ['weeks'=>$weeks,'picks'=>$picks,'state'=>pcLmsState($weeks,$picks,PC_LMS_FIRST[$season]??1,$now)];
}
/** Saves this gameweek's pick; returns null, or an error message.
 * For a visitor ($uid 0), $create makes the player once the pick is known to be good: it returns their id, or an error message. */
function pcLmsSave(PDO $db,int $season,int $uid,int $gw,string $team,?int $now=null,?callable $create=null):?string{
 $now??=time();$db->exec('BEGIN IMMEDIATE');
 try{
  ['weeks'=>$weeks,'picks'=>$picks,'state'=>$s]=pcLmsLoad($db,$season,$now);$error=null;
  $week=$weeks[$gw]??null;$old=$picks[$gw][$uid]??null;$match=$week?pcLmsMatch($week,$team):null;
  if($s['week']!==$gw||!$week)$error='That gameweek has closed. Please check the page again.';
  elseif(!$s['joining']&&(!in_array($uid,$s['entrants'],true)||isset($s['out'][$uid])))$error='You are not in this game. You can join the next one.';
  elseif(!$match)$error='That team isn’t playing this gameweek.';
  elseif($old!==null&&($m=pcLmsMatch($week,$old))&&$m['ko']<=$now&&!pcLmsOff($m,$week))$error=$old.' have kicked off, so your pick is locked.';
  elseif($match['ko']<=$now||pcLmsOff($match,$week)||pcLmsFinal($match))$error=$team.' have already kicked off.';
  elseif(isset($s['used'][$uid][$team])&&$s['used'][$uid][$team]!==$gw)$error='You used '.$team.' in gameweek '.$s['used'][$uid][$team].'.';
  elseif($uid<1&&(!$create||!is_int($made=$create())))$error=$create?(string)$made:'Sign in to play.';
  else{
   if($uid<1)$uid=$made;
   $db->prepare('INSERT INTO lms_picks(user_id,season,gameweek,team) VALUES(?,?,?,?) ON CONFLICT(user_id,season,gameweek) DO UPDATE SET team=excluded.team,saved_at=CURRENT_TIMESTAMP')->execute([$uid,$season,$gw,$team]);
   $db->prepare('UPDATE users SET first_played_at=CURRENT_TIMESTAMP WHERE id=? AND first_played_at IS NULL')->execute([$uid]);
  }
  $db->exec('COMMIT');return $error;
 }catch(Throwable $e){try{$db->exec('ROLLBACK');}catch(PDOException $x){}throw $e;}
}
/** A new guest player, as on the Play page (same name rules and sign-up limit). Returns their id, or why not. */
function pcLmsGuest(PDO $db,string $name):int|string{
 $name=trim((string)preg_replace('/\s+/u',' ',$name));
 if($bad=pc_display_name_error($db,$name))return $bad[1];
 [$ip,$full]=pc_signup_check($db);if($full)return PC_SIGNUPS_FULL;
 $db->prepare('INSERT INTO users(token,display_name,guest_since,onboarding_seen) VALUES(?,?,CURRENT_TIMESTAMP,1)')->execute([bin2hex(random_bytes(16)),$name]);
 $id=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO guest_signups(ip_hash,created_at) VALUES(?,?)')->execute([$ip,time()]);
 return $id;
}
/** Where the game is: "starts gameweek 20" until its first kick-off, then "week 2, gameweek 21". */
function pcLmsWhen(array $week,int $gw,int $start,?int $now=null):string{
 if($gw===$start&&$week['fixtures'][0]['ko']>($now??time()))return 'starts gameweek '.$gw;
 return 'week '.($gw-$start+1).', gameweek '.$gw;
}
/** Short club names, so the Play page line stays as slim as the FA Cup one. */
const PC_LMS_SHORT=['AFC Bournemouth'=>'Bournemouth','Brighton & Hove Albion'=>'Brighton','Coventry City'=>'Coventry','Ipswich Town'=>'Ipswich','Leeds United'=>'Leeds','Manchester City'=>'Man City','Manchester United'=>'Man Utd','Newcastle United'=>'Newcastle','Nottingham Forest'=>'Nottm Forest','Tottenham Hotspur'=>'Spurs','West Ham United'=>'West Ham','Wolverhampton Wanderers'=>'Wolves'];
/** Line for the Play page. '' if anything goes wrong, so the picks page never suffers. */
function pcLmsBanner(PDO $db,int $uid,int $season):string{
 try{
  if(!pcLmsReady($db))return '';['weeks'=>$weeks,'picks'=>$picks,'state'=>$s]=pcLmsLoad($db,$season);$gw=$s['week'];if($gw===null)return '';
  $in=in_array($uid,$s['entrants'],true)&&!isset($s['out'][$uid]);$team=$picks[$gw][$uid]??null;
  $say=$team!==null&&!isset($s['out'][$uid])?'✓ '.(PC_LMS_SHORT[$team]??$team):($in?'Pick your team':($s['joining']?'Join now':(isset($s['out'][$uid])?'You’re out':'See who’s left')));
  return '<a class="cupbanner lmsbanner" href="/last-man-standing"><span aria-hidden="true">🧍</span><span><b>Last Man Standing</b><small>'.ucfirst(pcLmsWhen($weeks[$gw],$gw,(int)$s['start'])).'</small></span><em>'.htmlspecialchars($say).' <span aria-hidden="true">→</span></em></a>';
 }catch(Throwable $e){error_log('LMS banner: '.$e->getMessage());return '';}
}
