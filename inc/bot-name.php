<?php
declare(strict_types=1);
// What people see for a bot's level (1 = hardest). The code and the award keys still say sim1 to sim5.
function pcBotLevelWord(int $g):string{return [1=>'Expert','Strong','Standard','Basic','Random'][max(1,min(5,$g))];}
function pcBotLabel(int $g):string{return pcBotLevelWord($g).' bot';}
// A few stored bot titles still end in " · SIM5"; the level is shown separately.
function pcBotTitle(string $t):string{return trim((string)preg_replace('/\s*·?\s*SIM\s?[1-5]\s*$/u','',$t));}
