<?php
declare(strict_types=1);
require_once __DIR__.'/charts.php';
// "What did everyone pick?" for matches that have kicked off (never before: picks stay private until then).
// Real players only (bots excluded). Returns [fixture_id => ['n','top'=>[[score,count]...],'mine'=>?string,'same'=>int,'result'=>int,'exact'=>int]].
function pcPickInsights(PDO $db,array $fixtureIds,int $uid=0):array{
 $ids=array_values(array_unique(array_filter(array_map('intval',$fixtureIds))));if(!$ids)return [];
 $out=[];$in=implode(',',$ids);
 $mine=[];if($uid>0)foreach($db->query("SELECT fixture_id,home_score,away_score FROM predictions WHERE user_id=$uid AND fixture_id IN ($in)") as $r)$mine[(int)$r['fixture_id']]=(int)$r['home_score'].'-'.(int)$r['away_score'];
 // Equal scores keep first-come order: MIN(user_id) is the earliest player to have picked it.
 $rows=$db->query("SELECT p.fixture_id,p.home_score,p.away_score,COUNT(*) n,f.home_score ah,f.away_score aa,f.status FROM fixtures f JOIN predictions p ON p.fixture_id=f.id
  WHERE f.id IN ($in) AND julianday(f.kickoff_utc)<=julianday('now') AND p.user_id NOT IN (SELECT id FROM users WHERE is_bot=1) GROUP BY p.fixture_id,p.home_score,p.away_score ORDER BY p.fixture_id,MIN(p.user_id)")->fetchAll(PDO::FETCH_ASSOC);
 foreach($rows as $r){
  $fid=(int)$r['fixture_id'];$k=(int)$r['home_score'].'-'.(int)$r['away_score'];$n=(int)$r['n'];
  $o=&$out[$fid];$o??=['n'=>0,'counts'=>[],'mine'=>null,'same'=>0,'result'=>0,'exact'=>0,'final'=>false];
  $o['n']+=$n;$o['counts'][$k]=$n;
  if(($mine[$fid]??null)===$k)$o['mine']=$k;
  if(in_array($r['status'],['FT','AET','PEN'],true)&&$r['ah']!==null){
   $o['final']=true;$pts=pc_points((int)$r['home_score'],(int)$r['away_score'],(int)$r['ah'],(int)$r['aa']);
   $o['result']+=$pts>0?$n:0;$o['exact']+=$pts===PC_POINTS_EXACT?$n:0;
  }
  unset($o);
 }
 foreach($out as &$o){arsort($o['counts']);$o['top']=array_slice($o['counts'],0,3,true);$o['same']=$o['mine']!==null?$o['counts'][$o['mine']]:0;}unset($o);
 return $out;
}
function pcPickInsightHtml(?array $i):string{
 if(!$i||$i['n']<2)return ''; // one pick on its own says nothing (and would reveal that player's pick)
 $lab=fn($k)=>str_replace('-','–',$k);$n=$i['n'];$parts=[];
 foreach($i['top'] as $k=>$c)$parts[]=[$lab($k),$c,$n>=10?round(100*$c/$n).'%':'×'.$c,$k===$i['mine']?'you':'crowd'];
 $h='<div class="pickinsight"><span class="pihead">'.$n.' players picked:</span>'.pcPlainBars($parts,(float)max(array_column($parts,1)));
 if($i['mine']!==null){
  $same=$i['same']-1;
  $h.='<span class="pimine">'.($same===0?'Only you went for <b>'.$lab($i['mine']).'</b>':'You and '.$same.' other'.($same===1?'':'s').' went for <b>'.$lab($i['mine']).'</b>').'</span>';
 }
 if($i['final'])$h.='<span class="piresult">'.$i['result'].' of '.$n.' got the result'.($i['exact']?', '.$i['exact'].' the exact score':'').'</span>';
 return $h.'</div>';
}
