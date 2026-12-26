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
require_once PC_ROOT.'/inc/accounts.php'; // pc_merge_account(), pc_forget_player()
$premierLeagueClubs=pcSeasonClubs($db);
if(!empty($user['supported_club']))$user['supported_club']=pcClubName($user['supported_club'],$db);
$_SESSION['registration_csrf']=pc_csrf_token(); // stable per browser; see inc/session.php

// Sign this device in to the account whose users.token is $token (a new per-device login).
function pc_cookie(string $token): void {
 global $db;$s=$db->prepare('SELECT id FROM users WHERE token=?');$s->execute([$token]);$id=(int)$s->fetchColumn();$s->closeCursor();
 if($id>0)pc_start_session($db,$id);
}
function pc_google_config(): ?array {
 $p='/etc/predictioncomp/google-oauth.json';
 if(!is_readable($p)) return null;
 $c=json_decode((string)file_get_contents($p),true);
 return is_array($c)&&!empty($c['client_id'])?$c:null;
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
