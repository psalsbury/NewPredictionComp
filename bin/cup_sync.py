"""FA Cup fixtures, live scores and points (tables cup_fixtures and cup_predictions). Called every minute by live_scores.py.

The network is used only when the fixture list is 3 hours old, or a tie has kicked off and has no result yet.
The score is the one at the end of the match: extra time counts, a penalty shoot-out doesn't (it stays a draw).
"""
import json, os, urllib.parse, urllib.request
from datetime import datetime, timedelta, timezone

from espn_scoreboard import HOSTS
from scoring import points as score_points

PATH = '/apis/site/v2/sports/soccer/eng.fa/scoreboard'
ROUNDS = {'third-round': 3, 'fourth-round': 4, 'fifth-round': 5, 'quarterfinals': 6, 'semifinals': 7, 'final': 8}
FINAL = {'STATUS_FULL_TIME': 'FT', 'STATUS_FINAL_AET': 'AET', 'STATUS_FINAL_PEN': 'PEN'}
OFF = {'STATUS_POSTPONED': 'PST', 'STATUS_CANCELED': 'CANC', 'STATUS_ABANDONED': 'ABD', 'STATUS_SUSPENDED': 'PST'}
REFRESH_HOURS = 3


def fetch(dates):
    errors = []
    for host in HOSTS:
        url = f'https://{host}{PATH}?' + urllib.parse.urlencode({'dates': dates, 'limit': 100})
        try:
            with urllib.request.urlopen(urllib.request.Request(url, headers={'User-Agent': 'PredictionComp results'}), timeout=15) as r:
                data = json.load(r)
            if isinstance(data, dict) and 'events' in data:
                return data['events']
            errors.append(f'{host}: no events')
        except (OSError, ValueError) as exc:
            errors.append(f'{host}: {exc}')
    raise OSError('; '.join(errors))


def parse(event):
    """One tie as a dict, or None if it isn't a third-round-or-later tie between two known clubs."""
    season = event.get('season') or {}
    rnd = ROUNDS.get(season.get('slug'))
    comp = (event.get('competitions') or [{}])[0]
    teams = {t.get('homeAway'): t for t in comp.get('competitors', [])}
    if not rnd or 'home' not in teams or 'away' not in teams:
        return None
    out = {'id': int(event['id']), 'season': int(season['year']), 'round': rnd}
    out['kickoff'] = datetime.fromisoformat(event['date'].replace('Z', '+00:00')).astimezone(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
    for side in ('home', 'away'):
        team = teams[side].get('team') or {}
        name = (team.get('displayName') or '').strip()
        # Before a replayed or undecided tie the feed shows "TBD", "A/B" or "Winner of ...".
        if not name or '/' in name or name.upper().startswith(('TBD', 'TBC', 'WINNER')) or int(team.get('id') or -1) < 0:
            return None
        logo = str(team.get('logo') or '')
        out[side] = name
        out[side + '_logo'] = logo if logo.startswith('https://a.espncdn.com/') else None
        out[side + '_score'] = out[side + '_pens'] = None
    st = comp.get('status') or event.get('status') or {}
    kind = st.get('type') or {}
    name, out['status'], out['clock'] = kind.get('name', ''), 'NS', None
    if name in OFF:
        out['status'] = OFF[name]
        return out
    if kind.get('state') not in ('in', 'post'):
        return out
    if kind.get('state') == 'post' and (kind.get('completed') is not True or name not in FINAL):
        return out if name not in FINAL else None
    for side in ('home', 'away'):
        score = str(teams[side].get('score', ''))
        if not score.isdigit():
            return None
        out[side + '_score'] = int(score)
        pens = teams[side].get('shootoutScore')
        if name == 'STATUS_FINAL_PEN' and pens is not None:
            out[side + '_pens'] = int(pens)
    if name in FINAL:
        out['status'] = FINAL[name]
    else:
        out['status'] = 'LIVE'
        out['clock'] = ('HT' if name == 'STATUS_HALFTIME' else (st.get('displayClock') or 'Live').strip())[:12]
    return out


def save(c, t):
    old = c.execute('SELECT status FROM cup_fixtures WHERE id=?', (t['id'],)).fetchone()
    if old and old[0] in ('FT', 'AET', 'PEN') and t['status'] in ('NS', 'LIVE'):
        return 0  # a stale answer never undoes a result
    c.execute("""INSERT INTO cup_fixtures(id,season,round,kickoff_utc,home,away,home_logo,away_logo,home_score,away_score,status,clock,home_pens,away_pens)
        VALUES(:id,:season,:round,:kickoff,:home,:away,:home_logo,:away_logo,:home_score,:away_score,:status,:clock,:home_pens,:away_pens)
        ON CONFLICT(id) DO UPDATE SET season=excluded.season,round=excluded.round,kickoff_utc=excluded.kickoff_utc,home=excluded.home,away=excluded.away,
        home_logo=excluded.home_logo,away_logo=excluded.away_logo,home_score=excluded.home_score,away_score=excluded.away_score,status=excluded.status,
        clock=excluded.clock,home_pens=excluded.home_pens,away_pens=excluded.away_pens,updated_at=CURRENT_TIMESTAMP""", t)
    return 1


def score(c):
    c.execute("""UPDATE cup_predictions SET points=NULL WHERE points IS NOT NULL AND fixture_id NOT IN
        (SELECT id FROM cup_fixtures WHERE status IN ('FT','AET','PEN') AND home_score IS NOT NULL)""")
    for uid, fid, ph, pa, pts, h, a in c.execute("""SELECT p.user_id,p.fixture_id,p.home_score,p.away_score,p.points,f.home_score,f.away_score
            FROM cup_predictions p JOIN cup_fixtures f ON f.id=p.fixture_id
            WHERE f.status IN ('FT','AET','PEN') AND f.home_score IS NOT NULL AND f.away_score IS NOT NULL""").fetchall():
        new = score_points(ph, pa, h, a)
        if new != pts:
            c.execute('UPDATE cup_predictions SET points=? WHERE user_id=? AND fixture_id=?', (new, uid, fid))


def run(c, now=None, get=fetch):
    now = now or datetime.now(timezone.utc)
    last = c.execute("SELECT value FROM sync_meta WHERE key='cup_refresh'").fetchone()
    wanted = []
    if not last or now - datetime.fromisoformat(last[0]) >= timedelta(hours=REFRESH_HOURS):
        # Record the attempt first, so a feed that is down is asked again in 3 hours, not every minute.
        c.execute("INSERT INTO sync_meta(key,value) VALUES('cup_refresh',?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=CURRENT_TIMESTAMP", (now.isoformat(),))
        c.commit()
        following = (now.replace(day=1) + timedelta(days=32))
        wanted = [now.strftime('%Y%m'), following.strftime('%Y%m')]
    stamp = lambda d: d.strftime('%Y-%m-%dT%H:%M:%SZ')
    days = [r[0].replace('-', '') for r in c.execute("""SELECT DISTINCT substr(kickoff_utc,1,10) FROM cup_fixtures
        WHERE kickoff_utc<=? AND kickoff_utc>=? AND status IN ('NS','LIVE')""", (stamp(now + timedelta(minutes=1)), stamp(now - timedelta(hours=5))))]
    wanted += [d for d in days if d[:6] not in wanted]
    if not wanted:
        return 0
    saved = 0
    for dates in wanted:
        try:
            events = get(dates)
        except OSError as exc:
            print('cup_unavailable', dates, str(exc)[:200])
            continue
        for event in events:
            try:
                tie = parse(event)
            except (KeyError, ValueError, TypeError) as exc:
                print('cup_tie_skipped', event.get('id'), type(exc).__name__)
                continue
            if tie:
                saved += save(c, tie)
    score(c)
    c.commit()
    print('cup_ties_saved', saved)
    return saved
