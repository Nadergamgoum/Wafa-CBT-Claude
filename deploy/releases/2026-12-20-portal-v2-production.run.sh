#!/bin/bash
# Launcher for the client portal V2 PRODUCTION release (one-off cron):  ... | bash -s wafa-cbt.com
# RUN ONLY AFTER THE OWNER'S EXPLICIT APPROVAL. Stage2 verified 19 Dec 2026 22:26 UTC (package 2026-12-20-portal-v2-stage2).
#  0. Guards: site argument, Production APP_URL, Production database distinct from Stage2's, no demo flag; done marker + lock.
#  1. Fresh full backup ~/backups/full-<ts>-wafa-cbt.com/ (database, wafa-app incl. .env, public_html), verified.
#  2. CMS content digest and portal record counts BEFORE (counts and hashes only).
#  3. hostinger-patch.sh: checksum + baseline check (portal code must be 3780651), replaced-file and database backup,
#     the V2 migration on PRODUCTION'S OWN database (additive columns/tables only), optimize.
#  4. portal:rebuild-derived: fills insurance-month numbers of already published lines (no row is added or removed).
#  5. portal:status must pass, portal record counts must be unchanged, and the CMS digest must be identical.
#     On any failure the portal is switched OFF (PORTAL_ENABLED=false) and the release stops, closed.
# Ships no seeder, imports no workbook, creates no users and publishes no offline estimates.
set -euo pipefail
[ "${1:-}" = "wafa-cbt.com" ] || { echo "ABORT: this launcher is for wafa-cbt.com only"; exit 1; }
REL=d74ad76f52701038f994fa93998608f107e22751
SUM=d72dca68ab20c19db3dcf287a1d976cd1f2f75cb3b547032523100984694a364
DIGEST_REL=9a7283deb0aabea5a7dd57fd7675e17617210d9b
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
SITE=wafa-cbt.com; ROOT="$HOME/domains/$SITE"; APP="$ROOT/wafa-app"; S2ENV="$HOME/domains/stage2.wafa-cbt.com/wafa-app/.env"
grep -qE '^APP_URL=https://wafa-cbt\.com/?$' "$APP/.env" || { echo "ABORT: .env is not Production"; exit 1; }
PDB=$(grep -E '^DB_DATABASE=' "$APP/.env" | cut -d= -f2- | tr -d '"'"'"); SDB=$(grep -E '^DB_DATABASE=' "$S2ENV" 2>/dev/null | cut -d= -f2- | tr -d '"'"'")
[ -n "$PDB" ] && [ "$PDB" != "$SDB" ] || { echo "ABORT: Production database is not distinct from Stage2's"; exit 1; }
grep -qE '^PORTAL_DEMO_DATA=(true|1)' "$APP/.env" && { echo "ABORT: PORTAL_DEMO_DATA is set on Production"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/portal-v2-production-$REL.done"; FAILED="$HOME/deploy-work/portal-v2-production-$REL.failed"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
[ -e "$FAILED" ] && { echo "a previous run failed and stopped the release: $(cat "$FAILED")"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
# Volatile lines are not content: the migration marker, redirect hit counters, and row counts of sessions, caches,
# queues and incoming enquiries, which change with ordinary traffic during the release.
vol() { grep -vE '^(portal_|last migration|redirects |count (portal_[a-z_]+|migrations|sessions|cache|cache_locks|jobs|job_batches|failed_jobs|leads|analytics_events|form_submissions|personal_access_tokens|password_reset_tokens) )' | sort; }
stop() { # switch the portal off and record the failure; never leaves the portal open after a failed check
  echo "STOPPING RELEASE: $1"
  if grep -q '^PORTAL_ENABLED=' "$APP/.env"; then sed -i 's/^PORTAL_ENABLED=.*/PORTAL_ENABLED=false/' "$APP/.env"; fi
  (cd "$APP" && "$PHP" artisan optimize:clear -q && "$PHP" artisan optimize -q) || true
  echo "portal on /client/login now: $(curl -s -o /dev/null -w '%{http_code}' https://wafa-cbt.com/client/login)"
  echo "$(date -u +%FT%TZ) $1" > "$FAILED"; exit 1; }

counts() { (cd "$APP" && "$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  $d = Illuminate\Support\Facades\DB::class; foreach (["portal_clients", "portal_client_users", "portal_periods", "portal_import_batches", "portal_claims", "portal_members"] as $t) echo $t."=".$d::table($t)->count()." ";
  echo "published_claims=".$d::table("portal_claims")->where("published", true)->count()." amount=".round((float) $d::table("portal_claims")->where("published", true)->sum("amount"), 2)."\n";'); }

echo "== 1. full backup"
TS=$(date +%Y%m%d-%H%M%S); BK="$HOME/backups/full-$TS-$SITE"
umask 077; mkdir -p "$BK"; chmod 700 "$BK"
cp -p "$APP/.env" "$HOME/backups/env-before-portal-$TS-$SITE"
(cd "$APP" && "$PHP" -r 'require "vendor/autoload.php"; $e = Dotenv\Dotenv::createArrayBacked(".")->load();
  $q = fn ($v) => "\"".addcslashes((string) $v, "\\\"")."\"";
  file_put_contents($argv[1], "[client]\nhost=".$q($e["DB_HOST"] ?? "127.0.0.1")."\nport=".$q($e["DB_PORT"] ?? "3306")."\nuser=".$q($e["DB_USERNAME"] ?? "")."\npassword=".$q($e["DB_PASSWORD"] ?? "")."\n");' "$BK/.my.cnf")
mysqldump --defaults-extra-file="$BK/.my.cnf" --single-transaction --no-tablespaces --routines --default-character-set=utf8mb4 "$PDB" | gzip -9 > "$BK/database.sql.gz"
LIVE_TABLES=$(mysql --defaults-extra-file="$BK/.my.cnf" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()" "$PDB")
rm -f "$BK/.my.cnf"
tar czf "$BK/app-files.tgz" -C "$ROOT" --exclude='wafa-app/storage/framework/cache/data' --exclude='wafa-app/storage/framework/sessions' \
  --exclude='wafa-app/storage/framework/views' --warning=no-file-changed wafa-app || [ $? -eq 1 ]
tar czf "$BK/public-files.tgz" -C "$ROOT" --warning=no-file-changed public_html || [ $? -eq 1 ]
(cd "$BK" && sha256sum database.sql.gz app-files.tgz public-files.tgz > SHA256SUMS); chmod 600 "$BK"/*; umask 022
gzip -t "$BK/database.sql.gz"
DUMP_TABLES=$(gzip -dc "$BK/database.sql.gz" | grep -c '^CREATE TABLE'); MARK=$(gzip -dc "$BK/database.sql.gz" | tail -1 | grep -c 'Dump completed')
echo "backup ${BK#$HOME/}: db $(du -h "$BK/database.sql.gz" | cut -f1) tables dump=$DUMP_TABLES live=$LIVE_TABLES completed=$MARK; app $(du -h "$BK/app-files.tgz" | cut -f1); public $(du -h "$BK/public-files.tgz" | cut -f1)"
[ "$DUMP_TABLES" = "$LIVE_TABLES" ] && [ "$MARK" = 1 ] || { echo "ABORT: backup verification failed (nothing changed)"; exit 1; }
(cd "$BK" && sha256sum -c --quiet SHA256SUMS) || { echo "ABORT: backup checksum failed (nothing changed)"; exit 1; }

echo "== 2. content digest before"
DG="$HOME/deploy-work/digest-$DIGEST_REL.php"
curl -fsSL "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$DIGEST_REL/deploy/tools/content-digest.php" -o "$DG"
(cd "$APP" && "$PHP" "$DG") | vol > "$HOME/deploy-work/digest-before-$TS.txt"
echo "records: $(wc -l < "$HOME/deploy-work/digest-before-$TS.txt")"
COUNTS_BEFORE=$(counts); echo "portal before: $COUNTS_BEFORE"

echo "== 3. patch + migrations"
P="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$P"
bash "$P" "$SITE" "$BASE/deploy/releases/2026-12-20-portal-v2-production.zip" "$SUM" migrate
rm -f "$P"
cd "$APP"
mkdir -p storage/app/private/portal-exports && chmod 700 storage/app/private/portal-exports

echo "== 4. insurance months for existing lines"
"$PHP" artisan portal:rebuild-derived --no-interaction --no-ansi || stop "rebuild-derived failed"
"$PHP" artisan optimize:clear -q && "$PHP" artisan optimize -q

echo "== 5. verification"
"$PHP" artisan migrate:status --no-ansi | grep -E '2026_12_21' || stop "V2 migration missing"
"$PHP" artisan portal:status --no-ansi || stop "portal:status failed"
COUNTS_AFTER=$(counts); echo "portal after:  $COUNTS_AFTER"
[ "$COUNTS_BEFORE" = "$COUNTS_AFTER" ] || stop "portal record counts changed"
"$PHP" "$DG" | vol > "$HOME/deploy-work/digest-after-$TS.txt"; rm -f "$DG"
if cmp -s "$HOME/deploy-work/digest-before-$TS.txt" "$HOME/deploy-work/digest-after-$TS.txt"; then echo "CMS content digest: identical ($(wc -l < "$HOME/deploy-work/digest-after-$TS.txt") records)"
else diff "$HOME/deploy-work/digest-before-$TS.txt" "$HOME/deploy-work/digest-after-$TS.txt" | head -10; stop "CMS content changed"; fi
rm -f "$HOME/deploy-work/digest-before-$TS.txt" "$HOME/deploy-work/digest-after-$TS.txt"
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Production must be 0)"
echo "web: / $(curl -s -o /dev/null -w '%{http_code}' https://wafa-cbt.com/) /client/login $(curl -s -o /dev/null -w '%{http_code}' https://wafa-cbt.com/client/login)"
touch "$DONE"; echo "portal V2 production release done"
