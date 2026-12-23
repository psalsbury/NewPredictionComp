"""BookiesFavourite (one Expert bot) always picks the bookmakers' favourite score: the shortest correct-score price.

simulated_players.py makes its picks with the other bots; sync_competition.py also calls follow_favourites()
right after new prices are saved, so its pick follows the last price before kick-off."""

BOOKIE = 21  # users.id, so a rename changes nothing
CLOSED = ('FT', 'AET', 'PEN', 'PST', 'CANC', 'ABD', 'AWD', 'WO', 'SUSP')

def favourite_score(prices):
    """prices: {(home, away): decimal price}. Ties go to the lower score, as pcScoreModelBuild does in inc/score-odds.php."""
    usable = [(price, score) for score, price in prices.items() if price > 1]
    return min(usable)[1] if usable else None

def follow_favourites(db):
    """Move the bot's pick to the current favourite on every match that has prices and hasn't started. Returns picks changed."""
    marks = ','.join('?' * len(CLOSED))
    prices = {}
    for fid, h, a, price in db.execute(f"""SELECT s.fixture_id,s.home_goals,s.away_goals,s.price FROM fixture_score_odds s
        JOIN fixtures f ON f.id=s.fixture_id WHERE julianday(f.kickoff_utc)>julianday('now') AND COALESCE(f.status,'NS') NOT IN ({marks})
        AND julianday(s.observed_at)<julianday(f.kickoff_utc)""", CLOSED):
        prices.setdefault(fid, {})[(int(h), int(a))] = float(price)
    changed = 0
    for fid, grid in prices.items():
        score = favourite_score(grid)
        if score:
            changed += db.execute("""UPDATE predictions SET home_score=?,away_score=?,saved_at=CURRENT_TIMESTAMP WHERE user_id=? AND fixture_id=?
                AND (home_score<>? OR away_score<>?) AND EXISTS(SELECT 1 FROM users WHERE id=? AND is_bot=1)
                AND EXISTS(SELECT 1 FROM fixtures WHERE id=? AND julianday(kickoff_utc)>julianday('now'))""",
                (*score, BOOKIE, fid, *score, BOOKIE, fid)).rowcount
    if changed: db.commit(); print('bookie_picks_changed', changed)
    return changed
