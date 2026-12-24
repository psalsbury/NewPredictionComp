"""The bots' FA Cup picks (cup_predictions). Called by simulated_players.py after the league picks.

Same bots, levels and styles as the league. Form is only known for Premier League clubs, so the bookmakers'
prices carry most of the weight. Until a tie has prices, typical odds for that kind of tie stand in.
Prices cost one credit a day, and only while a tie is open and less than 3 weeks away."""
import json, math, re, sqlite3, urllib.parse, urllib.request
from datetime import datetime, timedelta, timezone

from bot_strategy import SCORES, Strategy, normalise, poisson_grid, result, when

KEY = '/etc/predictioncomp/odds-api.key'
MIN_CREDITS = 60
BOOKS = {'williamhill': 0, 'ladbrokes': 1, 'paddypower': 2, 'betfair_ex_uk': 3}
OPEN = "status='NS' AND julianday(kickoff_utc)>julianday('now')"


def simple(name):
    name = re.sub(r'\b(afc|fc)\b', '', name.lower().replace('&', 'and'))
    return re.sub(r'[^a-z]', '', name)


def fetch_prices():
    query = urllib.parse.urlencode(dict(apiKey=open(KEY).read().strip(), regions='uk', markets='h2h', oddsFormat='decimal', dateFormat='iso'))
    with urllib.request.urlopen('https://api.the-odds-api.com/v4/sports/soccer_fa_cup/odds/?' + query, timeout=20) as r:
        return json.load(r), r.headers.get('x-requests-remaining', '')


def save_prices(db, now, get=fetch_prices):
    db.execute("""CREATE TABLE IF NOT EXISTS cup_odds(fixture_id INTEGER PRIMARY KEY, bookmaker TEXT NOT NULL, home REAL NOT NULL, draw REAL NOT NULL,
        away REAL NOT NULL, observed_at TEXT NOT NULL, fetched_at TEXT NOT NULL)""")
    meta = dict(db.execute("SELECT key,value FROM sync_meta WHERE key IN ('cup_odds_day','odds_credits_remaining')"))
    left = meta.get('odds_credits_remaining', '')
    soon = db.execute(f"SELECT 1 FROM cup_fixtures WHERE {OPEN} AND julianday(kickoff_utc)<julianday('now','+21 days')").fetchone()
    if not soon or meta.get('cup_odds_day') == now.date().isoformat() or (left.isdigit() and int(left) < MIN_CREDITS):
        return 0
    keep = "INSERT INTO sync_meta(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value,updated_at=CURRENT_TIMESTAMP"
    db.execute(keep, ('cup_odds_day', now.date().isoformat()))
    db.commit()
    try:
        events, left = get()
    except (OSError, ValueError) as exc:
        print('cup_odds_unavailable', type(exc).__name__)  # never the address: it holds the key
        return 0
    if str(left).replace('.', '', 1).isdigit():
        db.execute(keep, ('odds_credits_remaining', str(int(float(left)))))
    ties = {(simple(h), simple(a)): (fid, when(k)) for fid, h, a, k in db.execute(f'SELECT id,home,away,kickoff_utc FROM cup_fixtures WHERE {OPEN}')}
    saved = 0
    for event in events:
        home, away = event['home_team'], event['away_team']
        fid, kick = ties.get((simple(home), simple(away)), (None, None))
        if fid is None or abs(when(event['commence_time']) - kick) > timedelta(days=1):
            continue
        for book in sorted(event.get('bookmakers', []), key=lambda b: (BOOKS.get(b['key'], 10), b['key'])):
            market = next((m for m in book.get('markets', []) if m['key'] == 'h2h'), None)
            price = {o['name']: float(o['price']) for o in market['outcomes']} if market else {}
            row = [price.get(home, 0), price.get('Draw', 0), price.get(away, 0)]
            if all(math.isfinite(p) and p > 1 for p in row):
                db.execute('INSERT OR REPLACE INTO cup_odds VALUES(?,?,?,?,?,?,?)', (fid, book['title'], *row, market.get('last_update') or book.get('last_update') or now.isoformat(), now.isoformat()))
                saved += 1
                break
    db.commit()
    print('cup_odds_saved', saved, 'of', len(events), 'credits', left)
    return saved


def stand_in(home_top, away_top):
    """Rough win/draw/win odds by division, used only until real prices are out."""
    return {(1, 0): (1.35, 5.0, 8.5), (0, 1): (5.0, 4.2, 1.6)}.get((home_top, away_top), (2.2, 3.4, 3.2))


def goals_from(price):
    """The expected goals for each side that best explain win/draw/win prices, so a 1.10 favourite is expected to win well."""
    want = normalise([1 / price[k] for k in ('away', 'draw', 'home')])
    def miss(means):
        grid = [0.0, 0.0, 0.0]
        for (h, a), p in zip(SCORES, poisson_grid(*means)):
            grid[result(h, a) + 1] += p
        return sum((g - w) ** 2 for g, w in zip(grid, want))
    best = min(((h / 4, a / 4) for h in range(1, 16) for a in range(1, 16)), key=miss)
    return min(((best[0] + h / 20, best[1] + a / 20) for h in range(-2, 3) for a in range(-2, 3)), key=miss)


class CupModel(Strategy):
    """The league model, with goals taken from the prices for ties where a club has no form on record."""
    means = {}

    def expectations(self, home, away, cutoff):
        return self.means.get((home, away)) or super().expectations(home, away, cutoff)

    def persona_expectations(self, cfg, home, away, cutoff):
        return self.means.get((home, away)) or super().persona_expectations(cfg, home, away, cutoff)


def refresh_cup(db, matches, canonical, top_clubs, now=None, get=fetch_prices):
    """Writes every bot's pick for each open tie. Started ties and people's picks are never touched. Returns picks changed."""
    now = now or datetime.now(timezone.utc)
    if not db.execute("SELECT 1 FROM sqlite_master WHERE name='cup_fixtures'").fetchone():
        return 0
    save_prices(db, now, get)
    ties = db.execute(f'SELECT id,kickoff_utc,home,away FROM cup_fixtures WHERE {OPEN}').fetchall()
    if not ties:
        return 0
    stored = {r[0]: r[1:] for r in db.execute('SELECT fixture_id,home,draw,away,observed_at,fetched_at FROM cup_odds')}
    odds, mixed = {}, set()
    for fid, kick, home, away in ties:
        h, a = canonical(home), canonical(away)
        inside = (int(h in top_clubs), int(a in top_clubs))
        if inside != (1, 1):
            mixed.add(fid)  # at least one club with no form on record
        price = stored.get(fid)
        if price:
            odds[fid] = dict(home=price[0], draw=price[1], away=price[2], observed_at=price[3], fetched_at=price[4])
        elif fid in mixed:
            s = stand_in(*inside)
            odds[fid] = dict(home=s[0], draw=s[1], away=s[2], observed_at=now.isoformat(), fetched_at=now.isoformat())
    model = CupModel(matches, odds, now)
    model.means = {(canonical(h), canonical(a)): goals_from(odds[fid]) for fid, _, h, a in ties if fid in mixed}
    bots = db.execute('SELECT id,bot_grade FROM users WHERE is_bot=1 ORDER BY id').fetchall()
    changed = 0
    for fid, kick, home, away in ties:
        h, a = canonical(home), canonical(away)
        for uid, grade in bots:
            pick = model.predict(grade, uid, fid, h, a, kick)
            changed += db.execute(f"""INSERT INTO cup_predictions(user_id,fixture_id,home_score,away_score) SELECT ?,id,?,? FROM cup_fixtures WHERE id=? AND {OPEN}
                ON CONFLICT(user_id,fixture_id) DO UPDATE SET home_score=excluded.home_score,away_score=excluded.away_score,saved_at=CURRENT_TIMESTAMP
                WHERE home_score<>excluded.home_score OR away_score<>excluded.away_score""", (uid, *pick, fid)).rowcount
    db.commit()
    print('cup_bot_picks_changed', changed, 'ties', len(ties), 'priced', len([t for t in ties if t[0] in stored]))
    return changed
