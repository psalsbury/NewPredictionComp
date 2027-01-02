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

    def test_fa_cup_picks_never_count(self):
        rows = {1: {ME: 5, BOT_A: 8, BOT_B: 1}, 2: {ME: 3, BOT_A: 9}}
        now = datetime(2026, 10, 5, tzinfo=timezone.utc)
        c = db(rows)
        before = sorted(map(str, compute(c, now)))
        c.executescript("""CREATE TABLE cup_fixtures(id INTEGER,season INTEGER,round INTEGER,kickoff_utc TEXT,home TEXT,away TEXT,home_score INTEGER,away_score INTEGER,status TEXT);
          CREATE TABLE cup_predictions(user_id INTEGER,fixture_id INTEGER,home_score INTEGER,away_score INTEGER,points INTEGER);""")
        for n in range(1, 13):  # same ids and dates as the league matches, twelve exact scores
            c.execute("INSERT INTO cup_fixtures VALUES(?,2026,3,'2026-09-02T15:00:00Z','H','A',2,1,'FT')", (n,))
            c.execute('INSERT INTO cup_predictions VALUES(?,?,2,1,5)', (ME, n))
        self.assertEqual(sorted(map(str, compute(c, now))), before)

    def test_cup_winner_once_the_final_is_over(self):
        now = datetime(2027, 6, 1, tzinfo=timezone.utc)
        c = db({1: {ME: 5, BOT_A: 8, BOT_B: 1}})
        c.executescript("""CREATE TABLE cup_fixtures(id INTEGER,season INTEGER,round INTEGER,kickoff_utc TEXT,home TEXT,away TEXT,home_score INTEGER,away_score INTEGER,status TEXT);
          CREATE TABLE cup_predictions(user_id INTEGER,fixture_id INTEGER,home_score INTEGER,away_score INTEGER,points INTEGER);
          INSERT INTO cup_fixtures VALUES(1,2026,3,'2027-01-09T15:00:00Z','H','A',2,1,'FT');
          INSERT INTO cup_fixtures VALUES(2,2026,8,'2027-05-15T15:00:00Z','H','A',NULL,NULL,'NS');""")
        c.executemany('INSERT INTO cup_predictions VALUES(?,?,2,1,?)', [(ME, 1, 5), (BOT_A, 1, 5), (BOT_A, 2, 5)])
        won = lambda: [(a[0], a[2], a[4]) for a in compute(c, now) if a[1] == 'cup_winner']
        self.assertEqual(won(), [])  # the final is still to play
        c.execute("UPDATE cup_fixtures SET status='PEN',home_score=1,away_score=1 WHERE id=2")
        self.assertEqual(won(), [(ME, 'season:2026', '2026/27 · 5 pts')])  # bots never win awards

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


class WeeksBeatingTheBots(unittest.TestCase):
    """Bot basher (5) and Bot master (10): any level, any gameweeks, each once."""
    def got(self, wins, weeks=14):
        c = db({n: {ME: 5 if n in wins else 0, BOT_A: 9, BOT_B: 2} for n in range(1, weeks + 1)}, weeks=weeks)
        return {(k, p) for u, k, p, *_ in compute(c, datetime(2026, 10, 5, tzinfo=timezone.utc)) if k.startswith('bots_')}

    def test_four_is_not_enough(self):
        self.assertEqual(self.got({1, 2, 3, 4}), set())

    def test_five_need_not_be_in_a_row(self):
        self.assertEqual(self.got({1, 3, 5, 7, 9}), {('bots_5', 'gw:2026-9')})

    def test_ten_gives_both_once(self):
        self.assertEqual(self.got(set(range(1, 13))), {('bots_5', 'gw:2026-5'), ('bots_10', 'gw:2026-10')})

    def test_beating_two_levels_counts_the_week_once(self):
        c = db({n: {ME: 9, BOT_A: 3, BOT_B: 2} for n in range(1, 5)}, weeks=4)
        self.assertFalse([x for x in compute(c, datetime(2026, 10, 5, tzinfo=timezone.utc)) if x[1] == 'bots_5'])


class MovedMatches(unittest.TestCase):
    """Three matches in one gameweek; one is moved well away from the other two."""
    def got(self, kicks, done):
        c = db({}, weeks=1)
        c.execute('DELETE FROM fixtures'); c.execute('DELETE FROM fixture_gameweeks')
        for n, (kick, ft) in enumerate(zip(kicks, done), 1):
            c.execute('INSERT INTO fixtures VALUES(?,?,?,?,?,?,?)', (n, 'H', 'A', kick + 'T15:00:00Z', 'FT' if ft else 'NS', 9 if ft else None, 9 if ft else None))
            c.execute('INSERT INTO fixture_gameweeks VALUES(?,2026,1)', (n,))
            c.executemany('INSERT INTO predictions VALUES(?,?,0,1,?,0)', [(ME, n, 5 if ft else None), (BOT_A, n, 0 if ft else None)])
        return top(c, '2026-09-28')

    def test_one_match_brought_forward_does_not_finish_the_gameweek(self):
        self.assertEqual(self.got(['2026-09-01', '2026-10-10', '2026-10-11'], [1, 0, 0]), set())

    def test_one_match_put_back_does_not_hold_it_up(self):
        self.assertEqual(self.got(['2026-09-12', '2026-09-13', '2026-11-10'], [1, 1, 0]), {(ME, 'top_week', 'gw:2026-1')})


class MatchAwards(unittest.TestCase):
    """Every match in db() finishes 9-9; picks are set by hand."""
    def got(self, picks, joker=0, odds=None, one_week=False):
        c = db({n: {ME: 0, BOT_A: 0} for n in range(1, len(picks) + 1)}, weeks=len(picks))
        for n, (h, a) in enumerate(picks, 1):
            c.execute('UPDATE predictions SET home_score=?,away_score=?,joker=? WHERE user_id=?  AND fixture_id=?', (h, a, joker, ME, n))
        if one_week:
            c.execute('UPDATE fixture_gameweeks SET gameweek=1')
        if odds:
            c.execute('CREATE TABLE fixture_odds(fixture_id INTEGER,home REAL,draw REAL,away REAL,observed_at TEXT,fetched_at TEXT)')
            c.execute("INSERT INTO fixture_odds VALUES(1,2,?,2,?,?)", (odds[0], odds[1], odds[1]))
        return [(k, p) for u, k, p, *_ in compute(c, datetime(2026, 10, 5, tzinfo=timezone.utc)) if u == ME]

    def test_firsts_are_given_once(self):
        got = self.got([(9, 9), (9, 9)], joker=1, one_week=True)
        for k in ('first_exact', 'double_top', 'joker_right'):
            self.assertEqual([x for x in got if x[0] == k], [(k, 'gw:2026-1')])

    def test_double_top_needs_two_exact_scores_in_the_same_gameweek(self):
        self.assertNotIn('double_top', dict(self.got([(9, 9), (9, 9)])))
        self.assertNotIn('double_top', dict(self.got([(9, 9), (1, 1)], one_week=True)))

    def full_set(self, picks, weeks=(1, 1, 1)):
        """Three matches: a home win, a draw and an away win."""
        c = db({n: {BOT_A: 0} for n in (1, 2, 3)}, weeks=3)
        for n, (h, a) in enumerate(((2, 0), (1, 1), (0, 1)), 1):
            c.execute('UPDATE fixtures SET home_score=?,away_score=? WHERE id=?', (h, a, n))
            c.execute('UPDATE fixture_gameweeks SET gameweek=? WHERE fixture_id=?', (weeks[n - 1], n))
            c.execute('INSERT INTO predictions VALUES(?,?,?,?,0,0)', (ME, n, *picks[n - 1]))
        return [p for u, k, p, *_ in compute(c, datetime(2026, 10, 5, tzinfo=timezone.utc)) if u == ME and k == 'full_set']

    def test_full_set_needs_all_three_results_in_one_gameweek(self):
        self.assertEqual(self.full_set([(1, 0), (0, 0), (1, 3)]), ['gw:2026-1'])
        self.assertEqual(self.full_set([(1, 0), (0, 0), (3, 1)]), [])
        self.assertEqual(self.full_set([(1, 0), (2, 0), (1, 3)]), [])
        self.assertEqual(self.full_set([(1, 0), (0, 0), (1, 3)], weeks=(1, 1, 2)), [])

    def test_ten_exact_scores(self):
        self.assertNotIn('exact_10', dict(self.got([(9, 9)] * 9)))
        self.assertEqual(dict(self.got([(9, 9)] * 12))['exact_10'], 'gw:2026-10')

    def test_shock_needs_long_odds_from_before_kick_off(self):
        self.assertIn(('shock', 'fx:1'), self.got([(1, 1)], odds=(4.0, '2026-09-01T10:00:00Z')))
        self.assertNotIn(('shock', 'fx:1'), self.got([(1, 1)], odds=(3.9, '2026-09-01T10:00:00Z')))
        self.assertNotIn(('shock', 'fx:1'), self.got([(1, 1)], odds=(9.0, '2026-09-02T16:00:00Z')))
        self.assertNotIn(('shock', 'fx:1'), self.got([(1, 0)], odds=(9.0, '2026-09-01T10:00:00Z')))


class FullGameweeks(unittest.TestCase):
    def got(self, skip=0, weeks=5, right=5):
        c = db({}, weeks=1)
        c.execute('DELETE FROM fixtures'); c.execute('DELETE FROM fixture_gameweeks')
        for w in range(weeks):
            for m in range(8):
                fid = w * 8 + m + 1
                c.execute("INSERT INTO fixtures VALUES(?,'H','A',?,'FT',1,0)", (fid, f'2026-09-{w * 5 + 1:02d}T15:00:00Z'))
                c.execute('INSERT INTO fixture_gameweeks VALUES(?,2026,?)', (fid, w + 1))
                if fid != skip:
                    c.execute('INSERT INTO predictions VALUES(?,?,?,?,0,0)', (ME, fid, 2 if m < right else 0, 1))
        return {k: p for u, k, p, *_ in compute(c, datetime(2026, 10, 5, tzinfo=timezone.utc))}

    def test_full_five_right_and_regular(self):
        got = self.got()
        self.assertEqual((got['five_right'], got['regular']), ('gw:2026-1', 'gw:2026-5'))
        self.assertNotIn('six_right', got)

    def test_super_six_needs_six_right(self):
        self.assertEqual(self.got(right=6)['six_right'], 'gw:2026-1')

    def test_one_missed_match_breaks_that_week(self):
        got = self.got(skip=1)
        self.assertNotIn('regular', got)


if __name__ == '__main__':
    unittest.main()
