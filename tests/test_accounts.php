<?php
declare(strict_types=1);
// Signing in, merging guests and removing players, on a scratch copy of the schema: php tests/test_accounts.php
$F=tempnam(sys_get_temp_dir(),'pcacc');register_shutdown_function(function()use($F){foreach(['','-wal','-shm'] as $x)@unlink($F.$x);});
require __DIR__.'/../inc/session.php';require __DIR__.'/../inc/accounts.php';
function token(){return bin2hex(random_bytes(16));}
function open_db(string $f):PDO{$d=new PDO('sqlite:'.$f,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$d->exec('PRAGMA busy_timeout=3000');return $d;}
$bad=0;function same(string $what,$got,$want):void{global $bad;if($got===$want)return;$bad++;echo "FAIL $what: got ",json_encode($got),', wanted ',json_encode($want),"\n";}
$db=open_db($F);$db->exec('PRAGMA journal_mode=wal');
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,token TEXT UNIQUE NOT NULL,display_name TEXT NOT NULL,email TEXT UNIQUE,google_sub TEXT UNIQUE,apple_sub TEXT UNIQUE,email_verified_at TEXT,avatar_url TEXT,is_bot INTEGER NOT NULL DEFAULT 0,password_hash TEXT,onboarding_seen INTEGER DEFAULT 1);
CREATE TABLE fixtures(id INTEGER PRIMARY KEY,kickoff_utc TEXT);CREATE TABLE cup_fixtures(id INTEGER PRIMARY KEY,kickoff_utc TEXT);
CREATE TABLE fixture_gameweeks(fixture_id INTEGER PRIMARY KEY,season INTEGER,gameweek INTEGER);
CREATE TABLE predictions(id INTEGER PRIMARY KEY,user_id INTEGER,fixture_id INTEGER,home_score INTEGER,away_score INTEGER,points INTEGER,saved_at TEXT,joker INTEGER NOT NULL DEFAULT 0,UNIQUE(user_id,fixture_id));
CREATE TABLE cup_predictions(user_id INTEGER,fixture_id INTEGER,home_score INTEGER,away_score INTEGER,points INTEGER,saved_at TEXT,PRIMARY KEY(user_id,fixture_id));
CREATE TABLE leagues(id INTEGER PRIMARY KEY,owner_user_id INTEGER);CREATE TABLE league_members(league_id INTEGER,user_id INTEGER,joined_at TEXT,UNIQUE(league_id,user_id));
CREATE TABLE user_sessions(id INTEGER PRIMARY KEY,token_hash TEXT UNIQUE,user_id INTEGER,last_seen_at TEXT,user_agent TEXT);
CREATE TABLE auth_magic_links(id INTEGER PRIMARY KEY,originating_user_id INTEGER);
CREATE TABLE player_awards(user_id INTEGER);CREATE TABLE push_tokens(user_id INTEGER);CREATE TABLE push_log(user_id INTEGER);CREATE TABLE prediction_reminder_log(user_id INTEGER);
INSERT INTO fixtures VALUES(1,'2020-01-01T15:00:00Z'),(2,'2020-01-08T15:00:00Z'),(3,'2099-01-01T15:00:00Z');INSERT INTO cup_fixtures SELECT * FROM fixtures;
INSERT INTO fixture_gameweeks VALUES(1,2019,1),(2,2019,2),(3,2098,1);");
$add=function(string $n,array $x=[])use($db):int{$x+=['token'=>token(),'display_name'=>$n];$db->prepare('INSERT INTO users('.implode(',',array_keys($x)).') VALUES('.implode(',',array_fill(0,count($x),'?')).')')->execute(array_values($x));return (int)$db->lastInsertId();};
$one=function(string $sql)use($db){$q=$db->query($sql);$v=$q->fetchColumn();$q->closeCursor();return $v;};
$signin=function(string $name,string $sub,?string $email=null)use($db,$one){$t=pc_merge_account($db,0,$email??"$sub@x.test",$sub,$name);return $one("SELECT display_name FROM users WHERE token='$t'");};

// Names from Google and Apple follow the typed-name rules.
same('plain name',$signin('Pat Smith','a'),'Pat Smith');same('taken name',$signin('pat smith','b'),'pat smith 2');same('taken twice',$signin('Pat Smith','c'),'Pat Smith 3');
same('apostrophe',$signin("Sam O'Brien",'d'),'Sam OBrien');same('accents',$signin('Zoë Müller','e'),'Zoë Müller');same('long',$signin('Bartholomew Featherstonehaugh','f'),'Bartholomew');
foreach(['Admin'=>'g','f.u.c.k'=>'h','!!!'=>'i'] as $n=>$sub){$got=$signin($n,$sub);same("refused $n",$got!==$n&&pc_display_name_error($db,$got,(int)$one("SELECT id FROM users WHERE google_sub='$sub'"))===null,true);}
$long=str_repeat('A',20);$signin($long,'j');same('taken and full length',$signin($long,'k'),str_repeat('A',17).' 2');
same('signing in again keeps the name',$signin('Someone Else','a'),'Pat Smith');

// Google's email now belongs to someone else: still signs in, and nobody's email changes.
$p=$add('One',['email'=>'one@x.test','google_sub'=>'g1']);$q=$add('Two',['email'=>'two@x.test']);
$t=pc_merge_account($db,0,'two@x.test','g1');same('clash signs in to the Google account',(int)$one("SELECT id FROM users WHERE token='$t'"),$p);same('clash emails',$one("SELECT group_concat(email) FROM users WHERE id IN($p,$q)"),'one@x.test,two@x.test');

// Guests: started picks move only into an account with none; nothing is left under the guest's id.
$pick=fn(int $u,int $f,int $pts=5)=>$db->exec("INSERT INTO predictions(user_id,fixture_id,home_score,away_score,points) VALUES($u,$f,1,0,$pts)");
$cup=fn(int $u,int $f)=>$db->exec("INSERT INTO cup_predictions VALUES($u,$f,1,0,5,'')");
$acc=$add('Played',['email'=>'played@x.test']);$pick($acc,1,0);$cup($acc,1);
$fresh=$add('Fresh',['email'=>'fresh@x.test']);
$has=fn(string $t,int $u)=>$one("SELECT COALESCE(group_concat(fixture_id),'') FROM (SELECT fixture_id FROM $t WHERE user_id=$u ORDER BY 1)");
foreach([[$acc,'played@x.test','1,3'],[$fresh,'fresh@x.test','2,3']] as [$to,$mail,$want]){
 $g=$add('Guest');foreach([2,3] as $f){$pick($g,$f);$cup($g,$f);}
 $db->exec("INSERT INTO leagues(owner_user_id) VALUES($g)");$lid=(int)$db->lastInsertId();$db->exec("INSERT INTO league_members VALUES($lid,$g,'')");
 foreach(['player_awards','push_tokens','push_log','prediction_reminder_log'] as $tb)$db->exec("INSERT INTO $tb VALUES($g)");
 $db->exec("INSERT INTO auth_magic_links(originating_user_id) VALUES($g)");$db->exec("INSERT INTO user_sessions(token_hash,user_id) VALUES('h$g',$g)");
 pc_merge_account($db,$g,$mail);
 same("league picks into $mail",$has('predictions',$to),$want);same("cup picks into $mail",$has('cup_predictions',$to),$want);
 same('league passed on',(int)$one("SELECT owner_user_id FROM leagues WHERE id=$lid"),$to);
 $left=0;foreach(['predictions','cup_predictions','league_members','user_sessions','player_awards','push_tokens','push_log','prediction_reminder_log'] as $tb)$left+=(int)$one("SELECT COUNT(*) FROM $tb WHERE user_id=$g");
 same('nothing left of the guest',$left+(int)$one("SELECT COUNT(*) FROM auth_magic_links WHERE originating_user_id=$g")+(int)$one("SELECT COUNT(*) FROM users WHERE id=$g"),0);
}
// A failed merge rolls back and leaves the connection usable.
$db->exec("CREATE TRIGGER stop BEFORE INSERT ON users WHEN NEW.email='stop@x.test' BEGIN SELECT RAISE(ABORT,'stop');END");
$threw=false;try{pc_merge_account($db,0,'stop@x.test');}catch(Throwable $e){$threw=true;}same('failure is reported',$threw,true);$db->exec('BEGIN IMMEDIATE');$db->exec('COMMIT');

// The login check: many requests at once from one device, each reading then writing the same login.
$db->prepare('INSERT INTO user_sessions(token_hash,user_id) VALUES(?,?)')->execute([pc_session_hash('s_x'),$acc]);
if(function_exists('pcntl_fork')){
 $go=microtime(true)+0.3;$kids=[];
 for($i=0;$i<8;$i++){$pid=pcntl_fork();if($pid===0){$fail=0;while(microtime(true)<$go);
   for($n=0;$n<60;$n++)try{$_COOKIE['pc_token']='s_x';$d=open_db($F);$d->exec("UPDATE user_sessions SET last_seen_at=NULL WHERE token_hash='".pc_session_hash('s_x')."'");if(!pc_user_from_cookie($d))$fail++;}catch(Throwable $e){$fail++;}
   posix_kill(getmypid(),$fail?SIGUSR1:SIGKILL);}$kids[]=$pid;}
 $failed=0;foreach($kids as $k){pcntl_waitpid($k,$st);$failed+=pcntl_wtermsig($st)===SIGUSR1?1:0;}same('requests failing under load',$failed,0);
}else echo "note: no pcntl, load check skipped\n";
echo $bad?"$bad failed\n":"accounts: ok\n";exit($bad?1:0);
