#!/bin/bash
# Launcher for the client portal V3 release — STAGE2 ONLY (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# hostinger-patch.sh verifies the checksum and the baseline of every replaced file (portal code must be 29b0663),
# backs up replaced files and Stage2's own database, then rebuilds caches. V3 has no migration and changes no data.
# Stage2 keeps its SYNTHETIC demo. Production is never touched (site guard + APP_URL check).
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=32d91212beb9697fa1936b21567c31d0ebae11a9
SUM=e1c0c5367fe40ebe6e08d531e628740ffb60e1a238de8ecb799f77263cc6bab3
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
grep -q '^PORTAL_DEMO_DATA=true' "$APP/.env" || { echo "ABORT: Stage2 is not in demo mode"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/portal-v3-stage2-$REL.done"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
amount() { (cd "$APP" && "$PHP" artisan tinker --execute='echo DB::table("portal_claims")->where("published",1)->count()." lines ".round((float) DB::table("portal_claims")->where("published",1)->sum("amount"),2)." amount\n";' 2>/dev/null | tail -1); }
echo "before: $(amount)"
S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-20-portal-v3.zip" "$SUM" migrate
rm -f "$S"
cd "$APP"
echo "after:  $(amount)"
"$PHP" artisan portal:status || true
for u in / /client/login /client/dashboard; do echo "web $u $(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com$u")"; done
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Stage2 must stay noindex)"
touch "$DONE"; echo "portal V3 Stage2 release done"
