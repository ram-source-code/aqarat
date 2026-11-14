#!/usr/bin/env bash
# Make a FRESH demo install for the tests: deletes the database, uploads, caches and backups of APP_DIR and seeds
# the demo data again (about a minute: the demo photos are painted). Never run it on a live site.
#
#   APP_DIR=/path/to/aqarat [PHP_AS=www-data] [ADMIN_PASSWORD=...] RESET=yes tests/reset-demo.sh
set -eu
: "${APP_DIR:?set APP_DIR}"
[ "${RESET:-}" = yes ] || { echo "This deletes all data in $APP_DIR. Run again with RESET=yes."; exit 1; }
cd "$APP_DIR"
as() { if [ -n "${PHP_AS:-}" ]; then sudo -u "$PHP_AS" "$@"; else "$@"; fi; }
db=$(php -r 'define("AQARAT_CLI", true); $c = require "app/config.php"; echo $c["db_path"] ?? "";' 2>/dev/null || true)
[ -n "$db" ] && rm -f "$db" "$db-wal" "$db-shm"
rm -rf data/cache data/sitemap-*.xml data/.maintenance data/backups/aqarat-*.sqlite
[ -f data/config.local.php ] && sed -i "/'office_signup'/d" data/config.local.php
find uploads -type f ! -name .htaccess ! -name .gitkeep -delete
[ -n "${PHP_AS:-}" ] && chown -R "$PHP_AS:$PHP_AS" data uploads
as env ADMIN_PASSWORD="${ADMIN_PASSWORD:-Admin12345!}" php bin/seed.php --demo | tail -3
