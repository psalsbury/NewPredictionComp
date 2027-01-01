CREATE TABLE auth_magic_links(
 id INTEGER PRIMARY KEY,
 email TEXT NOT NULL,
 token_hash TEXT UNIQUE NOT NULL,
 originating_user_id INTEGER NOT NULL,
 expires_at TEXT NOT NULL,
 used_at TEXT,
 created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE bot_profiles(
 user_id INTEGER PRIMARY KEY, personality TEXT NOT NULL UNIQUE,
 risk REAL NOT NULL, optimism REAL NOT NULL, home_bias REAL NOT NULL,
 draw_bias REAL NOT NULL, form_weight REAL NOT NULL, h2h_weight REAL NOT NULL,
 club_loyalty REAL NOT NULL, upset_bias REAL NOT NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP
, bio TEXT, title TEXT);

CREATE TABLE club_aliases(alias TEXT PRIMARY KEY,club_name TEXT NOT NULL REFERENCES clubs(name));

CREATE TABLE clubs(name TEXT PRIMARY KEY,badge TEXT);

CREATE TABLE fixtures(id INTEGER PRIMARY KEY, external_id INTEGER UNIQUE, round TEXT, kickoff_utc TEXT NOT NULL, home TEXT NOT NULL, away TEXT NOT NULL, home_score INTEGER, away_score INTEGER, status TEXT DEFAULT 'NS', updated_at TEXT DEFAULT CURRENT_TIMESTAMP);

CREATE TABLE league_members(league_id INTEGER NOT NULL,user_id INTEGER NOT NULL,joined_at TEXT DEFAULT CURRENT_TIMESTAMP,UNIQUE(league_id,user_id));

CREATE TABLE leagues(id INTEGER PRIMARY KEY, code TEXT UNIQUE NOT NULL, name TEXT NOT NULL, owner_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP);

CREATE TABLE guest_signups(ip_hash TEXT NOT NULL,created_at INTEGER NOT NULL);

CREATE TABLE password_login_attempts (key TEXT PRIMARY KEY, attempts INTEGER NOT NULL DEFAULT 0, window_start INTEGER NOT NULL);

CREATE TABLE prediction_reminder_log(user_id INTEGER NOT NULL,week_key TEXT NOT NULL,status TEXT NOT NULL,attempts INTEGER NOT NULL DEFAULT 0,attempted_at TEXT,sent_at TEXT,unsubscribe_hash TEXT,PRIMARY KEY(user_id,week_key),FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE);

CREATE TABLE predictions(id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL, fixture_id INTEGER NOT NULL, home_score INTEGER NOT NULL, away_score INTEGER NOT NULL, points INTEGER, saved_at TEXT DEFAULT CURRENT_TIMESTAMP, UNIQUE(user_id,fixture_id));

CREATE TABLE sync_meta(key TEXT PRIMARY KEY,value TEXT NOT NULL,updated_at TEXT DEFAULT CURRENT_TIMESTAMP);

CREATE TABLE users(id INTEGER PRIMARY KEY, token TEXT UNIQUE NOT NULL, display_name TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, supported_club TEXT, email TEXT, google_sub TEXT, email_verified_at TEXT, avatar_url TEXT, is_bot INTEGER NOT NULL DEFAULT 0, bot_grade INTEGER, first_played_at TEXT, play_alert_sent_at TEXT, prediction_reminders INTEGER NOT NULL DEFAULT 0, reminder_lead_hours INTEGER NOT NULL DEFAULT 24, password_hash TEXT, onboarding_seen INTEGER NOT NULL DEFAULT 1, guest_since TEXT, apple_sub TEXT, widget_token TEXT);

CREATE INDEX auth_magic_links_email_created ON auth_magic_links(email,created_at);

CREATE UNIQUE INDEX reminder_unsubscribe_hash ON prediction_reminder_log(unsubscribe_hash);

CREATE UNIQUE INDEX users_email_unique ON users(email) WHERE email IS NOT NULL;

CREATE UNIQUE INDEX users_google_sub_unique ON users(google_sub) WHERE google_sub IS NOT NULL;

CREATE INDEX guest_signups_ip ON guest_signups(ip_hash,created_at);

-- Indexes for scale (2026-11-02). Fresh installs only, like the rest of this file. For an existing
-- database run just these two statements (sqlite3 as www-data). IF NOT EXISTS skips a same-named index
-- with different columns, so check with: SELECT sql FROM sqlite_master WHERE name='predictions_fixture';
CREATE INDEX IF NOT EXISTS predictions_fixture ON predictions(fixture_id,user_id,home_score,away_score,points);
CREATE INDEX IF NOT EXISTS league_members_user ON league_members(user_id,league_id);

-- Stage 1 (2026-11-02): per-device logins, stored listed flag + triggers. See bin/migrations/2026-11-02-stage1.sql
-- (that file is the source of truth; apply it to existing databases).

-- Sign in with Apple (iPhone app, 2026-11-20)
CREATE UNIQUE INDEX IF NOT EXISTS users_apple_sub_unique ON users(apple_sub) WHERE apple_sub IS NOT NULL;

-- iPhone app (2026-11-21): push notifications and the Home Screen widget
CREATE TABLE IF NOT EXISTS push_tokens(token TEXT PRIMARY KEY,user_id INTEGER NOT NULL,platform TEXT NOT NULL,created_at TEXT,last_seen TEXT);
CREATE INDEX IF NOT EXISTS push_tokens_user ON push_tokens(user_id);
CREATE TABLE IF NOT EXISTS push_log(user_id INTEGER NOT NULL,kind TEXT NOT NULL,ref TEXT NOT NULL,sent_at TEXT DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(user_id,kind,ref));
-- users.widget_token TEXT (ALTER TABLE users ADD COLUMN widget_token TEXT) with a unique index where not null
CREATE UNIQUE INDEX IF NOT EXISTS users_widget_token_unique ON users(widget_token) WHERE widget_token IS NOT NULL;
-- FA Cup: its own fixtures and picks, so Premier League points, awards and bots are never affected.
CREATE TABLE IF NOT EXISTS cup_fixtures(id INTEGER PRIMARY KEY, season INTEGER NOT NULL, round INTEGER NOT NULL, kickoff_utc TEXT NOT NULL,
 home TEXT NOT NULL, away TEXT NOT NULL, home_logo TEXT, away_logo TEXT, home_score INTEGER, away_score INTEGER,
 status TEXT NOT NULL DEFAULT 'NS', clock TEXT, home_pens INTEGER, away_pens INTEGER, updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE INDEX IF NOT EXISTS cup_fixtures_round ON cup_fixtures(season,round,kickoff_utc);
CREATE TABLE IF NOT EXISTS cup_predictions(user_id INTEGER NOT NULL, fixture_id INTEGER NOT NULL, home_score INTEGER NOT NULL, away_score INTEGER NOT NULL,
 points INTEGER, saved_at TEXT DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(user_id,fixture_id));
CREATE INDEX IF NOT EXISTS cup_predictions_fixture ON cup_predictions(fixture_id);
CREATE TABLE IF NOT EXISTS cup_odds(fixture_id INTEGER PRIMARY KEY, bookmaker TEXT NOT NULL, home REAL NOT NULL, draw REAL NOT NULL, away REAL NOT NULL, observed_at TEXT NOT NULL, fetched_at TEXT NOT NULL);

-- Last Man Standing: one team per player per gameweek (inc/lms.php works the games out from these).
CREATE TABLE IF NOT EXISTS lms_picks(
  user_id INTEGER NOT NULL,
  season INTEGER NOT NULL,
  gameweek INTEGER NOT NULL,
  team TEXT NOT NULL,
  saved_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(user_id,season,gameweek)
);
