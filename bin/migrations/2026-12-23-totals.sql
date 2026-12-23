-- Saved totals (2026-12-23): version numbers that go up when points or players change, and totals per period.
--   sudo -u www-data sqlite3 /var/lib/predictioncomp/predictioncomp.sqlite < 2026-12-23-totals.sql
-- Used by inc/totals.php. Safe to run again.
PRAGMA busy_timeout=30000;
BEGIN IMMEDIATE;
CREATE TABLE IF NOT EXISTS data_version(name TEXT PRIMARY KEY,v INTEGER NOT NULL) WITHOUT ROWID;
INSERT OR IGNORE INTO data_version VALUES('points',1),('users',1);
CREATE TABLE IF NOT EXISTS period_totals(period TEXT NOT NULL,user_id INTEGER NOT NULL,pts INTEGER NOT NULL,PRIMARY KEY(period,user_id)) WITHOUT ROWID;
CREATE TABLE IF NOT EXISTS period_totals_meta(period TEXT PRIMARY KEY,v INTEGER NOT NULL) WITHOUT ROWID;

CREATE TRIGGER IF NOT EXISTS version_points_update AFTER UPDATE OF points,user_id,fixture_id ON predictions
 WHEN OLD.points IS NOT NEW.points OR (NEW.points IS NOT NULL AND (OLD.user_id<>NEW.user_id OR OLD.fixture_id<>NEW.fixture_id))
 BEGIN UPDATE data_version SET v=v+1 WHERE name='points'; END;
CREATE TRIGGER IF NOT EXISTS version_points_insert AFTER INSERT ON predictions WHEN NEW.points IS NOT NULL
 BEGIN UPDATE data_version SET v=v+1 WHERE name='points'; END;
CREATE TRIGGER IF NOT EXISTS version_points_delete AFTER DELETE ON predictions WHEN OLD.points IS NOT NULL
 BEGIN UPDATE data_version SET v=v+1 WHERE name='points'; END;
CREATE TRIGGER IF NOT EXISTS version_fixture_update AFTER UPDATE OF kickoff_utc,status,home_score,away_score ON fixtures
 WHEN OLD.kickoff_utc IS NOT NEW.kickoff_utc OR OLD.status IS NOT NEW.status OR OLD.home_score IS NOT NEW.home_score OR OLD.away_score IS NOT NEW.away_score
 BEGIN UPDATE data_version SET v=v+1 WHERE name='points'; END;
CREATE TRIGGER IF NOT EXISTS version_fixture_delete AFTER DELETE ON fixtures
 BEGIN UPDATE data_version SET v=v+1 WHERE name='points'; END;
-- The sync rewrites every gameweek row with INSERT OR REPLACE; only a real change counts.
CREATE TRIGGER IF NOT EXISTS version_gameweek_insert BEFORE INSERT ON fixture_gameweeks
 WHEN NOT EXISTS(SELECT 1 FROM fixture_gameweeks g WHERE g.fixture_id=NEW.fixture_id AND g.season=NEW.season AND g.gameweek=NEW.gameweek)
 BEGIN UPDATE data_version SET v=v+1 WHERE name='points'; END;
CREATE TRIGGER IF NOT EXISTS version_gameweek_update AFTER UPDATE OF season,gameweek ON fixture_gameweeks
 WHEN OLD.season<>NEW.season OR OLD.gameweek<>NEW.gameweek
 BEGIN UPDATE data_version SET v=v+1 WHERE name='points'; END;
CREATE TRIGGER IF NOT EXISTS version_gameweek_delete AFTER DELETE ON fixture_gameweeks
 BEGIN UPDATE data_version SET v=v+1 WHERE name='points'; END;

CREATE TRIGGER IF NOT EXISTS version_users_insert AFTER INSERT ON users WHEN NEW.listed_at IS NOT NULL
 BEGIN UPDATE data_version SET v=v+1 WHERE name='users'; END;
CREATE TRIGGER IF NOT EXISTS version_users_update AFTER UPDATE OF display_name,listed_at,is_bot,bot_grade ON users
 WHEN OLD.display_name IS NOT NEW.display_name OR OLD.listed_at IS NOT NEW.listed_at OR OLD.is_bot IS NOT NEW.is_bot OR OLD.bot_grade IS NOT NEW.bot_grade
 BEGIN UPDATE data_version SET v=v+1 WHERE name='users'; END;
CREATE TRIGGER IF NOT EXISTS version_users_delete AFTER DELETE ON users WHEN OLD.listed_at IS NOT NULL
 BEGIN UPDATE data_version SET v=v+1 WHERE name='users'; END;
COMMIT;
