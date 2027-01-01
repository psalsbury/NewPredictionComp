-- Last Man Standing: one team per player per gameweek (inc/lms.php works the games out from these).
CREATE TABLE IF NOT EXISTS lms_picks(
  user_id INTEGER NOT NULL,
  season INTEGER NOT NULL,
  gameweek INTEGER NOT NULL,
  team TEXT NOT NULL,
  saved_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(user_id,season,gameweek)
);
