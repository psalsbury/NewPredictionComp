"""Top of the Bots: awarded only for outscoring every bot over a finished gameweek, month or season."""
import os, sqlite3, sys, unittest
from datetime import datetime, timezone
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'bin'))
from awards import compute

ME, MATE, BOT_A, BOT_B = 1, 2, 11, 12


def db(rows, last_status='FT', weeks=2):
    """rows: {fixture: {user: points}}. Fixture n is in gameweek n, September 2026 onwards."""
    c = sqlite3.connect(':memory:')
    c.executescript("""CREATE TABLE users(id INTEGER,display_name TEXT,is_bot INTEGER,bot_grade INTEGER);
      CREATE TABLE fixtures(id INTEGER,home TEXT,away TEXT,kickoff_utc TEXT,status TEXT,home_score INTEGER,away_score INTEGER);
      CREATE TABLE fixture_gameweeks(fixture_id INTEGER,season INTEGER,gameweek INTEGER);
      CREATE TABLE predictions(user_id INTEGER,fixture_id INTEGER,home_score INTEGER,away_score INTEGER,points INTEGER,joker INTEGER);""")
    c.executemany('INSERT INTO users VALUES(?,?,?,?)', [(ME, 'Me', 0, None), (MATE, 'Mate', 0, None), (BOT_A, 'A', 1, 1), (BOT_B, 'B', 1, 5)])
    for n in range(1, weeks + 1):
        done = n < weeks or last_status == 'FT'
        c.execute('INSERT INTO fixtures VALUES(?,?,?,?,?,?,?)', (n, 'H', 'A', f'2026-09-{n % 28 + 1:02d}T15:00:00Z', 'FT' if done else last_status, 9 if done else None, 9 if done else None))
        c.execute('INSERT INTO fixture_gameweeks VALUES(?,2026,?)', (n, n))
        for u, p in rows.get(n, {}).items():
            c.execute('INSERT INTO predictions VALUES(?,?,0,1,?,0)', (u, n, p))
    return c


def top(c, now='2026-10-05'):
    return {(u, k, p) for u, k, p, *_ in compute(c, datetime.fromisoformat(now).replace(tzinfo=timezone.utc)) if k.startswith('top_')}


class TopOfTheBots(unittest.TestCase):
    def test_beating_every_bot(self):
        got = top(db({1: {ME: 10, MATE: 6, BOT_A: 5, BOT_B: 8}, 2: {ME: 0, BOT_A: 3, BOT_B: 0}}))
        self.assertEqual(got, {(ME, 'top_week', 'gw:2026-1'), (ME, 'top_month', 'month:2026-09')})

    def test_level_with_the_top_bot_is_not_enough(self):
        self.assertEqual(top(db({1: {ME: 8, BOT_A: 8, BOT_B: 1}, 2: {ME: 3, BOT_A: 3}})), set())

    def test_two_players_can_share_it(self):
        got = top(db({1: {ME: 9, MATE: 6, BOT_A: 5}, 2: {BOT_A: 9}}))
        self.assertEqual(got, {(ME, 'top_week', 'gw:2026-1'), (MATE, 'top_week', 'gw:2026-1')})

    def test_no_bots_no_award(self):
        self.assertEqual(top(db({1: {ME: 10}, 2: {ME: 5}})), set())

    def test_month_waits_until_it_ends(self):
        got = top(db({1: {ME: 10, BOT_A: 5}, 2: {ME: 5, BOT_A: 3}}), now='2026-09-20')
        self.assertNotIn((ME, 'top_month', 'month:2026-09'), got)

    def test_season_needs_all_38_gameweeks_finished(self):
        rows = {n: {ME: 5, BOT_A: 3, BOT_B: 0} for n in range(1, 39)}
        self.assertIn((ME, 'top_season', 'season:2026'), top(db(rows, weeks=38)))
        self.assertNotIn((ME, 'top_season', 'season:2026'), top(db(rows, last_status='NS', weeks=38)))
        self.assertNotIn((ME, 'top_season', 'season:2026'), top(db(rows, last_status='PST', weeks=38)))
        self.assertNotIn((ME, 'top_season', 'season:2026'), top(db(rows, weeks=37)))


def levels(c):
    return {(u, k, p) for u, k, p, *_ in compute(c, datetime(2026, 10, 5, tzinfo=timezone.utc)) if k.startswith('beat_sim')}


class BeatEachLevel(unittest.TestCase):
    """BOT_A is SIM1 and BOT_B is SIM5."""
    def test_each_level_is_judged_on_its_own(self):
        got = levels(db({1: {ME: 6, MATE: 9, BOT_A: 8, BOT_B: 3}, 2: {BOT_A: 3}}))
        self.assertEqual(got, {(ME, 'beat_sim5', 'gw:2026-1'), (MATE, 'beat_sim5', 'gw:2026-1'), (MATE, 'beat_sim1', 'gw:2026-1')})

    def test_level_on_points_is_not_enough(self):
        self.assertEqual(levels(db({1: {ME: 8, BOT_A: 8, BOT_B: 8}, 2: {}})), set())

    def test_must_beat_every_bot_of_the_level(self):
        c = db({1: {ME: 6, BOT_A: 5, 13: 7}, 2: {}})
        c.execute("INSERT INTO users VALUES(13,'C',1,1)")
        self.assertEqual(levels(c), set())

    def test_waits_for_the_gameweek_to_finish(self):
        self.assertEqual(levels(db({2: {ME: 6, BOT_A: 1}}, last_status='NS')), set())



class LoneWolf(unittest.TestCase):
    """Every match in db() ends the same way; picks are set by hand here."""
    def wolves(self, picks):
        c = db({1: {u: 0 for u in picks}, 2: {}})
        f = c.execute('SELECT f.id,f.home_score h,f.away_score a FROM fixtures f JOIN predictions p ON p.fixture_id=f.id LIMIT 1').fetchone()
        for u, right in picks.items():
            c.execute('UPDATE predictions SET home_score=?,away_score=? WHERE user_id=? AND fixture_id=?', (f[1] + (not right), f[2], u, f[0]))
        return {x[0] for x in compute(c, datetime(2026, 10, 5, tzinfo=timezone.utc)) if x[1] == 'lone_wolf'}

    def test_only_correct_pick_wins(self):
        self.assertEqual(self.wolves({ME: True, MATE: False, BOT_A: False}), {ME})

    def test_a_bot_with_the_same_score_stops_it(self):
        self.assertEqual(self.wolves({ME: True, BOT_A: True}), set())

    def test_another_player_with_the_same_score_stops_it(self):
        self.assertEqual(self.wolves({ME: True, MATE: True, BOT_A: False}), set())

    def test_bots_never_win_it(self):
        self.assertEqual(self.wolves({ME: False, BOT_A: True}), set())


if __name__ == '__main__':
    unittest.main()
