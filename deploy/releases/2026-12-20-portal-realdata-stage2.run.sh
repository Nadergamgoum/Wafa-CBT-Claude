#!/bin/bash
# Launcher for the 2026-12-20 portal real-data-mode release — STAGE2 ONLY (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# hostinger-patch.sh verifies the checksum and the baseline of every replaced file, backs up replaced files and
# Stage2's database, then runs the reporting-dates migration on STAGE2'S OWN database.
# Stage2 keeps the SYNTHETIC demo: PORTAL_DEMO_DATA=true is set in Stage2's .env only, and the demo is re-seeded
# so its imports carry reporting dates. Production is never touched (site guard + APP_URL check).
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=162b04ef0754b90bd7ed17b9ec556b9ad738510c
SUM=e3fe92241578605ed1c2e71936477a21d6028c5129a3cb595acd607fb990dbd8
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/portal-realdata-$REL.done"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
cp -p "$APP/.env" "$HOME/backups/env-before-portal-realdata-$(date +%Y%m%d-%H%M%S)-$1" && chmod 600 "$HOME/backups"/env-before-portal-*
grep -q '^PORTAL_DEMO_DATA=' "$APP/.env" || printf 'PORTAL_DEMO_DATA=true\n' >> "$APP/.env"
echo "PORTAL_ENABLED=$(grep '^PORTAL_ENABLED=' "$APP/.env" | cut -d= -f2) PORTAL_DEMO_DATA=$(grep '^PORTAL_DEMO_DATA=' "$APP/.env" | cut -d= -f2)"
S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-20-portal-realdata-stage2.zip" "$SUM" migrate
rm -f "$S"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
cd "$APP" && "$PHP" artisan config:clear -q && "$PHP" artisan db:seed --class=KazyonDemoSeeder --force --no-interaction 2>&1 | tail -2
"$PHP" artisan optimize -q
"$PHP" artisan portal:status || true
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Stage2 must stay noindex)"
touch "$DONE"; echo "portal real-data release done"
