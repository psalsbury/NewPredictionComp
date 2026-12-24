-- FA Cup: its own fixtures and picks, so Premier League points, awards and bots are never affected.
BEGIN;
CREATE TABLE IF NOT EXISTS cup_fixtures(id INTEGER PRIMARY KEY, season INTEGER NOT NULL, round INTEGER NOT NULL, kickoff_utc TEXT NOT NULL,
 home TEXT NOT NULL, away TEXT NOT NULL, home_logo TEXT, away_logo TEXT, home_score INTEGER, away_score INTEGER,
 status TEXT NOT NULL DEFAULT 'NS', clock TEXT, home_pens INTEGER, away_pens INTEGER, updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE INDEX IF NOT EXISTS cup_fixtures_round ON cup_fixtures(season,round,kickoff_utc);
CREATE TABLE IF NOT EXISTS cup_predictions(user_id INTEGER NOT NULL, fixture_id INTEGER NOT NULL, home_score INTEGER NOT NULL, away_score INTEGER NOT NULL,
 points INTEGER, saved_at TEXT DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(user_id,fixture_id));
CREATE INDEX IF NOT EXISTS cup_predictions_fixture ON cup_predictions(fixture_id);
COMMIT;
