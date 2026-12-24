"""FA Cup bots: price matching, sensible picks, one price request a day, and nothing changed after kick-off."""
import os, sqlite3, sys, unittest
from datetime import datetime, timedelta, timezone
R = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, os.path.join(R, 'bin'))
import cup_bots as cb

NOW = datetime.now(timezone.utc)
iso = lambda d: (NOW + timedelta(days=d)).strftime('%Y-%m-%dT%H:%M:%SZ')


class Bots(unittest.TestCase):
    def setUp(self):
        self.db = sqlite3.connect(':memory:')
        with open(os.path.join(R, 'bin/migrations/2026-12-24-fa-cup.sql')) as f:
            self.db.executescript(f.read())
        self.db.executescript('CREATE TABLE sync_meta(key TEXT PRIMARY KEY,value TEXT,updated_at TEXT);CREATE TABLE users(id INTEGER PRIMARY KEY,is_bot INTEGER,bot_grade INTEGER)')
        self.db.executemany('INSERT INTO users VALUES(?,1,?)', [(i, 1) for i in (1, 9, 11, 14, 21)] + [(100 + i, 2 + i % 4) for i in range(20)])
        self.db.execute('INSERT INTO users VALUES(500,0,NULL)')
        self.db.executemany("INSERT INTO cup_fixtures(id,season,round,kickoff_utc,home,away) VALUES(?,2026,3,?,?,?)",
                            [(1, iso(5), 'Exeter City', 'Manchester City'), (2, iso(5), 'Barnet', 'York City'), (3, iso(-0.1), 'Wrexham', 'Watford'), (4, iso(5), 'Crewe Alexandra', 'Notts County')])
        self.db.execute('INSERT INTO cup_predictions(user_id,fixture_id,home_score,away_score) VALUES(500,1,4,4)')
        self.asked = 0

    def prices(self):
        self.asked += 1
        ev = lambda h, a, p: dict(home_team=h, away_team=a, commence_time=iso(5), bookmakers=[dict(key='x', title='X', markets=[dict(key='h2h', last_update=NOW.isoformat(), outcomes=[dict(name=h, price=p[0]), dict(name='Draw', price=p[1]), dict(name=a, price=p[2])])])])
        return [ev('Exeter City', 'Manchester City', (17, 8, 1.15)), ev('Barnet FC', 'York City FC', (1.4, 4.6, 7))], '300'

    def go(self):
        return cb.refresh_cup(self.db, [], lambda n: n, {'Manchester City'}, NOW, self.prices)

    def picks(self, fid, bots='1,9,11,14,21'):
        return self.db.execute(f'SELECT home_score,away_score FROM cup_predictions WHERE fixture_id=? AND user_id IN ({bots})', (fid,)).fetchall()

    def test_picks(self):
        self.assertEqual(self.go(), 75)
        self.assertEqual(self.db.execute('SELECT COUNT(*) FROM cup_odds').fetchone()[0], 2)
        self.assertTrue(all(h < a for h, a in self.picks(1))); self.assertTrue(all(h > a for h, a in self.picks(2)))
        self.assertEqual(len(self.picks(4)), 5)  # no prices yet: still a pick
        self.assertEqual(self.picks(3), [])  # already started
        self.assertEqual(self.picks(1, '500'), [(4, 4)])
        self.assertEqual(self.go(), 0); self.assertEqual(self.asked, 1)

    def test_goals_follow_prices(self):
        big = cb.goals_from(dict(home=26, draw=8.5, away=1.1)); even = cb.goals_from(dict(home=2.6, draw=3.3, away=2.6))
        self.assertGreater(big[1] - big[0], 1.7); self.assertAlmostEqual(*even, delta=.11); self.assertTrue(2 < sum(even) < 3.2)

    def test_low_credits_and_feed_down(self):
        self.db.execute("INSERT INTO sync_meta VALUES('odds_credits_remaining','12','')")
        self.assertEqual(self.go(), 75); self.assertEqual(self.asked, 0)
        self.db.execute('DELETE FROM sync_meta')
        def down(): raise OSError('x')
        cb.refresh_cup(self.db, [], lambda n: n, set(), NOW, down)


if __name__ == '__main__':
    unittest.main()
