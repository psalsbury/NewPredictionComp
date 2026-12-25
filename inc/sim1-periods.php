<?php
declare(strict_types=1);
function sim1Periods(PDO $db,int $year,string $requested=''):array{
 $tz=new DateTimeZone('Europe/London');$now=new DateTimeImmutable('now',$tz);$month=$now->format('Y-m');
 $options=['season:'.$year=>['type'=>'Season','label'=>$year.'/'.substr((string)($year+1),2).' season','rows'=>[]],'month:'.$month=>['type'=>'Month','label'=>$now->format('F Y'),'rows'=>[]]];
 $mapped=(bool)$db->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='fixture_gameweeks'")->fetchColumn();
 $sql=$mapped?'SELECT f.*,g.season mapped_season,g.gameweek FROM fixtures f LEFT JOIN fixture_gameweeks g ON g.fixture_id=f.id':'SELECT f.*,NULL mapped_season,NULL gameweek FROM fixtures f';
 $rows=$db->query($sql.' ORDER BY julianday(f.kickoff_utc) DESC,f.id DESC')->fetchAll(PDO::FETCH_ASSOC);
 $finishedWeeks=[];$default=null;
 foreach($rows as $r){
  $date=(new DateTimeImmutable($r['kickoff_utc']))->setTimezone($tz);$sy=(int)$date->format('Y')-((int)$date->format('n')<7?1:0);$m=$date->format('Y-m');
  if($sy<=$year){$key='season:'.$sy;if(!isset($options[$key]))$options[$key]=['type'=>'Season','label'=>$sy.'/'.substr((string)($sy+1),2).' season','rows'=>[]];$options[$key]['rows'][]=$r;}
  if($m<=$month){$key='month:'.$m;if(!isset($options[$key]))$options[$key]=['type'=>'Month','label'=>$date->format('F Y'),'rows'=>[]];$options[$key]['rows'][]=$r;}
  if($r['gameweek']!==null){
   $key='week:'.$r['mapped_season'].':'.$r['gameweek'];
   if(!isset($options[$key]))$options[$key]=['type'=>'Week','label'=>'Gameweek '.$r['gameweek'].' · '.$r['mapped_season'].'/'.substr((string)((int)$r['mapped_season']+1),2),'rows'=>[]];
   $options[$key]['rows'][]=$r;
   if(in_array($r['status'],['FT','AET','PEN'],true)&&$r['home_score']!==null&&$r['away_score']!==null&&$date<=$now){$finishedWeeks[$key]=true;if($default===null)$default=$key;}
  }
 }
 foreach($options as $key=>$p)if($p['type']==='Week'&&!isset($finishedWeeks[$key]))unset($options[$key]);
 require_once __DIR__.'/periods.php';if($mapped&&($w=pc_latest_result_gameweek($db))&&isset($finishedWeeks['week:'.$w[0].':'.$w[1]]))$default='week:'.$w[0].':'.$w[1];
 $key=isset($options[$requested])?$requested:($default??'season:'.$year);
 return ['key'=>$key,'selected'=>$options[$key],'options'=>$options];
}
// ?period= keys (week:2026:16, month:2026-12, season:2026) to and from the shared picker's keys (gw16, 2026-12, season).
function sim1PickerKey(string $key):array{
 [$type,$a,$b]=explode(':',$key)+[1=>'',2=>''];
 if($type==='week')return [(int)$a,'gw'.(int)$b];
 if($type==='month')return [(int)substr($a,0,4)-((int)substr($a,5,2)<7?1:0),$a];
 return [(int)$a,'season'];
}
function sim1PeriodKey(int $year,string $key):string{
 return $key==='season'?'season:'.$year:(str_starts_with($key,'gw')?'week:'.$year.':'.substr($key,2):'month:'.$key);
}
function renderSim1Periods(PDO $db,array $periods):string{
 require_once __DIR__.'/periods.php';[$year,$key]=sim1PickerKey($periods['key']);
 return pc_period_picker_html($db,$year,$key,fn($k)=>'/can-you-beat-the-bots?period='.sim1PeriodKey($year,$k),'bot challenge');
}
