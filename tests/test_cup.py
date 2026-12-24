"""FA Cup sync: reading the feed, results after extra time and penalties, points, and no needless fetching."""
import os, sqlite3, sys, unittest
from datetime import datetime, timedelta, timezone
R = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, os.path.join(R, 'bin'))
import cup_sync as cup

NOW = datetime(2027, 1, 9, 16, 0, tzinfo=timezone.utc)


def event(i, name='STATUS_SCHEDULED', state='pre', h='0', a='0', date='2027-01-09T15:00Z', home='Barnet', away='York City', pens=(None, None), slug='third-round'):
    team = lambda side, n, s, p, t: {'homeAway': side, 'score': s, 'shootoutScore': p, 'team': {'id': str(t), 'displayName': n, 'logo': 'https://a.espncdn.com/i/x.png'}}
    return {'id': str(i), 'date': date, 'season': {'year': 2026, 'slug': slug}, 'competitions': [{'competitors': [team('home', home, h, pens[0], 1), team('away', away, a, pens[1], 2)],
            'status': {'displayClock': "61'", 'type': {'name': name, 'state': state, 'completed': state == 'post'}}}]}


class Cup(unittest.TestCase):
    def setUp(self):
        self.c = sqlite3.connect(':memory:')
        self.c.executescript(open(os.path.join(R, 'bin/migrations/2026-12-24-fa-cup.sql')).read())
        self.c.execute('CREATE TABLE sync_meta(key TEXT PRIMARY KEY,value TEXT NOT NULL,updated_at TEXT)')
        self.asked = []

    def go(self, events, now=NOW):
        cup.run(self.c, now, lambda d: self.asked.append(d) or events)

    def row(self, i):
        return self.c.execute('SELECT home_score,away_score,status,home_pens,away_pens FROM cup_fixtures WHERE id=?', (i,)).fetchone()

    def test_fetches_only_when_needed(self):
        self.go([event(1, date='2027-01-10T15:00Z')])
        self.assertEqual(self.asked, ['202701', '202702'])
        self.go([], NOW + timedelta(minutes=1)); self.assertEqual(len(self.asked), 2)
        self.go([], NOW + timedelta(days=1)); self.assertEqual(len(self.asked), 4)
        self.go([], NOW + timedelta(days=1, minutes=1)); self.assertEqual(self.asked[-1], '20270110')

    def test_january_covers_december_31(self):
        self.go([], datetime(2026, 12, 31, tzinfo=timezone.utc)); self.assertEqual(self.asked, ['202612', '202701'])

    def test_results_and_points(self):
        self.go([event(i) for i in (1, 2, 3, 4)])
        self.c.executemany('INSERT INTO cup_predictions(user_id,fixture_id,home_score,away_score) VALUES(?,?,?,?)', [(1, 1, 2, 1), (1, 2, 1, 1), (1, 3, 2, 2), (2, 1, 1, 0), (2, 2, 2, 1), (1, 4, 1, 0)])
        self.go([event(1, 'STATUS_FULL_TIME', 'post', '2', '1'), event(2, 'STATUS_FINAL_PEN', 'post', '2', '2', pens=(3, 5)), event(3, 'STATUS_FINAL_AET', 'post', '2', '4'), event(4, 'STATUS_SECOND_HALF', 'in', '1', '0')])
        self.assertEqual(self.row(1), (2, 1, 'FT', None, None)); self.assertEqual(self.row(2), (2, 2, 'PEN', 3, 5)); self.assertEqual(self.row(3)[2], 'AET')
        pts = {(u, f): p for u, f, p in self.c.execute('SELECT user_id,fixture_id,points FROM cup_predictions')}
        self.assertEqual(pts, {(1, 1): 5, (1, 2): 3, (1, 3): 0, (2, 1): 3, (2, 2): 0, (1, 4): None})
        self.assertEqual(self.row(4)[2], 'LIVE')
        cup.save(self.c, cup.parse(event(1))); self.assertEqual(self.row(1)[2], 'FT')  # stale answer ignored
        cup.save(self.c, cup.parse(event(1, 'STATUS_FULL_TIME', 'post', '2', '2'))); cup.score(self.c)  # corrected score
        self.assertEqual(self.c.execute('SELECT points FROM cup_predictions WHERE user_id=1 AND fixture_id=1').fetchone()[0], 0)

    def test_skips_unknown_opponents_and_early_rounds(self):
        self.go([event(1, away='Hull City/Brentford'), event(2, away='TBD'), event(3, slug='second-round'), {'id': '4'}])
        self.assertEqual(self.c.execute('SELECT COUNT(*) FROM cup_fixtures').fetchone()[0], 0)

    def test_postponed(self):
        self.go([event(1, 'STATUS_POSTPONED', 'post')]); self.assertEqual(self.row(1)[2], 'PST')
        cup.save(self.c, cup.parse(event(1, date='2027-01-19T19:45Z'))); self.assertEqual(self.row(1)[2], 'NS')

    def test_feed_down(self):
        def down(d): raise OSError('403')
        cup.run(self.c, NOW, down)


if __name__ == '__main__':
    unittest.main()
