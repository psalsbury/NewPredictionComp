"""Keep kick-off times up to date when matches are moved (TV picks, cup clashes, postponements).

The fixture list comes from the Premier League's "all 380 fixtures" article, which is not always updated when a
match moves, and refresh_published() skips kick-offs that are already in the past. Forest v Everton (19 Dec 2026)
was moved to the Sunday, but the site kept the Saturday time, locked predictions and waited for a result.

This check compares every unplayed fixture with the Premier League's own fantasy feed
(fantasy.premierleague.com/api/fixtures/, one request, all 380 matches, the same feed gameweeks.py uses).
If that feed fails, ESPN's scoreboard is used for the next few weeks instead.

- A new kick-off time in the future: the fixture moves to it (and a postponed fixture comes back as 'NS').
- A kick-off with no time in the fantasy feed: the match is postponed, so the fixture is marked 'PST'
  (results are not chased for it and players see "Postponed"). This only happens once the old kick-off is near.
- Finished, started or already-kicked-off matches are never moved.
"""
import json, urllib.request
from datetime import datetime, timedelta, timezone

import espn_scoreboard
from club_catalog import canonical, load_catalog

FPL = 'https://fantasy.premierleague.com/api/'
DONE = ('FT', 'AET', 'PEN', 'CANC', 'ABD', 'AWD', 'WO')
MAX_CHANGES = 40        # more than this in one go looks like a feed fault, so nothing is changed
ESPN_DAYS = (-3, 35)    # ESPN only answers one day per request, so it covers this window
PST_WITHIN = timedelta(days=3)


def _now():
    return datetime.now(timezone.utc)


def _iso(value):
    return datetime.fromisoformat(value.replace('Z', '+00:00'))


def _get(url, agent='PredictionComp kickoff check'):
    with urllib.request.urlopen(urllib.request.Request(url, headers={'User-Agent': agent}), timeout=20) as r:
        return json.load(r)


def fpl_kickoffs(db, season, catalog):
    """{(home, away): 'YYYY-MM-DDTHH:MM:SSZ' or None for postponed}, for matches not yet started."""
    fixtures = _get(FPL + 'fixtures/')
    teams = _get(FPL + 'bootstrap-static/')['teams']
    if len(fixtures) != 380 or len(teams) != 20:
        raise RuntimeError('fantasy feed incomplete')
    clubs = set(catalog['seasons'].get(str(season), []))
    names = {t['id']: canonical(t['name'], catalog) for t in teams}
    unknown = [tid for tid, name in names.items() if name not in clubs]
    remaining = clubs - set(names.values())
    if len(unknown) == len(remaining) == 1:  # same sole-abbreviation rule as gameweeks.py
        names[unknown[0]] = remaining.pop()
    if set(names.values()) != clubs or len(clubs) != 20:
        raise RuntimeError('fantasy feed team names cannot be matched')
    out = {}
    for f in fixtures:
        kick = f.get('kickoff_time')
        if kick and not f'{season}-07-01' <= kick < f'{season + 1}-07-01':
            raise RuntimeError('fantasy feed belongs to a different season')
        if f.get('started') or f.get('finished') or f.get('finished_provisional'):
            continue
        out[(names[f['team_h']], names[f['team_a']])] = _iso(kick).strftime('%Y-%m-%dT%H:%M:%SZ') if kick else None
    return out


def espn_kickoffs(catalog):
    """Same shape as fpl_kickoffs, from ESPN's scoreboard (scheduled matches only, never None)."""
    out = {}
    today = _now().date()
    for offset in range(ESPN_DAYS[0], ESPN_DAYS[1] + 1):
        data = espn_scoreboard.scoreboard((today + timedelta(days=offset)).isoformat(), 'PredictionComp kickoff check')
        for event in data.get('events', []):
            for comp in event.get('competitions', []):
                state = comp.get('status', event.get('status', {})).get('type', {})
                if state.get('name') != 'STATUS_SCHEDULED':
                    continue
                sides = {x.get('homeAway'): x for x in comp.get('competitors', [])}
                if 'home' not in sides or 'away' not in sides or not event.get('date'):
                    continue
                pair = (canonical(sides['home']['team']['displayName'], catalog),
                        canonical(sides['away']['team']['displayName'], catalog))
                out[pair] = _iso(event['date']).strftime('%Y-%m-%dT%H:%M:%SZ')
    return out


def check_kickoffs(db, season):
    """Move stored kick-offs to match the official feed. Returns a list of change descriptions."""
    catalog = load_catalog(db)
    try:
        official, source = fpl_kickoffs(db, season, catalog), 'fantasy'
    except (OSError, ValueError, KeyError, RuntimeError) as exc:
        print('kickoff_fantasy_unavailable', str(exc)[:160])
        official, source = espn_kickoffs(catalog), 'espn'
    now = _now()
    planned = []
    for fid, home, away, kick, status, hs, as_ in db.execute(
            'SELECT id,home,away,kickoff_utc,COALESCE(status,\'NS\'),home_score,away_score FROM fixtures '
            'WHERE kickoff_utc>=? AND kickoff_utc<?', (f'{season}-07-01', f'{season + 1}-07-01')).fetchall():
        if status in DONE or hs is not None or as_ is not None:
            continue
        pair = (canonical(home, catalog), canonical(away, catalog))
        if pair not in official:
            continue
        new = official[pair]
        old = _iso(kick)
        if new is None:
            if status != 'PST' and old - now <= PST_WITHIN:
                planned.append((fid, kick, 'PST', f'{home} v {away}: postponed (was {kick})'))
            continue
        if _iso(new) <= now:
            continue  # never move a match into the past
        if new != kick or status == 'PST':
            planned.append((fid, new, 'NS', f'{home} v {away}: {kick} -> {new}'))
    if len(planned) > MAX_CHANGES:
        print('kickoff_check_unavailable', f'{len(planned)} changes from {source} looks wrong; nothing changed')
        return []
    for fid, kick, status, _ in planned:
        db.execute('UPDATE fixtures SET kickoff_utc=?,status=?,updated_at=CURRENT_TIMESTAMP WHERE id=?', (kick, status, fid))
    for *_, note in planned:
        print('kickoff_moved', note)
    print('kickoff_check', source, 'changed', len(planned))
    return [note for *_, note in planned]


if __name__ == '__main__':
    # Dry run: show what would change, without saving.
    import sqlite3, sys
    from club_catalog import season_year
    conn = sqlite3.connect(sys.argv[1] if len(sys.argv) > 1 else '/var/lib/predictioncomp/predictioncomp.sqlite', timeout=30)
    check_kickoffs(conn, season_year())
    conn.rollback()
