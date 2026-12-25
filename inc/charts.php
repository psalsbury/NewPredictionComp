<?php
declare(strict_types=1);
// Small HTML charts shared by My results, the home page, match cards and the SIM1 page. Styles: assets/charts.css.
function pcCh($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function pcChNum(float $v,int $dp=1):string{$s=number_format($v,$dp,'.','');return str_contains($s,'.')?rtrim(rtrim($s,'0'),'.'):$s;}
// One whole split into parts. $parts: [name, value, css class]; $pct shows shares, otherwise the values themselves.
function pcSplitBar(string $label,array $parts,bool $pct=true,bool $legend=true):string{
 $sum=array_sum(array_column($parts,1));if($sum<=0)return '';
 $text=[];$bar='';$key='';
 foreach($parts as [$name,$v,$cls]){
  $share=100*$v/$sum;$shown=$pct?round($share).'%':pcChNum((float)$v);$text[]=$name.' '.$shown;$fits=$share>=($pct?13:9);
  if($v>0)$bar.='<span class="cs-'.$cls.'" style="flex-grow:'.round($share,3).'" title="'.pcCh($name.': '.$shown).'">'.($fits?$shown:'').'</span>';
  $key.='<span><i class="cs-'.$cls.'"></i>'.pcCh($name).($fits?'':' <b>'.$shown.'</b>').'</span>';
 }
 return '<div class="splitbar" role="img" aria-label="'.pcCh(($label!==''?$label.': ':'').implode(', ',$text)).'">'.$bar.'</div>'.($legend?'<div class="splitkey" aria-hidden="true">'.$key.'</div>':'');
}
// Bars either side of a centre line: right (blue) when the player is ahead, left (orange) when behind. $rows: [label, difference, tooltip].
function pcDivergingBars(array $rows):string{
 $max=max(array_map(fn($r)=>abs($r[1]),$rows)?:[0]);if($max<=0)$max=1;$h='<ul class="divbars">';
 foreach($rows as [$label,$d,$tip]){
  $w=round(100*abs($d)/$max,2);$side=$d>0.05?'ahead':($d<-0.05?'behind':'level');
  $h.='<li title="'.pcCh($tip).'"><span class="dblabel">'.pcCh($label).'</span><span class="dbtrack" aria-hidden="true"><span class="dbhalf">'.($side==='behind'?'<i class="behind" style="width:'.$w.'%"></i>':'').'</span><span class="dbhalf">'.($side==='ahead'?'<i class="ahead" style="width:'.$w.'%"></i>':'').'</span></span><b>'.($side==='ahead'?'+':($side==='behind'?'−':'')).pcChNum(abs($d)).'</b></li>';
 }
 return $h.'</ul>';
}
// Plain bars from zero. $rows: [label, value, text shown at the end, css class]; $max sets full width.
function pcPlainBars(array $rows,float $max):string{
 $h='<ul class="plainbars">';
 foreach($rows as [$label,$v,$text,$cls])$h.='<li><span class="dblabel">'.pcCh($label).'</span><span class="pbtrack" aria-hidden="true">'.($v>0&&$max>0?'<i class="cs-'.$cls.'" style="width:'.round(100*$v/$max,2).'%"></i>':'').'</span><b>'.pcCh($text).'</b></li>';
 return $h.'</ul>';
}
// The player's latest finished predictions, oldest first: 5 = exact, 3 = right result, 0 = missed (joker left out).
function pcRecentForm(PDO $db,int $uid,int $limit=10):array{
 $q=$db->prepare("SELECT f.id,f.home,f.away,f.home_score ah,f.away_score aa,p.home_score ph,p.away_score pa FROM predictions p JOIN fixtures f ON f.id=p.fixture_id WHERE p.user_id=? AND f.status IN ('FT','AET','PEN') AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL ORDER BY julianday(f.kickoff_utc) DESC,f.id DESC LIMIT ".$limit);
 $q->execute([$uid]);$out=[];
 foreach($q as $r)$out[]=['pts'=>pc_points((int)$r['ph'],(int)$r['pa'],(int)$r['ah'],(int)$r['aa']),'text'=>$r['home'].' '.$r['ah'].'–'.$r['aa'].' '.$r['away'].', you said '.$r['ph'].'–'.$r['pa']];
 return array_reverse($out);
}
function pcFormStrip(array $form):string{
 if(!$form)return '';$h='<span class="formstrip" role="img" aria-label="Points from your last '.count($form).' predictions, oldest first: '.implode(', ',array_column($form,'pts')).'">';
 foreach($form as $f)$h.='<i class="cs-'.($f['pts']===5?'exact':($f['pts']===3?'right':'miss')).'" title="'.pcCh($f['text'].': +'.$f['pts']).'">'.$f['pts'].'</i>';
 return $h.'</span>';
}
// Total points in each of the last few finished gameweeks, oldest first, jokers included as in the league tables.
// A week is finished when all its matches are, or once a later gameweek has started (so one postponed match can't hold it up).
// Starts at the player's first gameweek; pts is null for a week they sat out. [] when there is nothing to show.
function pcRecentWeeks(PDO $db,int $uid,int $year,int $limit=5):array{
 try{
  $q=$db->prepare("SELECT g.gameweek gw,SUM(COALESCE(f.status,'') NOT IN ('FT','AET','PEN')) unplayed,COUNT(p.id) picks,COALESCE(SUM(p.points),0) pts
   FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id LEFT JOIN predictions p ON p.fixture_id=f.id AND p.user_id=? WHERE g.season=? AND COALESCE(f.status,'')<>'SIM' GROUP BY g.gameweek ORDER BY g.gameweek");
  $q->execute([$uid,$year]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
  require_once __DIR__.'/periods.php';$spans=pc_gameweek_spans($db,$year); // a match brought forward doesn't start its gameweek
  foreach($rows as &$r)$r['started']=($spans[(int)$r['gw']]['first']??PHP_INT_MAX)<=time();unset($r);
 }catch(Throwable $e){return [];}
 $latest=0;foreach($rows as $r)if($r['started'])$latest=(int)$r['gw'];
 $out=[];foreach($rows as $r){
  if(!$r['started']||($r['unplayed']>0&&(int)$r['gw']===$latest)||(!$out&&!$r['picks']))continue;
  $out[]=['gw'=>(int)$r['gw'],'pts'=>$r['picks']?(int)$r['pts']:null];
 }
 $out=array_slice($out,-$limit);return array_filter($out,fn($w)=>$w['pts']!==null)?$out:[];
}
// How good a gameweek total is. Set from real scores (2026/27): about a quarter of weeks are under 10 and one in six is 20 or more.
function pcWeekBand(?int $pts):array{
 return $pts===null?['none','no picks']:($pts>=20?['great','great']:($pts>=15?['good','good']:($pts>=10?['ok','average']:['low','low'])));
}
function pcWeekStrip(array $weeks):string{
 if(!$weeks)return '';$text=[];$h='';
 foreach($weeks as $w){[$cls,$word]=pcWeekBand($w['pts']);$t='Gameweek '.$w['gw'].': '.($w['pts']===null?$word:$w['pts'].($w['pts']===1?' point':' points').', '.$word);$text[]=$t;
  $h.='<i class="wk-'.$cls.'" title="'.pcCh($t).'">'.($w['pts']??'–').'</i>';}
 return '<span class="formstrip weekstrip" role="img" aria-label="'.pcCh(implode('. ',$text)).'">'.$h.'</span>';
}
