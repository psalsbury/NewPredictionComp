"""The published article never undoes a moved kick-off, and a postponed match is never shown as full time."""
import json, os, sqlite3, sys, tempfile, time, unittest
from datetime import datetime, timedelta, timezone
from unittest import mock
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'bin'))
_cache = tempfile.TemporaryDirectory()
os.environ['PREDICTIONCOMP_CLUB_CACHE'] = os.path.join(_cache.name, 'clubs.json')  # an empty club list: nothing live is read
with open(os.environ['PREDICTIONCOMP_CLUB_CACHE'], 'w') as f:
    json.dump({'generated_at': time.time(), 'clubs': {}, 'aliases': {}, 'seasons': {}}, f)
import gameweeks, live_scores, sync_competition as sync


class Kickoffs(unittest.TestCase):
    def test_article_adds_but_never_moves(self):
        c = sqlite3.connect(':memory:')
        c.execute('CREATE TABLE fixtures(id INTEGER PRIMARY KEY,external_id INTEGER,round TEXT,kickoff_utc TEXT,home TEXT,away TEXT,status TEXT,updated_at TEXT)')
        c.execute("INSERT INTO fixtures VALUES(1,900000001,'','2098-12-20T16:30:00Z','A','B','NS','')")
        article = {('A', 'B'): '2098-12-19T15:00:00Z', ('B', 'A'): '2099-03-01T15:00:00Z'}
        with mock.patch.object(sync, 'published_fixtures', lambda *a: article), mock.patch.object(sync, 'register_team', lambda *a: None), \
             mock.patch.object(sync, 'canonical', lambda n: n), mock.patch.object(gameweeks, 'refresh_gameweeks', lambda *a: None):
            self.assertEqual(sync.refresh_published(c, 2098), 1)
        self.assertEqual(c.execute('SELECT home,kickoff_utc FROM fixtures ORDER BY id').fetchall(), [('A', '2098-12-20T16:30:00Z'), ('B', '2099-03-01T15:00:00Z')])

    def live(self, name, completed):
        path = f'/tmp/pc-live-test-{os.getpid()}.sqlite'
        self.addCleanup(lambda: os.path.exists(path) and os.unlink(path))
        kick = datetime.now(timezone.utc) - timedelta(minutes=100)
        c = sqlite3.connect(path)
        c.executescript('DROP TABLE IF EXISTS fixtures;DROP TABLE IF EXISTS live_scores;DROP TABLE IF EXISTS sync_meta;CREATE TABLE fixtures(id INTEGER PRIMARY KEY,home TEXT,away TEXT,kickoff_utc TEXT,status TEXT);CREATE TABLE sync_meta(key TEXT PRIMARY KEY,value TEXT,updated_at TEXT)')
        c.execute("INSERT INTO fixtures VALUES(1,'A','B',?,'NS')", (kick.strftime('%Y-%m-%dT%H:%M:%SZ'),)); c.commit(); c.close()
        side = lambda where, team: {'homeAway': where, 'score': '0', 'team': {'displayName': team}}
        event = {'competitions': [{'status': {'type': {'name': name, 'state': 'post', 'completed': completed}}, 'competitors': [side('home', 'A'), side('away', 'B')]}]}
        with mock.patch.object(live_scores, 'DB', path), mock.patch.object(live_scores, 'scoreboard', lambda *a, **k: {'events': [event]}), \
             mock.patch.object(live_scores, 'load_catalog', lambda: {}), mock.patch.object(live_scores, 'catalog_name', lambda n, c: n), \
             mock.patch.dict(sys.modules, {'cup_sync': mock.Mock()}):
            live_scores.main()
        c = sqlite3.connect(path); rows = c.execute('SELECT home_score,away_score,clock FROM live_scores').fetchall(); c.close()
        return rows

    def test_full_time_is_shown(self):
        self.assertEqual(self.live('STATUS_FULL_TIME', True), [(0, 0, 'FT')])

    def test_postponed_is_not_full_time(self):
        for name in ('STATUS_POSTPONED', 'STATUS_ABANDONED', 'STATUS_CANCELED'):
            self.assertEqual(self.live(name, False), [])


if __name__ == '__main__':
    unittest.main()
