#!/bin/bash
# Prepared-workbook release — STAGE2 ONLY (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# Code + migration (amounts to 4 decimals, admin-only original/offline columns). Stage2 keeps its SYNTHETIC demo:
# no real workbook is ever copied or imported here. Every published figure must be identical after the migration.
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=177a8511dcdff729f1e18acc06bbc462a4fe0694
SUM=879a46c2604f765becf3cb3563a3374e6c7b3c49d8ac52099fd648353d229aa4
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
grep -q '^PORTAL_DEMO_DATA=true' "$APP/.env" || { echo "ABORT: Stage2 is not in demo mode"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups" "$HOME/deploy-work"
LOG="$HOME/deploy-work/prepared-workbook-stage2-$REL.log"; touch "$LOG"; chmod 600 "$LOG"; # Output also goes to the private log (cron shells have no /dev/fd, so a pipe is used).
{
DONE="$HOME/deploy-work/prepared-workbook-stage2-$REL.done"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
figures() { (cd "$APP" && "$PHP" artisan tinker --execute='$q = fn () => DB::table("portal_claims")->where("published", 1); echo $q()->count()." lines ".number_format((float) $q()->sum("amount"), 2, ".", "")." amount ".$q()->where("amount", 0)->count()." zero ".DB::table("portal_claims")->count()." rows\n";' 2>/dev/null | tail -1); }
BEFORE=$(figures); echo "before: $BEFORE"
S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-20-portal-prepared-workbook.zip" "$SUM" migrate
rm -f "$S"
cd "$APP"
AFTER=$(figures); echo "after:  $AFTER"
[ "$BEFORE" = "$AFTER" ] && echo "figures identical" || echo "FIGURES CHANGED"
"$PHP" artisan tinker --execute='echo "columns: ".implode(",", array_intersect(Schema::getColumnListing("portal_claims"), ["amount", "amount_original", "amount_offline"]))." amount type ".collect(Schema::getColumns("portal_claims"))->firstWhere("name", "amount")["type"]."\n";' 2>/dev/null | tail -1
"$PHP" artisan portal:status --no-ansi | head -20 || true
for u in / /client/login /client/dashboard; do echo "web $u $(curl -s -o /dev/null -w '%{http_code}' "https://stage2.wafa-cbt.com$u")"; done
[ "$BEFORE" = "$AFTER" ] && touch "$DONE" && echo "prepared-workbook Stage2 release done"
} 2>&1 | tee -a "$LOG"
exit "${PIPESTATUS[0]}"
