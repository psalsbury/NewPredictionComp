<?php
declare(strict_types=1);
// League table periods: the whole season, a calendar month (YYYY-MM) or a gameweek (gwN).
// Gameweeks use the fixture_gameweeks mapping, so a rearranged match still counts in its own gameweek.
// Each period: ['key','kind'=>season|month|gameweek,'title','short','start','end','season','gw'=>?int,'range'=>string].
// start/end always bracket every fixture in the period; for gameweeks also add pc_period_fixture_sql().

/**
 * When most of each gameweek is played, so one match moved weeks away doesn't change which gameweek is "now":
 * [gw => ['first'=>timestamp,'last'=>timestamp]] over the matches within 4 days of the gameweek's middle kick-off.
 */
function pc_gameweek_spans(PDO $db, int $seasonYear): array {
    $q = $db->prepare("SELECT g.gameweek, f.kickoff_utc FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id WHERE g.season=? AND COALESCE(f.status,'')<>'SIM'");
    $q->execute([$seasonYear]);
    $kicks = [];
    foreach ($q->fetchAll(PDO::FETCH_NUM) as [$gw, $kick]) $kicks[(int)$gw][] = (new DateTimeImmutable($kick, new DateTimeZone('UTC')))->getTimestamp();
    ksort($kicks);
    foreach ($kicks as &$k) {
        sort($k);
        $mid = $k[intdiv(count($k), 2)];
        $main = array_filter($k, fn($t) => abs($t - $mid) <= 4 * 86400);
        $k = ['first' => min($main), 'last' => max($main)];
    }
    return $kicks;
}

/** The latest gameweek with a result, [season, gameweek], leaving out gameweeks where only a match brought forward has been played. */
function pc_latest_result_gameweek(PDO $db): ?array {
    $rows = $db->query("SELECT DISTINCT g.season, g.gameweek FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id WHERE f.status IN ('FT','AET','PEN')
        AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL AND julianday(f.kickoff_utc)<=julianday('now') ORDER BY g.season DESC, g.gameweek DESC")->fetchAll(PDO::FETCH_NUM);
    $spans = [];
    foreach ($rows as [$season, $gw]) {
        $spans[$season] ??= pc_gameweek_spans($db, (int)$season);
        if (($spans[$season][(int)$gw]['first'] ?? PHP_INT_MAX) <= time()) return [(int)$season, (int)$gw];
    }
    return $rows ? [(int)$rows[0][0], (int)$rows[0][1]] : null;
}

/**
 * Gameweeks that finished in the last 3 days, [[season, gameweek]], for the results notification. A match moved to
 * more than a week after the gameweek's middle kick-off doesn't hold it up (bin/awards.py uses the same rule).
 */
function pc_just_finished_gameweeks(PDO $db): array {
    $weeks = [];
    foreach ($db->query("SELECT g.season, g.gameweek, f.kickoff_utc, COALESCE(f.status,'NS') status, f.home_score FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id") as $r)
        $weeks[$r['season'] . '-' . $r['gameweek']][] = $r + ['at' => (new DateTimeImmutable($r['kickoff_utc'], new DateTimeZone('UTC')))->getTimestamp()];
    $out = [];
    foreach ($weeks as $rows) {
        $at = array_column($rows, 'at'); sort($at);
        $mid = $at[intdiv(count($at), 2)];
        $rows = array_filter($rows, fn($r) => $r['at'] <= $mid + 7 * 86400);
        $done = array_filter($rows, fn($r) => in_array($r['status'], ['FT', 'AET', 'PEN'], true) && $r['home_score'] !== null);
        $open = array_filter($rows, fn($r) => !in_array($r['status'], ['FT', 'AET', 'PEN', 'PST', 'CANC', 'ABD', 'AWD', 'WO'], true) || (in_array($r['status'], ['FT', 'AET', 'PEN'], true) && $r['home_score'] === null));
        if ($done && !$open && max(array_column($rows, 'at')) > time() - 3 * 86400) $out[] = [(int)reset($rows)['season'], (int)reset($rows)['gameweek']];
    }
    return $out;
}

function pc_periods(PDO $db, int $seasonYear): array {
    static $cache = [];
    if (isset($cache[$seasonYear])) return $cache[$seasonYear];
    $uk = new DateTimeZone('Europe/London');
    $now = new DateTimeImmutable('now', $uk);
    $seasonStart = new DateTimeImmutable($seasonYear . '-08-01 00:00:00', $uk);
    $seasonEnd = $seasonStart->modify('+10 months');
    $out = ['season' => ['key' => 'season', 'kind' => 'season', 'title' => 'Season ' . substr((string)$seasonYear, 2) . '/' . substr((string)($seasonYear + 1), 2),
        'short' => 'Season', 'start' => $seasonStart, 'end' => $seasonEnd, 'season' => $seasonYear, 'gw' => null, 'range' => '', 'started' => true]];
    for ($m = 0; $m < 10; $m++) {
        $ms = $seasonStart->modify('+' . $m . ' months');
        $out[$ms->format('Y-m')] = ['key' => $ms->format('Y-m'), 'kind' => 'month', 'title' => $ms->format('F Y'), 'short' => $ms->format('M'),
            'start' => $ms, 'end' => $ms->modify('+1 month'), 'season' => $seasonYear, 'gw' => null, 'range' => '', 'started' => $ms <= $now];
    }
    try {
        $q = $db->prepare("SELECT g.gameweek, MIN(f.kickoff_utc) first_ko, MAX(f.kickoff_utc) last_ko FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id
            WHERE g.season=? AND COALESCE(f.status,'') NOT IN ('SIM') GROUP BY g.gameweek ORDER BY g.gameweek");
        $q->execute([$seasonYear]);
        $spans = pc_gameweek_spans($db, $seasonYear);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $gw = (int)$r['gameweek'];
            $first = (new DateTimeImmutable($r['first_ko'], new DateTimeZone('UTC')))->setTimezone($uk);
            $last = (new DateTimeImmutable($r['last_ko'], new DateTimeZone('UTC')))->setTimezone($uk);
            // Range shown under the title: when most of the round is played.
            $from = (new DateTimeImmutable('@' . $spans[$gw]['first']))->setTimezone($uk);
            $to = (new DateTimeImmutable('@' . $spans[$gw]['last']))->setTimezone($uk);
            $range = $from->format('D j M') . ($from->format('Y-m-d') === $to->format('Y-m-d') ? '' : ' – ' . $to->format('D j M'));
            $out['gw' . $gw] = ['key' => 'gw' . $gw, 'kind' => 'gameweek', 'title' => 'Gameweek ' . $gw, 'short' => 'GW ' . $gw,
                'start' => $first, 'end' => $last->modify('+1 second'), 'season' => $seasonYear, 'gw' => $gw, 'range' => $range, 'started' => $first <= $now, 'main_started' => $from <= $now];
        }
    } catch (Throwable $e) {}
    return $cache[$seasonYear] = $out;
}

/** Look up a period key; null when unknown. */
function pc_period(PDO $db, int $seasonYear, string $key): ?array {
    return pc_periods($db, $seasonYear)[$key] ?? null;
}

/** Extra SQL condition limiting fixtures (alias $f) to a gameweek; '' for season/month. */
function pc_period_fixture_sql(?array $period, string $f = 'f'): string {
    if (!$period || $period['kind'] !== 'gameweek') return '';
    return ' AND ' . $f . '.id IN (SELECT fixture_id FROM fixture_gameweeks WHERE season=' . (int)$period['season'] . ' AND gameweek=' . (int)$period['gw'] . ')';
}

/** Periods of one kind that have started (gameweeks/months), oldest first. */
function pc_periods_of(PDO $db, int $seasonYear, string $kind): array {
    return array_values(array_filter(pc_periods($db, $seasonYear), fn($p) => $p['kind'] === $kind && $p['started']));
}

/** The gameweek being played now, or the latest one that has started (one match brought forward doesn't start a gameweek). */
function pc_current_gameweek(PDO $db, int $seasonYear): ?array {
    $gws = pc_periods_of($db, $seasonYear, 'gameweek');
    $main = array_filter($gws, fn($p) => $p['main_started']);
    return $main ? end($main) : ($gws ? end($gws) : null);
}

/**
 * Period picker: Season | Month | Gameweek tabs, then a ‹ prev · title (tap it to choose) · next › stepper for months and gameweeks.
 * $href(string $key): string returns the link for a period (already HTML-safe is not assumed; it is escaped here).
 */
function pc_period_picker_html(PDO $db, int $seasonYear, string $currentKey, callable $href, string $label = 'league table'): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
    $periods = pc_periods($db, $seasonYear);
    $cur = $periods[$currentKey] ?? $periods['season'];
    $months = pc_periods_of($db, $seasonYear, 'month');
    $gws = pc_periods_of($db, $seasonYear, 'gameweek');
    $nowMonth = (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m');
    $monthDefault = isset($periods[$nowMonth]) ? $nowMonth : ($months ? end($months)['key'] : 'season');
    $gwDefault = pc_current_gameweek($db, $seasonYear)['key'] ?? null;
    $tabs = [['season', 'Season', 'season'], ['month', 'Month', $cur['kind'] === 'month' ? $cur['key'] : $monthDefault]];
    if ($gwDefault) $tabs[] = ['gameweek', 'Gameweek', $cur['kind'] === 'gameweek' ? $cur['key'] : $gwDefault];
    $h = '<div class="periodpicker" data-kind="' . $e($cur['kind']) . '"><nav class="periodkinds" aria-label="Choose ' . $e($label) . ' type">';
    foreach ($tabs as [$kind, $text, $key]) {
        $on = $cur['kind'] === $kind;
        $h .= '<a href="' . $e($href($key)) . '"' . ($on ? ' class="active" aria-current="true"' : '') . '>' . $text . '</a>';
    }
    $h .= '</nav>';
    if ($cur['kind'] !== 'season') {
        $list = $cur['kind'] === 'month' ? $months : $gws;
        $keys = array_column($list, 'key');
        $i = array_search($cur['key'], $keys, true);
        $prev = ($i !== false && $i > 0) ? $list[$i - 1] : null;
        $next = ($i !== false && $i < count($list) - 1) ? $list[$i + 1] : null;
        $unit = $cur['kind'] === 'month' ? 'month' : 'gameweek';
        $arrow = fn($p, $sym, $dir) => $p
            ? '<a class="periodarrow" href="' . $e($href($p['key'])) . '" aria-label="' . $dir . ' ' . $unit . ': ' . $e($p['title']) . '">' . $sym . '</a>'
            : '<span class="periodarrow disabled" aria-hidden="true">' . $sym . '</span>';
        $sub = $cur['kind'] === 'gameweek' ? $cur['range'] : '';
        if ($cur['kind'] === 'gameweek' && $cur['key'] === $gwDefault) $sub = trim($sub . ' · Latest');
        $h .= '<div class="periodstep">' . $arrow($prev, '‹', 'Previous') . '<div class="periodnow">';
        $h .= '<label class="periodjump"><span><strong>' . $e($cur['title']) . '</strong><i aria-hidden="true">▾</i></span><select onchange="if(this.value)location.href=this.value" aria-label="Choose ' . $unit . '">';
        foreach (array_reverse($list) as $p) $h .= '<option value="' . $e($href($p['key'])) . '"' . ($p['key'] === $cur['key'] ? ' selected' : '') . '>' . $e($cur['kind'] === 'month' ? $p['title'] : $p['short'] . ($p['range'] ? ' · ' . $p['range'] : '')) . '</option>';
        $h .= '</select></label>' . ($sub !== '' ? '<small>' . $e($sub) . '</small>' : '') . '</div>' . $arrow($next, '›', 'Next') . '</div>';
    }
    return $h . '</div>';
}

/**
 * Compact period bar for /my-results: Season | Month | Gameweek, then one fixed-height row
 * ‹ [title ▾ / sub-line] › that looks the same for every kind (Season keeps the row with its arrows off),
 * so the page doesn't change height when you switch. The title doubles as the month/gameweek dropdown.
 * Links carry data-period so assets/results-period.js can swap the results in without a full reload.
 */
function pc_period_bar_html(PDO $db, int $seasonYear, string $currentKey, callable $href): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
    $periods = pc_periods($db, $seasonYear);
    $cur = $periods[$currentKey] ?? $periods['season'];
    $months = pc_periods_of($db, $seasonYear, 'month');
    $gws = pc_periods_of($db, $seasonYear, 'gameweek');
    $nowMonth = (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m');
    $monthDefault = isset($periods[$nowMonth]) && $periods[$nowMonth]['started'] ? $nowMonth : ($months ? end($months)['key'] : 'season');
    $gwDefault = pc_current_gameweek($db, $seasonYear)['key'] ?? null;
    $tabs = [['season', 'Season', 'season'], ['month', 'Month', $cur['kind'] === 'month' ? $cur['key'] : $monthDefault]];
    if ($gwDefault) $tabs[] = ['gameweek', 'Gameweek', $cur['kind'] === 'gameweek' ? $cur['key'] : $gwDefault];
    $h = '<div class="periodbar" data-kind="' . $e($cur['kind']) . '"><nav class="periodbarkinds" aria-label="Show results by">';
    foreach ($tabs as [$kind, $text, $key]) {
        $on = $cur['kind'] === $kind;
        $h .= '<a href="' . $e($href($key)) . '" data-period="' . $e($key) . '"' . ($on ? ' class="active" aria-current="true"' : '') . '>' . $text . '</a>';
    }
    $h .= '</nav>';
    $list = $cur['kind'] === 'month' ? $months : ($cur['kind'] === 'gameweek' ? $gws : []);
    $keys = array_column($list, 'key');
    $i = array_search($cur['key'], $keys, true);
    $prev = ($i !== false && $i > 0) ? $list[$i - 1] : null;
    $next = ($i !== false && $i < count($list) - 1) ? $list[$i + 1] : null;
    $unit = $cur['kind'] === 'month' ? 'month' : 'gameweek';
    $arrow = fn($p, $sym, $dir) => $p
        ? '<a class="periodbararrow" href="' . $e($href($p['key'])) . '" data-period="' . $e($p['key']) . '" aria-label="' . $dir . ' ' . $unit . ': ' . $e($p['title']) . '">' . $sym . '</a>'
        : '<span class="periodbararrow disabled" aria-hidden="true">' . $sym . '</span>';
    if ($cur['kind'] === 'season') $sub = 'Every match so far';
    elseif ($cur['kind'] === 'month') $sub = $cur['start']->format('j M') . ' – ' . $cur['end']->modify('-1 day')->format('j M') . ($cur['key'] === $monthDefault ? ' · This month' : '');
    else $sub = $cur['range'] . ($cur['key'] === $gwDefault ? ' · Latest' : '');
    $h .= '<div class="periodbarstep">' . $arrow($prev, '‹', 'Previous') . '<div class="periodbarnow">';
    if ($list) {
        $h .= '<label class="periodbarpick"><span class="periodbartitle">' . $e($cur['title']) . '<i aria-hidden="true">▾</i></span>'
            . '<select aria-label="Choose ' . $unit . '">';
        foreach (array_reverse($list) as $p) $h .= '<option value="' . $e($href($p['key'])) . '" data-period="' . $e($p['key']) . '"' . ($p['key'] === $cur['key'] ? ' selected' : '') . '>' . $e($cur['kind'] === 'month' ? $p['title'] : $p['title'] . ($p['range'] ? ' · ' . $p['range'] : '')) . '</option>';
        $h .= '</select></label>';
    } else {
        $h .= '<span class="periodbartitle">' . $e($cur['title']) . '</span>';
    }
    $h .= '<small>' . $e($sub) . '</small></div>' . $arrow($next, '›', 'Next') . '</div>';
    return $h . '</div>';
}
