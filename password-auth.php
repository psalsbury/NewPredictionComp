<?php
/* Shared display-name rules for registration, guest players and profile edits. Returns [status,message] or null. */
require_once __DIR__.'/inc/rude.php'; // rude_name()
const PC_NAME_MAX=20; // new and changed names; anyone with a longer one from before keeps it
function pc_name_length(string $v):int{return preg_match_all('/./us',$v)?:strlen($v);} // characters, not bytes
function pc_display_name_error(PDO $db,string $name,int $exceptId=0):?array{
 if(pc_name_length($name)<2||pc_name_length($name)>PC_NAME_MAX||!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} _.-]*$/u',$name)||in_array(strtolower($name),['guest','admin','administrator'],true))return [400,'Choose a display name of 2–'.PC_NAME_MAX.' characters using letters, numbers, spaces, dots, underscores or hyphens.'];
 if(rude_name($name))return [400,'Please choose a different name.'];
 $q=$db->prepare('SELECT id FROM users WHERE LOWER(display_name)=LOWER(?) AND id<>?');$q->execute([$name,$exceptId]);
 return $q->fetchColumn()?[409,'That display name is taken. Choose another.']:null;
}
const PC_NAME_WORDS=[['Late','Golden','Top','Clean','Lucky','Bold','Quick','Cool','Sharp','Super','Mighty','Cheeky','Calm','Clever','Brave','Steady','Wily','Rapid','Silky','Deft'],
 ['Winner','Volley','Header','Striker','Keeper','Tackle','Nutmeg','Rabona','Panenka','Sweeper','Winger','Finisher','Captain','Poacher','Maestro','Dribbler','Curler','Chip','Equaliser','Overlap']];
function pc_suggest_name(PDO $db):string{
 for($i=0;$i<12;$i++){
  $name=PC_NAME_WORDS[0][random_int(0,count(PC_NAME_WORDS[0])-1)].PC_NAME_WORDS[1][random_int(0,count(PC_NAME_WORDS[1])-1)].random_int(10,99);
  if(!pc_display_name_error($db,$name))return $name;
 }
 return 'Player'.random_int(1000,9999);
}
/* At most 8 new players an hour and 30 a day from one connection, guests and email sign-ups together. Returns the key to record. */
function pc_signup_limit(PDO $db):string{
 [$ip,$full]=pc_signup_check($db);if($full)pc_auth_error(429,PC_SIGNUPS_FULL);return $ip;
}
const PC_SIGNUPS_FULL='Lots of new players have joined from this connection. Please try again later.';
/** [key to record, true when this connection has had its share], without ending the request. */
function pc_signup_check(PDO $db):array{
 $ip=hash('sha256','guest|'.($_SERVER['REMOTE_ADDR']??''));$now=time();
 $db->prepare('DELETE FROM guest_signups WHERE created_at<?')->execute([$now-86400]);
 $q=$db->prepare('SELECT SUM(created_at>=?),COUNT(*) FROM guest_signups WHERE ip_hash=?');$q->execute([$now-3600,$ip]);[$hour,$day]=array_map('intval',$q->fetch(PDO::FETCH_NUM));
 return [$ip,$hour>=8||$day>=30];
}
/* Guest play: a visitor confirms a display name and their browser token becomes a player.
 * No email is needed, but guests are only listed on the global table once they have
 * predicted in two different matchweeks (see pc_listed_sql), or as soon as they add an email. */
function pc_guest_api(PDO $db,int $uid,string $token,string $action,array $in):void{
 if($action!=='guest_start')return;
 if($_SERVER['REQUEST_METHOD']!=='POST'||!hash_equals((string)($_SESSION['registration_csrf']??''),(string)($in['csrf']??'')))pc_auth_error(403,'Please refresh the page and try again.');
 if($uid>0){echo json_encode(['ok'=>true]);exit;}
 if(trim((string)($in['website']??''))!==''||empty($in['confirm']))pc_auth_error(400,'Confirm your display name to start playing.');
 if(!preg_match('/^[a-f0-9]{32}$/',$token))pc_auth_error(400,'Please allow cookies for PredictionComp, then refresh the page.');
 $name=trim((string)preg_replace('/\s+/u',' ',(string)($in['name']??'')));
 if($nameError=pc_display_name_error($db,$name))pc_auth_error($nameError[0],$nameError[1]);
 $ip=pc_signup_limit($db);$now=time();
 $db->prepare('INSERT INTO users(token,display_name,guest_since,onboarding_seen) VALUES(?,?,CURRENT_TIMESTAMP,1)')->execute([$token,$name]);
 $db->prepare('INSERT INTO guest_signups(ip_hash,created_at) VALUES(?,?)')->execute([$ip,$now]);
 session_regenerate_id(true);echo json_encode(['ok'=>true,'name'=>$name]);exit;
}
function pc_auth_error(int $status,string $message):void{http_response_code($status);echo json_encode(['ok'=>false,'error'=>$message]);exit;}
function pc_password_api(PDO $db,array $user,int $uid,string $action,array $in):void{
 if(!in_array($action,['password_register','password_login','password_setup'],true))return;
 if($_SERVER['REQUEST_METHOD']!=='POST'||!hash_equals((string)($_SESSION['registration_csrf']??''),(string)($in['csrf']??'')))pc_auth_error(403,'Please refresh the page and try again.');
 $email=strtolower(trim((string)($in['email']??'')));$password=(string)($in['password']??'');
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254)pc_auth_error(400,'Enter a valid email address.');
 $key=hash('sha256',($_SERVER['REMOTE_ADDR']??'').'|'.$email);$now=time();
 $db->prepare('DELETE FROM password_login_attempts WHERE window_start<?')->execute([$now-900]);
 $q=$db->prepare('SELECT attempts FROM password_login_attempts WHERE key=?');$q->execute([$key]);
 if((int)$q->fetchColumn()>=10)pc_auth_error(429,'Too many attempts. Please try again in 15 minutes.');
 $db->prepare('INSERT INTO password_login_attempts(key,attempts,window_start) VALUES(?,1,?) ON CONFLICT(key) DO UPDATE SET attempts=attempts+1')->execute([$key,$now]);
 $q=$db->prepare('SELECT * FROM users WHERE LOWER(email)=? AND COALESCE(is_bot,0)=0');$q->execute([$email]);$existing=$q->fetch(PDO::FETCH_ASSOC);
 if($action==='password_login'){
  if(!$existing||empty($existing['password_hash'])||!password_verify($password,$existing['password_hash']))pc_auth_error(401,'Email or password is incorrect.');
  session_regenerate_id(true);pc_cookie((string)$existing['token']);pc_join_pending($db,(string)$existing['token']);
 }else{
  if(strlen($password)<10||strlen($password)>72)pc_auth_error(400,'Use a password of 10–72 characters.');
  if($password!==(string)($in['confirm_password']??''))pc_auth_error(400,'The passwords do not match.');
  if($action==='password_setup'){
   if($uid<1)pc_auth_error(401,'Sign in first.');
   if(!empty($user['email'])&&strtolower($user['email'])!==$email)pc_auth_error(400,'Use the email address linked to this account.');
   if($existing&&(int)$existing['id']!==$uid)pc_auth_error(409,'That email already has an account. Sign in to it instead.');
   if(!empty($user['password_hash'])&&(int)($_SESSION['password_reset_user_id']??0)!==$uid&&!password_verify((string)($in['current_password']??''),$user['password_hash']))pc_auth_error(401,'Enter your current password.');
   $db->prepare('UPDATE users SET email=?,password_hash=? WHERE id=?')->execute([$email,password_hash($password,PASSWORD_DEFAULT),$uid]);
   pc_end_other_sessions($db,$uid); // a new password signs out every other device
   unset($_SESSION['password_reset_user_id']);session_regenerate_id(true);
  }else{
   if($uid>0)pc_auth_error(400,'Use Account to add email/password to your existing profile.');
   if($existing)pc_auth_error(409,'That email already has an account. Sign in or reset your password.');
   $name=trim((string)($in['name']??''));
   if($nameError=pc_display_name_error($db,$name))pc_auth_error($nameError[0],$nameError[1]);
   $ip=pc_signup_limit($db);
   $newToken=token();$db->prepare('INSERT INTO users(token,display_name,email,password_hash,onboarding_seen) VALUES(?,?,?,?,0)')->execute([$newToken,$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
   $db->prepare('INSERT INTO guest_signups(ip_hash,created_at) VALUES(?,?)')->execute([$ip,time()]);
   session_regenerate_id(true);pc_cookie($newToken);pc_join_pending($db,$newToken);
  }
 }
 $db->prepare('DELETE FROM password_login_attempts WHERE key=?')->execute([$key]);echo json_encode(['ok'=>true]);exit;
}
