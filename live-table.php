<?php
// Live league table fragment for the homepage / league pages: /live-table.php?league=ID&period=season|YYYY-MM|gwN
// Returns the HTML box, or nothing when no match in the period is in progress.
declare(strict_types=1);
require __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/listing.php';
require_once __DIR__ . '/clubs.php';
require_once __DIR__ . '/inc/live-table.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex');
$db = new PDO('sqlite:' . pc_db_path(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('PRAGMA busy_timeout=3000');
$uid = 0;
$viewer = pc_user_from_cookie($db); if ($viewer) $uid = (int)$viewer['id'];
$league = (int)($_GET['league'] ?? 0);
if ($league) { // friend leagues: members only
    $q = $db->prepare('SELECT 1 FROM league_members WHERE league_id=? AND user_id=?'); $q->execute([$league, $uid]);
    if (!$q->fetchColumn()) { http_response_code(403); exit; }
}
$uk = new DateTimeZone('Europe/London');
$season = pcSeasonYear();
$period = (string)($_GET['period'] ?? '');
if ($period === 'season') { $start = new DateTimeImmutable($season . '-08-01 00:00:00', $uk); $end = $start->modify('+10 months'); }
elseif (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) { $start = new DateTimeImmutable($period . '-01 00:00:00', $uk); $end = $start->modify('+1 month'); }
elseif (preg_match('/^gw\d{1,2}$/', $period)) {
    require_once __DIR__ . '/inc/periods.php';
    $p = pc_period($db, $season, $period); if (!$p) { http_response_code(400); exit; }
    $start = $p['start']; $end = $p['end']; $fixtureSql = pc_period_fixture_sql($p, 'f');
}
else { http_response_code(400); exit; }
echo pcLiveTableHtml(pcLiveTable($db, $uid, $league, $start, $end, $fixtureSql ?? ''), $league, $period);
