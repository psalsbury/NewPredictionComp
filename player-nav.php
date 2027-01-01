<?php
// Which of the four tabs (Play, Leagues, My results, Football) the current page belongs to.
function playerSection():string {
 $path=rtrim((string)parse_url((string)($_SERVER['REQUEST_URI']??'/'),PHP_URL_PATH),'/');
 if($path===''||$path==='/index.php')return 'predictions';
 if(preg_match('~^/leagues?(/|$)~',$path))return 'leagues';
 if(in_array($path,['/my-results','/awards','/can-you-beat-the-bots','/can-you-beat-sim1','/recap'],true)||strncmp($path,'/bots/',6)===0)return 'results';
 if(preg_match('~^/(table|fixtures|results|fa-cup|last-man-standing|clubs|prediction-guides|how-it-works)(/|$)~',$path))return 'football';
 return '';
}

// Switch between your own results and everything about the bots and other players.
function resultsNavigation(string $current):string {
 $out='<nav class="resultsnav" aria-label="Results and bots">';
 foreach(['/my-results'=>'My results','/awards'=>'Awards','/can-you-beat-the-bots'=>'Beat the bots','/recap'=>'Recaps'] as $url=>$label)
  $out.='<a href="'.$url.'"'.($url===$current?' aria-current="page"':'').'>'.$label.'</a>';
 return $out.'</nav>';
}

function playerNavigation(bool $home=false):void {
 $icons=['predictions'=>'<path d="M6 3v3m12-3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v14H4V6a1 1 0 0 1 1-1Z"/><path d="m8 15 2 2 5-5"/>','results'=>'<path d="M5 20V10m7 10V4m7 16v-7"/>','leagues'=>'<path d="M8 4h8v5a4 4 0 0 1-8 0V4Zm4 9v6m-4 1h8M8 6H4v2a4 4 0 0 0 4 4m8-6h4v2a4 4 0 0 1-4 4"/>','account'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>'];
 // iPhone app extras (assets/app/native.js does nothing outside the app); every player page has this nav.
 echo '<script src="/assets/app/native.js?v=20" defer></script>';
 echo '<script src="/assets/store-link.js?v=6" defer></script>';
 echo '<nav class="playernav" aria-label="Player navigation">';
 foreach(['predictions'=>'Play','leagues'=>'Leagues','results'=>'My results'] as $key=>$label){
 $url=['predictions'=>'/#predict','results'=>'/my-results','leagues'=>'/leagues','account'=>'/account'][$key];
 echo '<a href="'.$url.'" data-player-tab="'.$key.'"'.($home?' onclick="return navigatePlayer(event,this)"':'').($key===playerSection()?' aria-current="page"':'').'><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$icons[$key].'</svg><span>'.$label.'</span></a>';
 }
 echo footballMenu('mobilefootball').'</nav>';
}

function footballMenu(string $class=''):string {
 return '<details class="footballmenu '.$class.(playerSection()==='football'?' current':'').'"><summary>Football <span aria-hidden="true">⌄</span></summary><div class="footballitems"><a href="/table">Premier League table</a><a href="/fixtures">Fixtures</a><a href="/results">Match results</a><a href="/fa-cup">FA Cup</a><a href="/last-man-standing">Last Man Standing</a><a href="/clubs">Clubs</a><a href="/prediction-guides">Prediction guides</a><a href="/how-it-works">How it works</a></div></details>';
}

// Signed-in player's name for the header, read-only, so the menu keeps its place from page to page. '' when signed out.
function headerPlayerName():string {
 $raw=(string)($_COOKIE['pc_token']??'');if($raw==='')return '';
 try{
  require_once __DIR__.'/inc/config.php';
  $db=new PDO('sqlite:file:'.pc_db_path().'?mode=ro',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>2]);
  $device=str_starts_with($raw,'s_');
  $q=$db->prepare($device?'SELECT u.display_name FROM user_sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=?':'SELECT display_name FROM users WHERE token=?');
  $q->execute([$device?pc_session_hash($raw):$raw]);return (string)$q->fetchColumn();
 }catch(Throwable $e){return '';}
}

// The same footer on every page (styles: assets/frame.css). pwa.js adds "Install app" and store-link.js the store badge.
function siteFooter():void {
 echo '<footer class="footer sitefoot"><nav class="footerlinks" aria-label="Site information"><a href="/about">About</a><a href="/how-it-works">How it works</a><a href="/privacy">Privacy Policy</a><a href="/contact">Contact</a></nav><p>Independent prediction game. Not affiliated with the Premier League or any club.</p><p class="sistersite">More football fun: <a href="https://clubdailyfive.com/">ClubDailyFive</a> · daily club quizzes &amp; Player Wordle</p></footer>';
}

function siteHeaderNavigation(?string $accountLabel=null):void {
 $accountLabel??=headerPlayerName()?:'Sign in';
 // Signed-in players' home starts with the matches, so Play opens it at the top; guests go straight past the welcome.
 $play=$accountLabel==='Sign in'?'/#predict':'/';
 $links='';
 foreach(['predictions'=>[$play,'Play'],'leagues'=>['/leagues','Leagues'],'results'=>['/my-results','My results']] as $key=>[$url,$label])
  $links.='<a href="'.$url.'"'.($key===playerSection()?' aria-current="page"':'').'>'.$label.'</a>';
 echo '<link rel="stylesheet" href="/assets/frame.css?v=3"><nav class="sitenavigation" aria-label="Main navigation"><a class="sitebrand" href="/" aria-label="PredictionComp home"><svg class="brandmark" viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="8" fill="#78d7cf"/><path d="M9 10.5h14M9 16h14M9 21.5h8" stroke="#09252a" stroke-width="2.6" stroke-linecap="round"/><circle cx="22.5" cy="21.5" r="2.2" fill="#09252a"/></svg><span>Prediction<b>Comp</b></span></a><div class="siteprimary">'.$links.footballMenu().'</div><a class="siteaccount" href="/account">'.htmlspecialchars($accountLabel,ENT_QUOTES,'UTF-8').'</a></nav>';
}