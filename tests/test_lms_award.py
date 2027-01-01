# Last Man Standing winners get their award. Run: python3 tests/test_lms_award.py
import os, sys, sqlite3, datetime
os.chdir(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..'))
sys.path.insert(0, 'bin'); import awards
c = sqlite3.connect(':memory:')
c.executescript("""CREATE TABLE fixtures(id INTEGER PRIMARY KEY,home,away,kickoff_utc,status,home_score,away_score);
CREATE TABLE fixture_gameweeks(fixture_id,season,gameweek);CREATE TABLE users(id INTEGER PRIMARY KEY,display_name,is_bot,bot_grade);
CREATE TABLE predictions(user_id,fixture_id,home_score,away_score,points,joker);""")
c.executescript(open('bin/migrations/2027-01-01-lms.sql').read())
c.executescript("""INSERT INTO users VALUES(1,'a',0,NULL),(2,'b',0,NULL),(3,'c',0,NULL);
INSERT INTO fixtures VALUES(1,'A','B','2027-01-05T19:30:00Z','FT',2,0),(2,'C','D','2027-01-05T19:30:00Z','FT',0,1);
INSERT INTO fixture_gameweeks VALUES(1,2026,20),(2,2026,20);""")
now = datetime.datetime(2027,1,9,tzinfo=datetime.timezone.utc)
won = lambda: [a for a in awards.compute(c, now) if a[1]=='lms_winner']
assert won()==[]
c.executescript("INSERT INTO lms_picks(user_id,season,gameweek,team) VALUES(1,2026,20,'A'),(2,2026,20,'C'),(3,2026,20,'B')")
r = won(); print(r); assert len(r)==1 and r[0][0]==1 and r[0][2]=='gw:2026-20' and 'beat 2' in r[0][4]
c.execute("UPDATE lms_picks SET team='D' WHERE user_id=2")
assert won()==[]  # two still standing: no winner yet
c.execute("UPDATE lms_picks SET team='B' WHERE user_id=1")
c.execute("UPDATE lms_picks SET team='C' WHERE user_id=2")
r = won(); assert sorted(a[0] for a in r)==[1,2,3] and 'shared' in r[0][4]
print('LMS AWARD PASS')
