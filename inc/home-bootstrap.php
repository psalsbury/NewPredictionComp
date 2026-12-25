<?php
declare(strict_types=1);
// Database, the current player (from the pc_token cookie) and shared helpers.
session_start(['cookie_secure'=>true,'cookie_httponly'=>true,'cookie_samesite'=>'Lax']);
$db=new PDO('sqlite:'.pc_db_path());$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
function pc_front_result(array $f,?array $pick,?array $live=null):string{
 $finished=in_array($f['status'],['FT','AET','PEN'],true)&&$f['home_score']!==null&&$f['away_score']!==null;
 $class='pending';$label='Awaiting result';$points='';
 // Live score (display only): what the pick would earn if the match ended now. Points come from the confirmed result.
 $joker=$pick!==null&&!empty($pick[2]);$jk=$joker?' 🃏':''; // joker doubles the points ($pick[2])
 $attrs=' data-live-fixture="'.(int)$f['id'].'"'.($pick!==null?' data-pick="'.(int)$pick[0].'-'.(int)$pick[1].'"'.($joker?' data-joker="1"':''):'');
 if(!$finished&&$live!==null){
  $lh=(int)$live['home_score'];$la=(int)$live['away_score'];$clock=(string)$live['clock'];
  $html='<div class="frontresult live'.($pick===null?' missing':'').'"'.$attrs.'>';
  if($pick!==null){
   $exact=(int)$pick[0]===$lh&&(int)$pick[1]===$la;$correct=((int)$pick[0]<=>(int)$pick[1])===($lh<=>$la);
   $html='<div class="frontresult live '.($exact?'exact':($correct?'correct':'wrong')).'"'.$attrs.'>';
   $html.='<span class="frontpick"><small>Your pick</small><b>'.(int)$pick[0].'–'.(int)$pick[1].'</b></span>';
   $note=($clock==='FT'?'Full time · ':'').'On course for +'.pc_points((int)$pick[0],(int)$pick[1],$lh,$la,$joker).$jk;
  }else{$html.='<span class="frontpick"><small>No pick</small><b>—</b></span>';$note=$clock==='FT'?'Full time · confirming':'No prediction';}
  $html.='<span class="frontactual"><small class="liveclock">'.($clock==='FT'||$clock==='HT'?htmlspecialchars($clock):'Live '.htmlspecialchars($clock)).'</small><b>'.$lh.'–'.$la.'</b></span>';
  return $html.'<small class="frontoutcome">'.htmlspecialchars($note).'</small></div>';
 }
 if($finished&&$pick!==null){
  $exact=(int)$pick[0]===(int)$f['home_score']&&(int)$pick[1]===(int)$f['away_score'];
  $correct=((int)$pick[0]<=>(int)$pick[1])===((int)$f['home_score']<=>(int)$f['away_score']);
  $class=$exact?'exact':($correct?'correct':'wrong');
  $label=$exact?'Exact score':($correct?'Correct result':'Incorrect result');$points=' +'.pc_points((int)$pick[0],(int)$pick[1],(int)$f['home_score'],(int)$f['away_score'],$joker).$jk;
 }elseif($pick===null){$label='No prediction';$class='missing';}
 // Finished: final score plus one chip with the pick and its points.
 if($finished){
  $chip=$pick!==null?'You '.(int)$pick[0].'–'.(int)$pick[1].' <b>'.trim($points).'</b>':'No pick';
  return '<div class="frontresult done '.$class.'"><b class="ftscore">'.(int)$f['home_score'].'–'.(int)$f['away_score'].'</b><span class="ptschip" title="'.$label.'">'.$chip.($pick!==null?'<span class="visually-hidden"> points. '.$label.'.</span>':'').'</span></div>';
 }
 $html='<div class="frontresult '.$class.'"'.$attrs.'>';
 if($pick!==null)$html.='<span class="frontpick" aria-label="'.$label.$points.' points"><small>Your pick</small><b>'.(int)$pick[0].'–'.(int)$pick[1].'</b></span>';
 else $html.='<span class="frontpick"><small>No pick</small><b>—</b></span>';
 $html.='<span class="frontactual"><small>Result</small><b>—</b></span>';
 return $html.'<small class="frontoutcome">'.$label.$points.'</small></div>';
}
function token(){return bin2hex(random_bytes(16));} function code(){return strtoupper(substr(bin2hex(random_bytes(5)),0,8));}
// Signed-in player from their device login (inc/session.php); old-style cookies are upgraded here.
$user=pc_user_from_cookie($db,true);
if(!$user){
 // Visitors get a random browser token; it becomes the player's users.token if they start as a guest.
 $t=(string)($_COOKIE['pc_token']??'');if(!preg_match('/^[a-f0-9]{32}$/',$t)){$t=token();pc_set_cookie($t,time()+31536000*3);}
 $user=['id'=>0,'token'=>$t,'display_name'=>'Guest','email'=>null,'google_sub'=>null,'supported_club'=>null];
}
$t=(string)$_COOKIE['pc_token'];
$uid=(int)$user['id'];
require_once PC_ROOT.'/standings.php';
require_once PC_ROOT.'/password-auth.php';
$premierLeagueClubs=pcSeasonClubs($db);
if(!empty($user['supported_club']))$user['supported_club']=pcClubName($user['supported_club'],$db);
$_SESSION['registration_csrf']=pc_csrf_token(); // stable per browser; see inc/session.php

// Sign this device in to the account whose users.token is $token (a new per-device login).
function pc_cookie(string $token): void {
 global $db;$s=$db->prepare('SELECT id FROM users WHERE token=?');$s->execute([$token]);$id=(int)$s->fetchColumn();
 if($id>0)pc_start_session($db,$id);
}
function pc_google_config(): ?array {
 $p='/etc/predictioncomp/google-oauth.json';
 if(!is_readable($p)) return null;
 $c=json_decode((string)file_get_contents($p),true);
 return is_array($c)&&!empty($c['client_id'])?$c:null;
}
// A name from Google or Apple, shortened to fit: whole words if possible.
function pc_cut_name(string $v):string{
 $v=trim($v);if(pc_name_length($v)<=PC_NAME_MAX)return $v;
 $cut=preg_match('/^.{0,'.(PC_NAME_MAX+1).'}/us',$v,$m)?$m[0]:substr($v,0,PC_NAME_MAX+1);
 $at=strrpos($cut,' ');if($at!==false&&$at>=2)return rtrim(substr($cut,0,$at));
 return preg_match('/^.{0,'.PC_NAME_MAX.'}/us',$v,$m)?$m[0]:substr($v,0,PC_NAME_MAX);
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
// $appleSub: Sign in with Apple's stable user ID (the iPhone app, inc/app.php), matched before the email like $googleSub.
function pc_merge_account(PDO $db,int $currentId,string $email,?string $googleSub=null,?string $name=null,?string $avatar=null,bool $allowMerge=true,?string $appleSub=null): string {
 $email=strtolower(trim($email));$db->beginTransaction();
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
   $s->execute([$newToken,pc_cut_name($display),$email,$googleSub,$avatar,$appleSub]);$db->commit();return $newToken;
  }
  if($target && (int)$target['id']!==$currentId){
   $tid=(int)$target['id'];
   if($allowMerge&&$curIsGuest){
    $db->prepare('INSERT OR IGNORE INTO predictions(user_id,fixture_id,home_score,away_score,points,saved_at,joker) SELECT ?,p.fixture_id,p.home_score,p.away_score,p.points,p.saved_at,
     CASE WHEN p.joker=1 AND NOT EXISTS(SELECT 1 FROM predictions t JOIN fixture_gameweeks tg ON tg.fixture_id=t.fixture_id JOIN fixture_gameweeks pg ON pg.fixture_id=p.fixture_id
      WHERE t.user_id=? AND t.joker=1 AND tg.season=pg.season AND tg.gameweek=pg.gameweek) THEN 1 ELSE 0 END FROM predictions p WHERE p.user_id=?')->execute([$tid,$tid,$currentId]);
    $db->prepare('INSERT OR IGNORE INTO league_members(league_id,user_id,joined_at) SELECT league_id,?,joined_at FROM league_members WHERE user_id=?')->execute([$tid,$currentId]);
    $db->prepare('UPDATE leagues SET owner_user_id=? WHERE owner_user_id=?')->execute([$tid,$currentId]);
    $db->prepare('INSERT OR IGNORE INTO cup_predictions(user_id,fixture_id,home_score,away_score,points,saved_at) SELECT ?,fixture_id,home_score,away_score,points,saved_at FROM cup_predictions WHERE user_id=?')->execute([$tid,$currentId]);
    $db->prepare('DELETE FROM predictions WHERE user_id=?')->execute([$currentId]);
    $db->prepare('DELETE FROM cup_predictions WHERE user_id=?')->execute([$currentId]);
    $db->prepare('DELETE FROM league_members WHERE user_id=?')->execute([$currentId]);
    $db->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$currentId]);
    $db->prepare('DELETE FROM users WHERE id=?')->execute([$currentId]);
   }
   if(empty($target['email_verified_at'])&&!empty($target['password_hash']))
   {$db->prepare('UPDATE users SET password_hash=NULL,token=? WHERE id=?')->execute([token(),$tid]);$db->prepare('DELETE FROM user_sessions WHERE user_id=?')->execute([$tid]);}
  } else {$tid=$currentId;$target=$cur;}
  $display=$name&&preg_match('/^Player [A-F0-9]{4}$/',(string)($target['display_name']??''))?pc_cut_name($name):null;
  $sql='UPDATE users SET email=?,email_verified_at=CURRENT_TIMESTAMP';
  $vals=[$email];
  if($googleSub){$sql.=',google_sub=?';$vals[]=$googleSub;}
  if($appleSub){$sql.=',apple_sub=?';$vals[]=$appleSub;}
  if($avatar){$sql.=',avatar_url=?';$vals[]=$avatar;}
  if($display){$sql.=',display_name=?';$vals[]=$display;}
  $sql.=' WHERE id=?';$vals[]=$tid;$db->prepare($sql)->execute($vals);
  $s=$db->prepare('SELECT token FROM users WHERE id=?');$s->execute([$tid]);$token=(string)$s->fetchColumn();
  $db->commit();return $token;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function pc_join_pending(PDO $db,string $token): ?string {
 $code=strtoupper(trim((string)($_SESSION['pending_league_code']??'')));
 if($code==='') return null;
 $s=$db->prepare('SELECT id,name FROM leagues WHERE code=?');$s->execute([$code]);$league=$s->fetch(PDO::FETCH_ASSOC);
 if(!$league){unset($_SESSION['pending_league_code']);return null;}
 $s=$db->prepare('SELECT id FROM users WHERE token=?');$s->execute([$token]);$userId=(int)$s->fetchColumn();
 if($userId>0)$db->prepare('INSERT OR IGNORE INTO league_members(league_id,user_id) VALUES(?,?)')->execute([(int)$league['id'],$userId]);
 $_SESSION['just_joined_league_id']=(int)$league['id'];unset($_SESSION['pending_league_code']);return (string)$league['name'];
}
require_once PC_ROOT.'/inc/listing.php';
require_once PC_ROOT.'/inc/league-share.php';
require_once PC_ROOT.'/inc/reminders.php';
