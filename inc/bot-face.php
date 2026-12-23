<?php
declare(strict_types=1);
require_once __DIR__.'/bot-name.php';
// The drawing of each bot. The level sets the colour; the bot (users.id, so a rename changes nothing) sets the small touches.
// Change BOT_FACE_VERSION with any drawing so phones fetch the new picture.
const BOT_FACE_VERSION=3;
function pcBotAvatarUrl(int $id):string{return '/bot-avatar.php?id='.$id.'&v='.BOT_FACE_VERSION;}
function pcBotInitials(string $name):string{
 $caps=preg_replace('/[^A-Z]/','',$name);return strlen($caps)>1?substr($caps,0,2):strtoupper(substr(preg_replace('/[^A-Za-z0-9]/','',$name),0,2));
}
function pcBotFace(int $id,string $name,int $grade):string{
 $grade=max(1,min(5,$grade));
 [$a,$d]=[1=>['#35df7b','#063c2b'],2=>['#5ad7ff','#0a3850'],3=>['#ffd166','#563c00'],4=>['#ff9f68','#542108'],5=>['#c6a7ff','#32165c']][$grade];$w='#eef7fa';
 $line=fn(string $p,string $c,float $s=4)=>'<path d="'.$p.'" fill="none" stroke="'.$c.'" stroke-width="'.$s.'" stroke-linecap="round" stroke-linejoin="round"/>';
 $fill=fn(string $p,string $c,string $more='')=>'<path d="'.$p.'" fill="'.$c.'" '.$more.'/>';
 $dot=fn(float $x,float $y,float $r,string $c,string $more='')=>'<circle cx="'.$x.'" cy="'.$y.'" r="'.$r.'" fill="'.$c.'" '.$more.'/>';
 // Shared parts.
 $aerial=$line('M60 19V9M52 9h16',$a,5);$ball=$line('M60 19V12',$a,5).$dot(60,9,5,$a);
 $round=$dot(47,56.5,5.5,$a).$dot(73,56.5,5.5,$a);$small=$dot(47,56.5,3.5,$a).$dot(73,56.5,3.5,$a);
 $bars=$line('M42 57h10M68 57h10',$a,6);$happy=$line('M41 59q6-8 12 0M67 59q6-8 12 0',$a);$shut=$line('M41 55q6 7 12 0M67 55q6 7 12 0',$a);
 $smile=$line('M45 82q15 11 30 0',$d,5);$flat=$line('M48 85h24',$d,5);$smirk=$line('M47 85q14 5 25-5',$d,5);$grin=$fill('M44 79h32q-3 13-16 13t-16-13z',$d);
 $ears=$dot(25,59,7,$a).$dot(95,59,7,$a);$box='<rect x="17" y="50" width="11" height="18" rx="4" fill="'.$a.'"/><rect x="92" y="50" width="11" height="18" rx="4" fill="'.$a.'"/>';
 // [behind the head, ears, eyes, mouth, on top]
 $faces=[
  // Expert
  1=>[$aerial,$box,$bars,$grin,$line('M27 68q1 14 11 17',$d,3).$dot(39,85.5,4,$d)],                                        // Macca: pundit's microphone
  21=>['',$ears,$round,$smirk,$fill('M34 27q2-22 14-21 6 1 12 4 6-3 12-4 12-1 14 21z',$a).$line('M35 26h50',$d,5).$line('M22 32q38 9 76 0',$a,6)],                       // BookiesFavourite: trilby
  14=>[$line('M52 21L47 9M68 21L73 9',$a,5),$ears,$small,$smile,'<circle cx="73" cy="56.5" r="12" fill="none" stroke="'.$a.'" stroke-width="3.5"/>'.$line('M84 62q5 11 1 21',$a,2.5)], // Nutmeg: monocle
  9=>[$fill('M29 36L30 10L51 23zM91 36L90 10L69 23z',$a),'',$fill('M41 57q6-9 12 0q-6 9-12 0zM67 57q6-9 12 0q-6 9-12 0z',$a).$line('M47 54v6M73 54v6',$d,2.5),$line('M50 82q5 6 10 0q5 6 10 0',$d),$line('M31 76l-14-3M31 82l-14 3M89 76l14-3M89 82l14 3',$a,2.5)], // TheCat
  11=>[$aerial,$ears,'',$smirk,$fill('M33 45h54l-3 15q-2 7-10 7t-11-9h-6q-3 9-11 9t-10-7z',$a).$line('M41 52l5 7M70 52l5 7',$w,3)], // TopBins: sunglasses
  // Strong
  27=>['',$ears,$round,$smile,$fill('M28 30q-5-17 9-20h46q14 3 9 20z',$a).'<rect x="29" y="27" width="62" height="8" rx="4" fill="'.$d.'"/>'.$dot(60,18.5,4.5,$w)], // CaptainCrumpet: captain's cap
  29=>[$aerial,$box,$small,$flat,'<g fill="none" stroke="'.$a.'" stroke-width="3.5"><rect x="37" y="47" width="20" height="19" rx="4"/><rect x="63" y="47" width="20" height="19" rx="4"/><path d="M57 55h6"/></g>'], // DaveFromAccounts: glasses
  23=>['',$dot(33,27,9,$a).$dot(87,27,9,$a),$round,$line('M46 88q14-10 28 0',$d,5),$fill('M53 23h14l-3 19h-8z',$d).$line('M38 47l15 5M82 47l-15 5',$w,4)], // GrumpyBadger: stripe and frown
  42=>['',$dot(35,24,8,$a).$dot(85,24,8,$a),$dot(51,57,5,$a).$dot(77,57,5,$a),$smirk,$line('M41 50h13M67 50h13',$w,3).$dot(60,76,3.5,$d)], // SneakyFerret: sideways glance
  24=>[$line('M50 18q-5-4 0-8t0-7M62 18q-5-4 0-8t0-7M74 19q-5-4 0-8t0-7',$a,3.5),$ears.$line('M97 48q13 0 12 11t-12 11',$a,5),$happy,$smile,''], // TeaAndBiscuits: steam and a mug handle
  // Standard
  48=>['',$ears,$round,$grin,$fill('M39 7q17 16 43 4q-1 17-22 17q-17-2-21-21z',$a,'stroke="'.$d.'" stroke-width="3" stroke-linejoin="round"')],                                               // BananaBoots
  50=>[$line('M60 20l-7-6 13-3-7-7',$a,4.5),$ears,$line('M41 51l11 11M52 51L41 62',$a).$dot(73,56.5,7,$a),$line('M43 84l7-4 7 6 7-6 7 6 6-4',$d,4.5),''], // CaptainChaos: lightning aerial
  59=>[$dot(60,20,16,$d).$dot(36,29,13,$d).$dot(84,29,13,$d).$dot(27,46,10,$d).$dot(93,46,10,$d),$ears,$fill('M47 47l3 6.5 7 .8-5 5 1.2 7-6.2-3.5-6.2 3.5 1.2-7-5-5 7-.8zM73 47l3 6.5 7 .8-5 5 1.2 7-6.2-3.5-6.2 3.5 1.2-7-5-5 7-.8z',$a),$smile,''], // DiscoStu
  52=>[$ball,$box,$round,$flat,''],                                                                                                       // MrAverage
  58=>[$line('M60 20q-9-3-6-12M61 20q2-9 9-10',$a),$ears,$round,'',$fill('M48 77h24l-12 14z',$a,'stroke="'.$d.'" stroke-width="2.5" stroke-linejoin="round"')],  // RandomPenguin: beak
  // Basic
  73=>[$aerial,$ears,$happy,$line('M52 91q8 4 16 0',$d,3.5),$fill('M60 77q-7-6-13 0-4 4-9 1 3 9 12 8 7-1 10-5 3 4 10 5 9 1 12-8-5 3-9-1-6-6-13 0z',$d)],  // DadJokes: moustache
  64=>['',$ears,$happy,$grin,$fill('M45 29L61 8L75 29q-15-6-30 0z',$a).$line('M54 19l11 3',$d,3).$dot(61,8.5,4,$w)],                     // JustHereForFun: party hat
  67=>[$line('M60 20v-6',$a).$dot(55.5,6.5,4.5,$a).$dot(64.5,6.5,4.5,$a).$dot(55.5,13.5,4.5,$a).$dot(64.5,13.5,4.5,$a),$ears,$round,'','<ellipse cx="60" cy="82" rx="17" ry="7" fill="'.$a.'" stroke="'.$d.'" stroke-width="2.5"/>'.$line('M46 83h28',$d,2.5)], // LuckyDuck: clover and bill
  72=>['',$box,$round,$smirk,$fill('M60 6l34 12-34 12-34-12z',$a).$line('M89 20v15',$a,3).$dot(89,37,3.5,$a)],                               // PubQuizPro: mortar board
  68=>['<circle cx="60" cy="8" r="5" fill="none" stroke="'.$a.'" stroke-width="3.5"/>'.$line('M60 13v8M60 17h5',$a,3.5),$ears,$dot(47,52,5,$a).$dot(73,52,5,$a),$line('M50 86q5-5 10 0t10 0',$d,4.5),$line('M41 38q5-5 11-2M68 36q6-3 11 2',$d,3.5)], // WheresMyKeys: key aerial
  // Random
  54=>['<circle cx="60" cy="11" r="8.5" fill="'.$d.'" stroke="'.$a.'" stroke-width="3.5"/>'.$line('M60 7v4.500l3 2',$a,2.5),$ears,$line('M41 52h12M67 52h12',$a).$dot(47,58,4,$a).$dot(73,58,4,$a),$flat,''],  // LateAgain: clock
  55=>[$line('M54 9q0-6 6-6t6 6q0 4-6 6',$a,4).$dot(60,20.5,2.5,$a),$ears,$dot(47,56.5,6.5,$a).$dot(73,56.5,3.5,$a),$line('M50 84q10-4 20 2',$d,5),''], // NoIdeaMate: question mark
  285=>[$line('M76 14h9l-9 10h9M92 4h7l-7 8h7',$a,3.5),$ears,$shut,'<ellipse cx="60" cy="84" rx="6" ry="5" fill="'.$d.'"/>',''],                       // SleepyHeadJr: asleep
  60=>[$line('M50 23L42 9M70 23L78 9',$a).$dot(42,8,5,$a).$dot(78,8,5,$a),$dot(25,59,7,$a).$dot(95,59,12,$a).$line('M95 59q5-3 4 3t-9 2-3-11 13-2',$d,2.5),$small,$smile,''], // TurboSnail: stalks and shell
  57=>['',$ears,$bars,$smile,$fill('M31 33q0-23 29-23t29 23z',$a).$line('M84 33h20',$a,7).$dot(60,10,3.5,$w)],                                 // WeekendHero: cap
 ];
 // A bot added later gets a mix of the shared parts.
 [$back,$side,$eyes,$mouth,$top]=$faces[$id]??[[$aerial,$ball][$id%2],[$ears,$box][intdiv($id,2)%2],[$round,$happy,$bars,$small][intdiv($id,4)%4],[$smile,$grin,$smirk,$flat][intdiv($id,16)%4],''];
 $label=htmlspecialchars($name,ENT_QUOTES|ENT_XML1,'UTF-8');
 return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120" role="img" aria-labelledby="t d"><title id="t">'.$label.', '.pcBotLabel($grade).'</title><desc id="d">A friendly illustrated football prediction robot</desc>'
  .'<rect width="120" height="120" rx="24" fill="'.$d.'"/>'.($id===59?str_replace($d,'#a87a16',$back):$back)
  .'<circle cx="60" cy="58" r="37" fill="'.$w.'" stroke="'.$a.'" stroke-width="5"/>'.$side.'<rect x="34" y="42" width="52" height="29" rx="10" fill="'.$d.'"/>'.$eyes.$mouth.$top
  .'<rect x="38" y="101" width="44" height="15" rx="7" fill="'.$a.'"/><text x="60" y="112" fill="'.$d.'" font-size="10" font-weight="700" text-anchor="middle" font-family="Arial">'.pcBotInitials($name).'</text></svg>';
}
