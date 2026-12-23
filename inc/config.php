<?php
// Paths can be overridden by environment variables so the site can run against a test database.
function pc_db_path(): string { return getenv('PREDICTIONCOMP_DB') ?: '/var/lib/predictioncomp/predictioncomp.sqlite'; }
require_once __DIR__.'/scoring.php';
require_once __DIR__.'/session.php';
require_once __DIR__.'/totals.php';
require_once __DIR__.'/lists.php';
function pc_cache_path(): string { return getenv('PREDICTIONCOMP_CLUB_CACHE') ?: '/var/cache/predictioncomp/clubs.json'; }
