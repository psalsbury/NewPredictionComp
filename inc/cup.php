<?php
declare(strict_types=1);
// FA Cup: picks, scores and table, kept apart from the Premier League (tables cup_fixtures and cup_predictions, filled by bin/cup_sync.py).
// 5 points for the exact score, 3 for the right result. Extra time counts; a penalty shoot-out is a draw. No joker.
const PC_CUP_ROUNDS=[3=>'Third round',4=>'Fourth round',5=>'Fifth round',6=>'Quarter-finals',7=>'Semi-finals',8=>'Final'];
const PC_CUP_DONE=['FT','AET','PEN'];

function pcCupReady(PDO $db):bool{return (bool)$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='cup_fixtures'")->fetchColumn();}
function pcCupOpen(array $f,?int $now=null):bool{return $f['status']==='NS'&&strtotime($f['kickoff_utc'])>($now??time());}

/** Rounds drawn so far, oldest first: [round=>['first'=>…,'ties'=>n,'left'=>not finished]]. */
function pcCupRounds(PDO $db,int $season):array{
 $q=$db->prepare("SELECT round,MIN(kickoff_utc) first,COUNT(*) ties,SUM(status IN ('NS','LIVE','PST')) \"left\" FROM cup_fixtures WHERE season=? AND status NOT IN ('CANC','ABD') GROUP BY round ORDER BY round");
 $q->execute([$season]);$out=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)if(isset(PC_CUP_ROUNDS[(int)$r['round']]))$out[(int)$r['round']]=$r;return $out;
}
/** The round to show first: the earliest unfinished one, or the last. */
function pcCupCurrent(array $rounds):?int{foreach($rounds as $n=>$r)if((int)$r['left']>0)return $n;return $rounds?array_key_last($rounds):null;}

function pcCupTies(PDO $db,int $season,int $round,int $uid):array{
 $q=$db->prepare("SELECT f.*,p.home_score pick_home,p.away_score pick_away,p.points FROM cup_fixtures f LEFT JOIN cup_predictions p ON p.fixture_id=f.id AND p.user_id=?
  WHERE f.season=? AND f.round=? AND f.status NOT IN ('CANC','ABD') ORDER BY f.kickoff_utc,f.home");
 $q->execute([$uid,$season,$round]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
/** Everyone's picks for ties that have kicked off, keyed by fixture. Picks stay private until then. */
function pcCupPicks(PDO $db,int $season,int $round,int $uid):array{
 $q=$db->prepare("SELECT p.fixture_id,p.home_score h,p.away_score a,p.points,u.display_name name,CAST(COALESCE(u.is_bot,0) AS INTEGER) bot,CAST(COALESCE(u.bot_grade,5) AS INTEGER) grade,u.id=? me FROM cup_predictions p JOIN cup_fixtures f ON f.id=p.fixture_id JOIN users u ON u.id=p.user_id
  WHERE f.season=? AND f.round=? AND f.status<>'PST' AND julianday(f.kickoff_utc)<=julianday('now') AND (u.id=? OR ".pc_listed_sql().") ORDER BY me DESC,bot,p.points DESC,u.display_name");
 $q->execute([$uid,$season,$round,$uid]);$out=[];foreach($q as $r)$out[(int)$r['fixture_id']][]=$r;return $out;
}
/** Cup table for everyone, or one league ($league>0). */
function pcCupTable(PDO $db,int $season,int $uid,int $league=0):array{
 $q=$db->prepare("SELECT u.id,u.display_name,u.supported_club,CAST(COALESCE(u.is_bot,0) AS INTEGER) bot,CAST(COALESCE(u.bot_grade,5) AS INTEGER) grade,COALESCE(SUM(p.points),0) pts,SUM(COALESCE(p.points,0)=".PC_POINTS_EXACT.") exact,COUNT(p.points) played FROM cup_predictions p
  JOIN cup_fixtures f ON f.id=p.fixture_id JOIN users u ON u.id=p.user_id WHERE f.season=? AND (u.id=? OR ".($league>0?'EXISTS(SELECT 1 FROM league_members m WHERE m.league_id='.$league.' AND m.user_id=u.id)':pc_listed_sql()).")
  GROUP BY u.id ORDER BY pts DESC,exact DESC,bot,u.display_name");
 $q->execute([$season,$uid]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$prev=null;$rank=0;
 foreach($rows as $i=>&$r){$k=$r['pts'].'|'.$r['exact'];if($k!==$prev)$rank=$i+1;$r['rank']=$rank;$prev=$k;}return $rows;
}
/** Saves one pick; returns null, or [http code, message]. */
function pcCupSave(PDO $db,int $uid,int $id,mixed $h,mixed $a):?array{
 if(!is_int($h)||!is_int($a)||$h<0||$a<0||$h>15||$a>15)return [400,'Scores go from 0 to 15.'];
 // The kick-off check is part of the write, so a pick can't slip in late.
 $q=$db->prepare("INSERT INTO cup_predictions(user_id,fixture_id,home_score,away_score) SELECT ?,id,?,? FROM cup_fixtures WHERE id=? AND status='NS' AND julianday(kickoff_utc)>julianday('now')
  ON CONFLICT(user_id,fixture_id) DO UPDATE SET home_score=excluded.home_score,away_score=excluded.away_score,saved_at=CURRENT_TIMESTAMP");
 $q->execute([$uid,$h,$a,$id]);if($q->rowCount()<1)return [409,'This tie has kicked off.'];
 $db->prepare('UPDATE users SET first_played_at=CURRENT_TIMESTAMP WHERE id=? AND first_played_at IS NULL')->execute([$uid]);return null;
}
/** Rounds with ties this player hasn't picked in the next three weeks, for the app's reminders: [{round, first_kickoff, first, missing}]. */
function pcCupReminders(PDO $db,int $uid):array{
 try{
  if(!pcCupReady($db))return [];
  $q=$db->prepare("SELECT f.season,f.round,f.home,f.away,f.kickoff_utc FROM cup_fixtures f WHERE f.status='NS' AND julianday(f.kickoff_utc)>julianday('now') AND julianday(f.kickoff_utc)<julianday('now','+21 days')
   AND NOT EXISTS(SELECT 1 FROM cup_predictions p WHERE p.user_id=? AND p.fixture_id=f.id) ORDER BY f.kickoff_utc,f.home");
  $q->execute([$uid]);$out=[];
  foreach($q->fetchAll(PDO::FETCH_ASSOC) as $f){
   if(!isset(PC_CUP_ROUNDS[(int)$f['round']]))continue;$k=$f['season'].'-'.$f['round'];
   $out[$k]??=['round'=>strtolower(PC_CUP_ROUNDS[(int)$f['round']]),'first_kickoff'=>gmdate('c',(int)strtotime($f['kickoff_utc'])),'first'=>$f['home'].' v '.$f['away'],'missing'=>0];
   $out[$k]['missing']++;
  }
  return array_values($out);
 }catch(Throwable $e){error_log('Cup reminders: '.$e->getMessage());return [];}
}
/** Link on the Play page from three weeks before a round until it has finished. '' when there is nothing on. */
function pcCupBanner(PDO $db,int $uid,int $season):string{
 try{
  if(!pcCupReady($db))return '';$rounds=pcCupRounds($db,$season);$n=pcCupCurrent($rounds);
  if($n===null||(int)$rounds[$n]['left']<1||strtotime($rounds[$n]['first'])>time()+21*86400)return '';
  $open=$todo=0;foreach(pcCupTies($db,$season,$n,$uid) as $f)if(pcCupOpen($f)){$open++;if($f['pick_home']===null)$todo++;}
  $say=!$open?'See the scores':($todo?$todo.' to pick':'✓ All picked');
  return '<a class="cupbanner" href="/fa-cup"><span aria-hidden="true">🏆</span><span><b>FA Cup</b> '.strtolower(PC_CUP_ROUNDS[$n]).'</span><em>'.$say.' <span aria-hidden="true">→</span></em></a>';
 }catch(Throwable $e){error_log('Cup banner: '.$e->getMessage());return '';}
}
