#!/bin/bash
# Launcher for the client portal V2 release — STAGE2 ONLY (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# hostinger-patch.sh verifies the checksum and the baseline of every replaced file, backs up replaced files and
# Stage2's database, then runs the V2 migration on STAGE2'S OWN database. Stage2 keeps the SYNTHETIC demo
# (PORTAL_DEMO_DATA=true in Stage2's .env only); the demo is re-seeded with insurance months. Production is never
# touched (site guard + APP_URL check).
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=101444fdce320a9e1e01256493a98abef1e7555e
SUM=7696a35dfb8804d182dcae8b0d0a97b0119880010e278afd41a474adf5b81350
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
grep -q '^PORTAL_DEMO_DATA=true' "$APP/.env" || { echo "ABORT: Stage2 is not in demo mode"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/portal-v2-$REL.done"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-20-portal-v2-stage2.zip" "$SUM" migrate
rm -f "$S"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
cd "$APP" && "$PHP" artisan config:clear -q
"$PHP" artisan portal:rebuild-derived --dry-run --no-interaction 2>&1 | tail -3
"$PHP" artisan db:seed --class=KazyonDemoSeeder --force --no-interaction 2>&1 | tail -2
"$PHP" artisan portal:rebuild-derived --no-interaction 2>&1 | tail -3
"$PHP" artisan optimize -q
"$PHP" artisan portal:status || true
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Stage2 must stay noindex)"
touch "$DONE"; echo "portal V2 Stage2 release done"
