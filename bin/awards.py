#!/usr/bin/env python3
"""Work out player awards from finished matches and store them in player_awards.

Real players only (bots never win awards). Awards for a gameweek are given once every match in it
has finished (a match moved more than a week later doesn't hold the gameweek up); monthly awards once
the month (UK time) is over. Re-running is safe: rows are keyed (user, award, period) and recomputed.

  gw_winner    🥇 Gameweek winner         most points in a completed gameweek (ties share it)
  month_best   🏆 Player of the month     most points in a completed month (min 5 picks)
  month_shot   🎯 Exact score of the month the longest-priced exact score that month (correct-score price,
                                          or the fewest players on that pick when no price was stored)
  hat_trick    🔥 Hat-trick               3+ exact scores in one gameweek
  perfect      💯 Perfect week            correct result on every match of a gameweek (min 8)
  joker_hit    🃏 Joker jackpot           exact score on your joker
  lone_wolf    🐺 Lone wolf               the only pick on the whole site, bots and guests included, with a match's
                                          exact score (given as soon as the match finishes)
  top_week, top_month, top_season  Top of the Bots: more points than every bot in a completed gameweek,
                                          month or season (level with the top bot is not enough)
  beat_sim1 … beat_sim5  Beat SIM1 to SIM5: more points than every bot of that level in a completed gameweek
  sim1_slayer  🤖 Bot slayer              beat SIM1's average in 3 completed gameweeks in a row
  bots_5, bots_10  Bot basher, Bot master beat a bot level (any beat_simN) in 5 / 10 different gameweeks, not
                                          necessarily in a row; counted over all seasons
  lms_winner   🧍 Last one standing       won a game of Last Man Standing (rules in inc/lms.php)
  cup_winner   🏆 FA Cup winner           top of the FA Cup table (points, then exact scores; ties share it) once the
                                          final has finished. Cup picks count for this award and no other.
  shock        😲 Shock caller            right result that had a 1 in 4 chance or less (pre-kick-off price of 4 or more)
Given once each, the first time a player gets there:
  first_exact, joker_right, full_set (a home win, a draw and an away win right in a gameweek), exact_10 (10 exact scores),
  five_right, six_right (5 / 6 right in a gameweek), double_top (2 exact scores in a gameweek),
  regular (every match picked in 5 gameweeks),
  streak_5, streak_10 (a pick in 5 / 10 gameweeks in a row, same season)

Points for the gameweek/month awards are competition points (predictions.points, joker included);
the accuracy awards use the raw 5/3/0 rule from bin/scoring.py.
"""
import argparse, json, os, sqlite3, subprocess
from collections import defaultdict
from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo
from scoring import points as raw_points, POINTS_EXACT

DB = os.environ.get('PREDICTIONCOMP_DB', '/var/lib/predictioncomp/predictioncomp.sqlite')
BOT_LEVELS = {1: 'Expert', 2: 'Strong', 3: 'Standard', 4: 'Basic', 5: 'Random'}  # same words as inc/bot-name.php
UK = ZoneInfo('Europe/London')
FINAL = ('FT', 'AET', 'PEN')


def when(s):
    return datetime.fromisoformat(s.replace('Z', '+00:00')).astimezone(timezone.utc)


def label_score(h, a):
    return f'{h}–{a}'


def lms_games(gws, picks, now):
    """Finished Last Man Standing games, worked out by lms_winners.php."""
    seasons = {}
    for (season, gw), fs in gws.items():
        weeks = seasons.setdefault(season, {'weeks': {}, 'picks': {}})['weeks']
        live = [{k: f[k] for k in ('id', 'home', 'away', 'kickoff_utc', 'status', 'home_score', 'away_score')} for f in fs if f['status'] != 'SIM']
        if live:
            weeks[gw] = live
    for season, gw, uid, team in picks:
        if season in seasons:
            seasons[season]['picks'].setdefault(gw, {})[uid] = team
    seasons = {s: d for s, d in seasons.items() if d['picks']}
    if not seasons:
        return []
    helper = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'lms_winners.php')
    run = subprocess.run(['php', helper], input=json.dumps({'now': int(now.timestamp()), 'seasons': seasons}),
                         capture_output=True, text=True, timeout=60, check=True)
    return json.loads(run.stdout)


def compute(c, now):
    c.row_factory = sqlite3.Row
    fixtures = {r['id']: r for r in c.execute("""SELECT f.id,f.home,f.away,f.kickoff_utc,f.status,f.home_score,f.away_score,g.season,g.gameweek
        FROM fixtures f LEFT JOIN fixture_gameweeks g ON g.fixture_id=f.id""")}
    humans = {r['id']: r['display_name'] for r in c.execute('SELECT id,display_name FROM users WHERE COALESCE(is_bot,0)=0')}
    bots = {r['id'] for r in c.execute('SELECT id FROM users WHERE is_bot=1')}
    grades = {r['id']: r['g'] for r in c.execute('SELECT id,COALESCE(bot_grade,5) g FROM users WHERE is_bot=1')}
    sim1 = {r['id'] for r in c.execute('SELECT id FROM users WHERE is_bot=1 AND bot_grade=1')}
    preds = c.execute('SELECT user_id,fixture_id,home_score,away_score,COALESCE(points,0) points,joker FROM predictions').fetchall()
    prices = {}
    try:
        for r in c.execute('SELECT s.fixture_id,s.home_goals,s.away_goals,s.price,s.observed_at,f.kickoff_utc FROM fixture_score_odds s JOIN fixtures f ON f.id=s.fixture_id'):
            if when(r['observed_at']) < when(r['kickoff_utc']):
                prices[(r['fixture_id'], r['home_goals'], r['away_goals'])] = r['price']
    except sqlite3.OperationalError:
        pass

    results = {}  # pre-kick-off prices for home, draw, away
    try:
        for r in c.execute('SELECT o.fixture_id,o.home,o.draw,o.away,o.observed_at,o.fetched_at,f.kickoff_utc FROM fixture_odds o JOIN fixtures f ON f.id=o.fixture_id'):
            if max(when(r['observed_at']), when(r['fetched_at'])) < when(r['kickoff_utc']):
                results[r['fixture_id']] = {1: r['home'], 0: r['draw'], -1: r['away']}
    except sqlite3.OperationalError:
        pass

    def final(f):
        return f['status'] in FINAL and f['home_score'] is not None

    # completed gameweeks
    gws = defaultdict(list)
    for f in fixtures.values():
        if f['season'] is not None:
            gws[(f['season'], f['gameweek'])].append(f)
    complete = {}
    for key, fs in gws.items():
        middle = sorted(when(f['kickoff_utc']) for f in fs)[len(fs) // 2]  # one match brought forward or put back can't shift this
        window = [f for f in fs if when(f['kickoff_utc']) <= middle + timedelta(days=7)]
        if window and all(final(f) or f['status'] in ('PST', 'CANC', 'ABD') for f in window) and any(final(f) for f in window):
            complete[key] = [f['id'] for f in fs if final(f)]

    awards = []  # (user, award, period, label, detail, fixture_id)
    by_fixture_user = defaultdict(dict)
    for p in preds:
        by_fixture_user[p['fixture_id']][p['user_id']] = p

    def top_of_the_bots(award, period, name, fids):
        totals = defaultdict(int)
        for fid in fids:
            for uid, p in by_fixture_user[fid].items():
                totals[uid] += p['points']
        bot_best = max((v for u, v in totals.items() if u in bots), default=None)
        if bot_best is None:
            return
        for uid, v in totals.items():
            if uid in humans and v > bot_best:
                awards.append((uid, award, period, 'Top of the Bots', f'{name} · {v} pts, top bot {bot_best}', None))

    bot_weeks = defaultdict(list)  # user -> gameweeks (in order) in which they beat at least one bot level

    def beat_each_level(period, name, fids):
        beaten = set()
        totals = defaultdict(int)
        for fid in fids:
            for uid, p in by_fixture_user[fid].items():
                totals[uid] += p['points']
        for level in range(1, 6):
            best = max((v for u, v in totals.items() if grades.get(u) == level), default=None)
            for uid, v in totals.items():
                if best is not None and uid in humans and v > best:
                    beaten.add(uid)
                    awards.append((uid, f'beat_sim{level}', period, f'Beat the {BOT_LEVELS[level]} bots', f'{name} · {v} pts, best {BOT_LEVELS[level]} bot {best}', None))

        for uid in beaten:
            bot_weeks[uid].append((period, name))
            for need, key, label in ((5, 'bots_5', 'Bot basher'), (10, 'bots_10', 'Bot master')):
                if len(bot_weeks[uid]) == need:
                    awards.append((uid, key, period, label, f'Beat the bots in {need} gameweeks, reached in {name.lower()}', None))

    # lone wolf: nobody else on the site, bot or human, picked the right score
    for fid, f in fixtures.items():
        if final(f):
            right = [uid for uid, p in by_fixture_user[fid].items() if (p['home_score'], p['away_score']) == (f['home_score'], f['away_score'])]
            if len(right) == 1 and right[0] in humans and any(u in bots for u in by_fixture_user[fid]):
                awards.append((right[0], 'lone_wolf', f'fx:{fid}', '🐺 Lone wolf',
                               f"{f['home']} {label_score(f['home_score'], f['away_score'])} {f['away']} · 1 of {len(by_fixture_user[fid])} picks", fid))

    # match by match: firsts, runs and shock results
    seen = set()

    def once(uid, key, f, label, detail):
        if (uid, key) not in seen:
            seen.add((uid, key))
            awards.append((uid, key, f"gw:{f['season']}-{f['gameweek']}" if f['season'] is not None else f"fx:{f['id']}", label, detail, f['id']))

    exact_total = defaultdict(int)
    for f in sorted((f for f in fixtures.values() if final(f)), key=lambda f: (when(f['kickoff_utc']), f['id'])):
        side = (f['home_score'] > f['away_score']) - (f['home_score'] < f['away_score'])
        match = f"{f['home']} {label_score(f['home_score'], f['away_score'])} {f['away']}"
        for uid, p in by_fixture_user[f['id']].items():
            if uid not in humans:
                continue
            raw = raw_points(p['home_score'], p['away_score'], f['home_score'], f['away_score'])
            if not raw:
                continue
            if raw == POINTS_EXACT:
                exact_total[uid] += 1
                once(uid, 'first_exact', f, '⚽ Bullseye', match)
                if exact_total[uid] == 10:
                    once(uid, 'exact_10', f, '🔟 Perfect ten', f'10 exact scores, the tenth from {match}')
            if p['joker']:
                once(uid, 'joker_right', f, '😄 Joker joy', match)
            if (results.get(f['id'], {}).get(side) or 0) >= 4:
                awards.append((uid, 'shock', f"fx:{f['id']}", '😲 Shock caller', match, f['id']))

    # gameweek awards
    full_weeks = defaultdict(int)
    sim_week = {}  # (season,gw) -> SIM1 average points
    human_week = defaultdict(dict)  # (season,gw) -> {user: points}
    for key, fids in sorted(complete.items()):
        season, gw = key
        period = f'gw:{season}-{gw}'
        pts = defaultdict(int); exact = defaultdict(int); correct = defaultdict(int); picks = defaultdict(int)
        sim_tot = defaultdict(int); sides = defaultdict(set)
        for fid in fids:
            f = fixtures[fid]
            side = (f['home_score'] > f['away_score']) - (f['home_score'] < f['away_score'])
            for uid, p in by_fixture_user[fid].items():
                raw = raw_points(p['home_score'], p['away_score'], f['home_score'], f['away_score'])
                if uid in sim1:
                    sim_tot[uid] += p['points']
                if uid not in humans:
                    continue
                pts[uid] += p['points']; picks[uid] += 1
                exact[uid] += raw == POINTS_EXACT; correct[uid] += raw > 0
                if raw:
                    sides[uid].add(side)
                if p['joker'] and raw == POINTS_EXACT:
                    awards.append((uid, 'joker_hit', f'fx:{fid}', '🃏 Joker jackpot',
                                   f"{label_score(p['home_score'], p['away_score'])} on {f['home']} v {f['away']} · +{p['points']}", fid))
        top_of_the_bots('top_week', period, f'Gameweek {gw}', fids)
        beat_each_level(period, f'Gameweek {gw}', fids)
        sim_week[key] = (sum(sim_tot.values()) / len(sim_tot)) if sim_tot else None
        human_week[key] = dict(pts)
        if pts:
            best = max(pts.values())
            if best > 0:
                for uid, v in pts.items():
                    if v == best:
                        awards.append((uid, 'gw_winner', period, '🥇 Gameweek winner', f'Gameweek {gw} · {v} pts', None))
        for uid in picks:
            if exact[uid] >= 3:
                awards.append((uid, 'hat_trick', period, '🔥 Hat-trick', f'Gameweek {gw} · {exact[uid]} exact scores', None))
            week = {'season': season, 'gameweek': gw, 'id': None}
            if exact[uid] >= 2:
                once(uid, 'double_top', week, '✌️ Double top', f'Gameweek {gw} · {exact[uid]} exact scores')
            if len(sides[uid]) == 3:
                once(uid, 'full_set', week, '🧩 Full set', f'Gameweek {gw} · home win, draw and away win')
            if correct[uid] >= 6:
                once(uid, 'six_right', week, '🎲 Super six', f'Gameweek {gw} · {correct[uid]} right results')
            if correct[uid] >= 5:
                once(uid, 'five_right', week, '🖐️ High five', f'Gameweek {gw} · {correct[uid]} right results')
            if picks[uid] >= 8 and picks[uid] == len(fids):
                full_weeks[uid] += 1
                if full_weeks[uid] == 5:
                    once(uid, 'regular', week, '📅 Regular', f'Five full gameweeks, reached in gameweek {gw}')
            if picks[uid] >= 8 and picks[uid] == len(fids) and correct[uid] == picks[uid]:
                awards.append((uid, 'perfect', period, '💯 Perfect week', f'Gameweek {gw} · every result right ({picks[uid]}/{picks[uid]})', None))

    # Last Man Standing: keyed to the gameweek the game was won in
    try:
        picks = c.execute('SELECT season,gameweek,user_id,team FROM lms_picks ORDER BY saved_at,user_id').fetchall()
    except sqlite3.OperationalError:
        picks = []
    for g in lms_games(gws, [tuple(r) for r in picks], now):
        for uid in g['winners']:
            if uid in humans:
                shared = '' if len(g['winners']) == 1 else ', shared'
                awards.append((uid, 'lms_winner', f"gw:{g['season']}-{g['end']}", '🧍 Last one standing',
                               f"Game {g['game']} · beat {g['entrants'] - len(g['winners'])} in gameweek {g['end']}{shared}", None))

    # FA Cup: once the final has a result, the best real player in the cup table (same order as the page)
    try:
        cup = c.execute("""SELECT f.season,p.user_id,SUM(p.points) pts,SUM(COALESCE(p.points,0)=?) exact
            FROM cup_predictions p JOIN cup_fixtures f ON f.id=p.fixture_id
            WHERE f.season IN (SELECT season FROM cup_fixtures WHERE round=8 AND status<>'CANC' GROUP BY season
                               HAVING SUM(status NOT IN ('FT','AET','PEN') OR home_score IS NULL)=0)
            GROUP BY f.season,p.user_id""", (POINTS_EXACT,)).fetchall()
    except sqlite3.OperationalError:
        cup = []
    tables = defaultdict(dict)
    for season, uid, pts, exact in cup:
        if uid in humans and pts:
            tables[season][uid] = (pts, exact)
    for season, table in tables.items():
        best = max(table.values())
        winners = [uid for uid, score in table.items() if score == best]
        shared = '' if len(winners) == 1 else ', shared'
        for uid in winners:
            awards.append((uid, 'cup_winner', f'season:{season}', '🏆 FA Cup winner',
                           f'{season}/{(season + 1) % 100:02d} · {best[0]} pts{shared}', None))

    # playing streaks: a gameweek only breaks a run once all its matches have kicked off
    run = defaultdict(int)
    for (season, gw), fs in sorted(gws.items()):
        live = [f for f in fs if f['status'] not in ('PST', 'CANC', 'ABD', 'SIM')]
        if not any(when(f['kickoff_utc']) <= now for f in live):
            continue
        closed = all(when(f['kickoff_utc']) <= now for f in live) or (season, gw) in complete
        played = {uid for f in fs for uid in by_fixture_user[f['id']] if uid in humans}
        for uid in humans:
            if uid in played:
                run[(season, uid)] += 1
                for need, key, label in ((5, 'streak_5', '📈 On a run'), (10, 'streak_10', '🗓️ Never miss')):
                    if run[(season, uid)] == need:
                        once(uid, key, {'season': season, 'gameweek': gw, 'id': None}, label, f'{need} gameweeks in a row, reached in gameweek {gw}')
            elif closed:
                run[(season, uid)] = 0

    # SIM1 slayer: 3 completed gameweeks in a row above SIM1's average
    ordered = sorted(complete)
    streak = defaultdict(int)
    for key in ordered:
        s = sim_week.get(key)
        for uid in humans:
            v = human_week[key].get(uid)
            if s is not None and v is not None and v > s:
                streak[uid] += 1
                if streak[uid] == 3:
                    awards.append((uid, 'sim1_slayer', f'gw:{key[0]}-{key[1]}', '🤖 Bot slayer',
                                   f'Beat the Expert bots three gameweeks running (to gameweek {key[1]})', None))
                    streak[uid] = 0
            else:
                streak[uid] = 0

    # monthly awards (UK months that have ended)
    month_now = now.astimezone(UK).strftime('%Y-%m')
    months = defaultdict(list)
    for f in fixtures.values():
        if final(f):
            m = when(f['kickoff_utc']).astimezone(UK).strftime('%Y-%m')
            if m < month_now:
                months[m].append(f['id'])
    for m, fids in sorted(months.items()):
        period = f'month:{m}'
        name = datetime.strptime(m, '%Y-%m').strftime('%B %Y')
        top_of_the_bots('top_month', period, name, fids)
        pts = defaultdict(int); picks = defaultdict(int); shots = []
        for fid in fids:
            f = fixtures[fid]
            counts = defaultdict(int)
            for uid, p in by_fixture_user[fid].items():
                if uid in humans:
                    counts[(p['home_score'], p['away_score'])] += 1
            for uid, p in by_fixture_user[fid].items():
                if uid not in humans:
                    continue
                pts[uid] += p['points']; picks[uid] += 1
                if (p['home_score'], p['away_score']) == (f['home_score'], f['away_score']):
                    price = prices.get((fid, p['home_score'], p['away_score']))
                    shots.append((price or 0, -counts[(p['home_score'], p['away_score'])], uid, fid, p))
        eligible = {u: v for u, v in pts.items() if picks[u] >= 5}
        if eligible and max(eligible.values()) > 0:
            best = max(eligible.values())
            for uid, v in eligible.items():
                if v == best:
                    awards.append((uid, 'month_best', period, '🏆 Player of the month', f'{name} · {v} pts', None))
        if shots:
            top = max(shots, key=lambda s: (s[0], s[1]))
            price, neg, uid, fid, p = top
            f = fixtures[fid]
            how = f'at {price:.2f}' if price else (f'only {-neg} player' + ('' if -neg == 1 else 's') + ' picked it')
            awards.append((uid, 'month_shot', period, '🎯 Exact score of the month',
                           f"{name} · {label_score(p['home_score'], p['away_score'])} {f['home']} v {f['away']} ({how})", fid))

    # season award: all 38 gameweeks in and every match played (or called off for good)
    seasons = defaultdict(list)
    for (season, gw), fs in gws.items():
        seasons[season].append((gw, fs))
    for season, weeks in sorted(seasons.items()):
        fs = [f for _, week in weeks for f in week]
        if len(weeks) >= 38 and all(final(f) or f['status'] in ('CANC', 'ABD') for f in fs):
            top_of_the_bots('top_season', f'season:{season}', f'Season {season}/{(season + 1) % 100:02d}', [f['id'] for f in fs if final(f)])
    return awards


def main():
    ap = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    ap.add_argument('--dry-run', action='store_true')
    a = ap.parse_args()
    c = sqlite3.connect(DB, timeout=60)
    c.execute('PRAGMA busy_timeout=60000')
    awards = compute(c, datetime.now(timezone.utc))
    c.row_factory = None
    if a.dry_run:
        for x in awards:
            print(x)
        print(f'{len(awards)} awards (dry run)')
        return
    with c:
        keys = {(u, k, p) for u, k, p, *_ in awards}
        existing = {tuple(r) for r in c.execute('SELECT user_id,award,period FROM player_awards')}
        for row in existing - keys:  # e.g. a corrected result removed an award
            c.execute('DELETE FROM player_awards WHERE user_id=? AND award=? AND period=?', row)
        for u, k, p, label, detail, fid in awards:
            c.execute("""INSERT INTO player_awards(user_id,award,period,label,detail,fixture_id) VALUES(?,?,?,?,?,?)
                ON CONFLICT(user_id,award,period) DO UPDATE SET label=excluded.label,detail=excluded.detail,fixture_id=excluded.fixture_id""",
                      (u, k, p, label, detail, fid))
    print(f'awards: {len(awards)} current, {len(keys - existing)} new, {len(existing - keys)} removed')


if __name__ == '__main__':
    main()
