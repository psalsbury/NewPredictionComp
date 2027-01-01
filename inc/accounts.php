<?php
declare(strict_types=1);
// Signing in to an account, joining a guest to it, and removing a player (tests/test_accounts.php).
require_once __DIR__.'/../password-auth.php'; // name rules
// A name from Google or Apple, shortened to fit: whole words if possible.
function pc_cut_name(string $v):string{
 $v=trim($v);if(pc_name_length($v)<=PC_NAME_MAX)return $v;
 $cut=preg_match('/^.{0,'.(PC_NAME_MAX+1).'}/us',$v,$m)?$m[0]:substr($v,0,PC_NAME_MAX+1);
 $at=strrpos($cut,' ');if($at!==false&&$at>=2)return rtrim(substr($cut,0,$at));
 return preg_match('/^.{0,'.PC_NAME_MAX.'}/us',$v,$m)?$m[0]:substr($v,0,PC_NAME_MAX);
}
// The public name for a new Google or Apple player: the same rules as a typed name (pc_display_name_error).
// Characters we don't allow are dropped, a taken name gets a number, and anything still refused gets a made-up name.
function pc_social_name(PDO $db,string $name,int $exceptId=0):string{
 $name=pc_cut_name(trim((string)preg_replace(['/[^\p{L}\p{N} _.-]+/u','/^[^\p{L}\p{N}]+/u','/\s+/u'],['','',' '],$name)));
 $error=pc_display_name_error($db,$name,$exceptId);
 for($i=2;$error&&$error[0]===409&&$i<100;$i++){
  preg_match('/^.{0,'.(PC_NAME_MAX-3).'}/us',$name,$m);$try=rtrim($m[0]).' '.$i;
  if(!($error=pc_display_name_error($db,$try,$exceptId)))return $try;
 }
 return $error?pc_suggest_name($db):$name;
}
// Deletes a player's row and everything that hangs off it. SQLite can give a deleted player's id to the next
// sign-up, so nothing may be left behind. Leagues they own are the caller's job. Call inside a transaction.
function pc_forget_player(PDO $db,int $uid):void{
 $have=$db->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
 foreach(['predictions','cup_predictions','lms_picks','league_members','user_sessions','player_awards','prediction_reminder_log','push_tokens','push_log','period_totals'] as $table)
  if(in_array($table,$have,true))$db->prepare("DELETE FROM $table WHERE user_id=?")->execute([$uid]);
 $db->prepare('DELETE FROM auth_magic_links WHERE originating_user_id=?')->execute([$uid]);
 $db->prepare('DELETE FROM users WHERE id=?')->execute([$uid]);
}
// Called after someone proves they own $email (Google sign-in or an emailed sign-in link).
// Rules (code review 2026-11-02):
//  * Only a guest account (no email, Google or password) is ever merged into another account, and only
//    when $allowMerge is true. A full account is never merged or deleted: the device just switches to
//    the account being signed into.
//  * A full account signing in with a different, new email gets a new account rather than having its
//    email overwritten.
//  * If the email belongs to someone else's account whose email was never verified and which has a
//    password (an email claimed at sign-up without proof), that password is removed and the account's
//    login token replaced, so whoever set it loses access. The owner can set a new password.
//  * A guest's picks for matches that have started only move across if the account has none of its own, so
//    nobody can fill the gaps in an account with the best of several guests. Open picks always move.
//  * If Google or Apple now gives an email that belongs to another account, this account keeps its old email.
// $appleSub: Sign in with Apple's stable user ID (the iPhone app, inc/app.php), matched before the email like $googleSub.
function pc_merge_account(PDO $db,int $currentId,string $email,?string $googleSub=null,?string $name=null,?string $avatar=null,bool $allowMerge=true,?string $appleSub=null): string {
 $email=strtolower(trim($email));$db->exec('BEGIN IMMEDIATE'); // write lock first: reading first can fail at once with "database is locked"
 try{
  $cur=null;if($currentId>0){$s=$db->prepare('SELECT * FROM users WHERE id=?');$s->execute([$currentId]);$cur=$s->fetch(PDO::FETCH_ASSOC)?:null;}
  $curIsGuest=$cur&&empty($cur['email'])&&empty($cur['google_sub'])&&empty($cur['password_hash'])&&empty($cur['is_bot']);
  $target=null;
  if($googleSub){$s=$db->prepare('SELECT * FROM users WHERE google_sub=?');$s->execute([$googleSub]);$target=$s->fetch(PDO::FETCH_ASSOC)?:null;}
  if(!$target&&$appleSub){$s=$db->prepare('SELECT * FROM users WHERE apple_sub=?');$s->execute([$appleSub]);$target=$s->fetch(PDO::FETCH_ASSOC)?:null;}
  if(!$target){$s=$db->prepare('SELECT * FROM users WHERE email=?');$s->execute([$email]);$target=$s->fetch(PDO::FETCH_ASSOC)?:null;}
  if(!$target && !($cur&&empty($cur['email'])&&empty($cur['is_bot']))){
   // nobody has this email and the current account (if any) already has its own: start a new account
   $newToken=token();$display=trim((string)($name??''));if($display==='')$display=strstr($email,'@',true)?:'Player';
   $s=$db->prepare('INSERT INTO users(token,display_name,email,email_verified_at,google_sub,avatar_url,onboarding_seen,apple_sub) VALUES(?,?,?,CURRENT_TIMESTAMP,?,?,0,?)');
   $s->execute([$newToken,pc_social_name($db,$display),$email,$googleSub,$avatar,$appleSub]);$db->exec('COMMIT');return $newToken;
  }
  if($target && (int)$target['id']!==$currentId){
   $tid=(int)$target['id'];
   if($allowMerge&&$curIsGuest){
    $open=function(string $picks,string $fixtures)use($db,$tid):string{
     $q=$db->prepare("SELECT 1 FROM $picks p JOIN $fixtures f ON f.id=p.fixture_id WHERE p.user_id=? AND julianday(f.kickoff_utc)<=julianday('now') LIMIT 1");$q->execute([$tid]);
     return $q->fetchColumn()?" AND EXISTS(SELECT 1 FROM $fixtures f WHERE f.id=p.fixture_id AND julianday(f.kickoff_utc)>julianday('now'))":'';
    };
    $db->prepare('INSERT OR IGNORE INTO predictions(user_id,fixture_id,home_score,away_score,points,saved_at,joker) SELECT ?,p.fixture_id,p.home_score,p.away_score,p.points,p.saved_at,
     CASE WHEN p.joker=1 AND NOT EXISTS(SELECT 1 FROM predictions t JOIN fixture_gameweeks tg ON tg.fixture_id=t.fixture_id JOIN fixture_gameweeks pg ON pg.fixture_id=p.fixture_id
      WHERE t.user_id=? AND t.joker=1 AND tg.season=pg.season AND tg.gameweek=pg.gameweek) THEN 1 ELSE 0 END FROM predictions p WHERE p.user_id=?'.$open('predictions','fixtures'))->execute([$tid,$tid,$currentId]);
    $db->prepare('INSERT OR IGNORE INTO league_members(league_id,user_id,joined_at) SELECT league_id,?,joined_at FROM league_members WHERE user_id=?')->execute([$tid,$currentId]);
    $db->prepare('UPDATE leagues SET owner_user_id=? WHERE owner_user_id=?')->execute([$tid,$currentId]);
    $db->prepare('INSERT OR IGNORE INTO cup_predictions(user_id,fixture_id,home_score,away_score,points,saved_at) SELECT ?,p.fixture_id,p.home_score,p.away_score,p.points,p.saved_at FROM cup_predictions p WHERE p.user_id=?'.$open('cup_predictions','cup_fixtures'))->execute([$tid,$currentId]);
    // Last Man Standing: this gameweek's and later picks, and earlier ones only if the account has none.
    if($db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='lms_picks'")->fetchColumn()){
     $q=$db->prepare('SELECT 1 FROM lms_picks WHERE user_id=?');$q->execute([$tid]);
     if(!$q->fetchColumn())$db->prepare('UPDATE lms_picks SET user_id=? WHERE user_id=?')->execute([$tid,$currentId]);
    }
    pc_forget_player($db,$currentId);
   }
   if(empty($target['email_verified_at'])&&!empty($target['password_hash']))
   {$db->prepare('UPDATE users SET password_hash=NULL,token=? WHERE id=?')->execute([token(),$tid]);$db->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$tid]);}
  } else {$tid=$currentId;$target=$cur;}
  $display=$name&&preg_match('/^Player [A-F0-9]{4}$/',(string)($target['display_name']??''))?pc_social_name($db,$name,$tid):null;
  $s=$db->prepare('SELECT 1 FROM users WHERE email=? AND id<>?');$s->execute([$email,$tid]);$clash=(bool)$s->fetchColumn();
  $sql=$clash?'UPDATE users SET email=email':'UPDATE users SET email=?,email_verified_at=CURRENT_TIMESTAMP';
  $vals=$clash?[]:[$email];
  if($googleSub){$sql.=',google_sub=?';$vals[]=$googleSub;}
  if($appleSub){$sql.=',apple_sub=?';$vals[]=$appleSub;}
  if($avatar){$sql.=',avatar_url=?';$vals[]=$avatar;}
  if($display){$sql.=',display_name=?';$vals[]=$display;}
  $sql.=' WHERE id=?';$vals[]=$tid;$db->prepare($sql)->execute($vals);
  $s=$db->prepare('SELECT token FROM users WHERE id=?');$s->execute([$tid]);$token=(string)$s->fetchColumn();
  $db->exec('COMMIT');return $token;
 }catch(Throwable $e){try{$db->exec('ROLLBACK');}catch(PDOException $x){}throw $e;}
}
