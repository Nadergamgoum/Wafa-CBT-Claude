#!/bin/bash
# Launcher for the 2026-12-19 client-portal release — STAGE2 ONLY (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# Adds the multi-client medical-insurance analytics portal (/client/*) and its Super Admin screens.
# hostinger-patch.sh verifies the checksum and the baseline of every replaced file BEFORE changing anything,
# backs up replaced files and takes a full private database backup, then runs the new portal migration on
# STAGE2'S OWN database. The portal stays switched off (404) anywhere PORTAL_ENABLED is not "true";
# this launcher sets it only in Stage2's .env. Afterwards the SYNTHETIC Kazyon demo dataset is seeded.
# Production is never touched: the site guard and the APP_URL check both refuse anything but Stage2.
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=f4a91fbe9be1d8ef413f6db340f20802feaa12ce
SUM=7030ba698b535cdf203b37196847fc244bcb1548f1307fe8a168a67d265c458f
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
grep -q '^APP_URL=https://stage2\.wafa-cbt\.com' "$APP/.env" || { echo "ABORT: .env is not Stage2"; exit 1; }
mkdir -p "$HOME/deploy-work" "$HOME/backups" && chmod 700 "$HOME/backups"
DONE="$HOME/deploy-work/portal-$REL.done"
[ -e "$DONE" ] && { echo "already deployed ($DONE)"; exit 0; }
exec 9>"$HOME/deploy-work/portal.lock"; flock -n 9 || { echo "another run is in progress"; exit 0; }
cp -p "$APP/.env" "$HOME/backups/env-before-portal-$(date +%Y%m%d-%H%M%S)-$1" && chmod 600 "$HOME/backups"/env-before-portal-*
grep -q '^PORTAL_ENABLED=' "$APP/.env" || printf '\nPORTAL_ENABLED=true\n' >> "$APP/.env"
echo "PORTAL_ENABLED: $(grep '^PORTAL_ENABLED=' "$APP/.env" | cut -d= -f2)"
S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-19-portal-stage2.zip" "$SUM" migrate
rm -f "$S"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
cd "$APP" && "$PHP" artisan db:seed --class=KazyonDemoSeeder --force --no-interaction 2>&1 | tail -2
"$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = App\Models\Portal\Client::where("slug", "kazyon")->first();
echo "demo client: ".$c->name." (is_demo=".(int) $c->is_demo.")\n";
echo "claim lines: ".App\Models\Portal\Claim::where("client_id", $c->id)->where("published", true)->count().", total: ".number_format((float) App\Models\Portal\Claim::where("client_id", $c->id)->where("published", true)->sum("amount"), 2)."\n";
echo "active members: ".App\Models\Portal\Member::where("client_id", $c->id)->where("published", true)->count()."\n";'
mkdir -p storage/app/private/portal-imports && chmod 700 storage/app/private/portal-imports
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo 0) blanket-disallow lines (Stage2 must stay noindex)"
touch "$DONE"; echo "portal release done"
