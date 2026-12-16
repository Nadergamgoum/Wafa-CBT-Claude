#!/bin/bash
# One-off maintenance run for the Dec 2026 handover (cron):  curl …/maintenance.run.sh | bash -s wafa-cbt.com
#  1. Fresh PRODUCTION backup into ~/backups/full-<ts>-wafa-cbt.com/ (mode 700, files 600), outside public_html:
#     database.sql.gz (mysqldump, credentials via a temporary 600 file, never printed), app-files.tgz (wafa-app incl.
#     vendor and .env, excluding caches/sessions), public-files.tgz (public_html incl. uploads), SHA256SUMS — then verifies
#     gzip/tar integrity, the dump's completion marker and table count against the live database.
#  2. Removes ONLY leftovers of completed/aborted deployment runs: ~/deploy-work/<timestamp>-<site>/ work folders
#     (temporary copies of release zips) and EMPTY ~/backups/patch-* folders created by aborted runs. Nothing else.
#  3. Deletes the two QA enquiries created by the handover tests, matched by id AND email (production #8
#     handover-test@example.com, stage2 #4 qa-test@example.com). No other record is touched.
set -euo pipefail
[ "${1:-}" = "wafa-cbt.com" ] || { echo "ABORT: run with wafa-cbt.com"; exit 1; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
LOCK="$HOME/deploy-work/maintenance.lock"; mkdir -p "$HOME/deploy-work"
[ -e "$LOCK" ] && { echo "already done or running ($(cat "$LOCK")) - nothing to do"; exit 0; }
date +%Y%m%d-%H%M%S > "$LOCK"

SITE=wafa-cbt.com; ROOT="$HOME/domains/$SITE"; TS=$(date +%Y%m%d-%H%M%S); BK="$HOME/backups/full-$TS-$SITE"
umask 077; mkdir -p "$BK"; chmod 700 "$HOME/backups" "$BK"
echo "== 1. backup -> ${BK#$HOME/}"
(cd "$ROOT/wafa-app" && "$PHP" -r 'require "vendor/autoload.php"; $e = Dotenv\Dotenv::createArrayBacked(".")->load();
  $q = fn ($v) => "\"".addcslashes((string) $v, "\\\"")."\"";
  file_put_contents($argv[1], "[client]\nhost=".$q($e["DB_HOST"] ?? "127.0.0.1")."\nport=".$q($e["DB_PORT"] ?? "3306")."\nuser=".$q($e["DB_USERNAME"] ?? "")."\npassword=".$q($e["DB_PASSWORD"] ?? "")."\n");
  file_put_contents($argv[2], $e["DB_DATABASE"] ?? "");' "$BK/.my.cnf" "$BK/.dbname")
DBN=$(cat "$BK/.dbname")
mysqldump --defaults-extra-file="$BK/.my.cnf" --single-transaction --no-tablespaces --routines --default-character-set=utf8mb4 "$DBN" | gzip -9 > "$BK/database.sql.gz"
LIVE_TABLES=$(mysql --defaults-extra-file="$BK/.my.cnf" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()" "$DBN")
LIVE_LEADS=$(mysql --defaults-extra-file="$BK/.my.cnf" -N -e "SELECT COUNT(*) FROM leads" "$DBN")
rm -f "$BK/.my.cnf" "$BK/.dbname"
tar czf "$BK/app-files.tgz" -C "$ROOT" --exclude='wafa-app/storage/framework/cache/data' --exclude='wafa-app/storage/framework/sessions' \
  --exclude='wafa-app/storage/framework/views' --warning=no-file-changed wafa-app || [ $? -eq 1 ]
tar czf "$BK/public-files.tgz" -C "$ROOT" --warning=no-file-changed public_html || [ $? -eq 1 ]
(cd "$BK" && sha256sum database.sql.gz app-files.tgz public-files.tgz > SHA256SUMS)
chmod 600 "$BK"/*
echo "== verify"
gzip -t "$BK/database.sql.gz" && echo "database.sql.gz gzip OK ($(du -h "$BK/database.sql.gz" | cut -f1))"
DUMP_TABLES=$(gzip -dc "$BK/database.sql.gz" | grep -c '^CREATE TABLE')
echo "tables in dump=$DUMP_TABLES live=$LIVE_TABLES  dump completed marker: $(gzip -dc "$BK/database.sql.gz" | tail -1 | grep -c 'Dump completed')"
echo "leads rows live=$LIVE_LEADS (before step 3)"
echo "app-files.tgz $(du -h "$BK/app-files.tgz" | cut -f1) entries=$(tar tzf "$BK/app-files.tgz" | wc -l) has .env: $(tar tzf "$BK/app-files.tgz" | grep -c '^wafa-app/\.env$') vendor/autoload: $(tar tzf "$BK/app-files.tgz" | grep -c '^wafa-app/vendor/autoload.php$')"
echo "public-files.tgz $(du -h "$BK/public-files.tgz" | cut -f1) entries=$(tar tzf "$BK/public-files.tgz" | wc -l) uploads files: $(tar tzf "$BK/public-files.tgz" | grep '^public_html/uploads/.*[^/]$' | wc -l) live uploads files: $(find "$ROOT/public_html/uploads" -type f | wc -l)"
(cd "$BK" && sha256sum -c SHA256SUMS)
echo "backup folder: $(stat -c '%a' "$BK") files: $(stat -c '%a %n' "$BK"/* | sed "s#$BK/##" | tr '\n' ' ')"
umask 022

echo "== 2. cleanup of deployment leftovers"
for d in "$HOME"/deploy-work/20[0-9][0-9][01][0-9][0-3][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]-*.wafa-cbt.com "$HOME"/deploy-work/20[0-9][0-9][01][0-9][0-3][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]-wafa-cbt.com; do
  [ -d "$d" ] || continue; echo "removed work folder ${d#$HOME/} ($(du -sh "$d" | cut -f1))"; rm -rf "$d"
done
n=0; for d in "$HOME"/backups/patch-*; do [ -d "$d" ] && [ -z "$(ls -A "$d")" ] && rmdir "$d" && n=$((n+1)) || true; done
echo "removed $n empty backup folders left by aborted deploy runs"
echo "non-empty patch backups kept: $(ls -d "$HOME"/backups/patch-* 2>/dev/null | wc -l)"
ls -A "$HOME/deploy-work" | sed 's/^/deploy-work keeps: /'

echo "== 3. remove the QA enquiries created during handover testing"
del() { (cd "$HOME/domains/$1/wafa-app" && "$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php";
  $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  $n = Illuminate\Support\Facades\DB::table("leads")->where("id", (int) $argv[1])->where("email", $argv[2])->delete();
  echo "deleted $n lead(s) matching #".$argv[1]." / ".$argv[2]."; leads now ".Illuminate\Support\Facades\DB::table("leads")->count()."\n";' "$2" "$3"); }
echo -n "wafa-cbt.com: "; del wafa-cbt.com 8 handover-test@example.com
echo -n "stage2.wafa-cbt.com: "; del stage2.wafa-cbt.com 4 qa-test@example.com
echo "== disk: backups total $(du -sh "$HOME/backups" | cut -f1)"
echo DONE
