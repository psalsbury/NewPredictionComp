<?php
declare(strict_types=1);
// Keeping lists of players short however many there are.
const PC_LIST_PAGE=20;

/** "Sam, Jo, Alex and 32 others". $total when $names holds only the first few. */
function pcNames(array $names,?int $total=null,int $show=3):string{
 $total??=count($names);if($total<=$show+1&&count($names)>=$total)return implode(', ',$names);
 $n=$total-min($show,count($names));return implode(', ',array_slice($names,0,$show)).' and '.number_format($n).' other'.($n===1?'':'s');
}

/** Previous / Page 2 of 9 / Next. $href(int $page): link for a page. */
function pcListPager(int $page,int $pages,callable $href,string $label='Players'):string{
 if($pages<2)return '';$e=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');
 $a=fn(int $p,string $t,bool $on)=>$on?'<a href="'.$e($href($p)).'">'.$t.'</a>':'<span class="off">'.$t.'</span>';
 return '<nav class="listpager" aria-label="'.$e($label).' pages">'.$a($page-1,'Previous',$page>1).'<span>Page '.$page.' of '.$pages.'</span>'.$a($page+1,'Next',$page<$pages).'</nav>';
}

/**
 * A ranked table of players. $rows: [['mine'=>bool,'html'=>'<tr>…'],…] in order. Up to 50 players: the top ten plus
 * you, the rest behind "Show all". More than that: the same top ten, and "See all" opens pages of 20 ($page>0).
 */
function pcPlayerTable(array $rows,string $head,int $page,callable $href):string{
 $n=count($rows);$table=fn(array $r)=>$head.implode('',array_column($r,'html')).'</tbody></table>';
 if($page>0&&$n>50){$pages=(int)ceil($n/PC_LIST_PAGE);$page=min($page,$pages);return $table(array_slice($rows,($page-1)*PC_LIST_PAGE,PC_LIST_PAGE)).pcListPager($page,$pages,$href);}
 $first=$rest=[];$mine=null;foreach($rows as $i=>$r){if($r['mine'])$mine=$i;if($i<10||$r['mine'])$first[]=$r;else $rest[]=$r;}
 if(!$rest)return $table($first);
 if($n<=50)return $table($first).'<details class="charttable"><summary>Show all '.$n.' players</summary>'.$table($rest).'</details>';
 $e=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');
 return $table($first).'<p class="listall"><a href="'.$e($href(1)).'">See all '.number_format($n).' players →</a>'.($mine!==null&&$mine>=10?' <a href="'.$e($href(intdiv($mine,PC_LIST_PAGE)+1)).'">Players around you →</a>':'').'</p>';
}

/** Sorted chart rows cut to the top five, bottom five and you. Returns [rows, note]. */
function pcTrimChart(array $rows,?int $mine=null):array{
 $n=count($rows);if($n<=30)return [$rows,''];$keep=[];
 foreach($rows as $i=>$r)if($i<5||$i>=$n-5||$i===$mine)$keep[]=$r;
 return [$keep,'Top five, bottom five'.($mine!==null?' and you':'').' of '.number_format($n).' players.'];
}
/** Which page of a list to show: ?players=2, or 0 for the short version. */
function pcListPage():int{$p=$_GET['players']??'';return is_string($p)&&ctype_digit($p)?min(100000,(int)$p):0;}
