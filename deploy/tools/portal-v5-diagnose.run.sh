#!/bin/bash
# READ-ONLY diagnosis of a stopped V5 patch (one-off cron):  curl …/portal-v5-diagnose.run.sh | bash -s wafa-cbt.com
# Prints markers, newest backups, how many replaced files still match the V4 baseline vs the V5 package, migration state,
# portal flag, new tables and aggregate figures. Changes nothing.
set -uo pipefail
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
REL=40cc1a3181e5c3a02918225fe33dbd5d47f74b6a
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
for f in "$HOME"/deploy-work/portal-v5-*; do [ -e "$f" ] && echo "marker: ${f##*/} $(head -c 200 "$f" 2>/dev/null)"; done
ls -1dt "$HOME/backups/"*"-$1" 2>/dev/null | head -3 | while read -r d; do echo "backup ${d#$HOME/}: $(ls "$d" | tr '\n' ' ')"; done
ls -1dt "$HOME/deploy-work/"*"-$1" 2>/dev/null | head -2 | while read -r d; do echo "leftover work dir ${d#$HOME/}: $(ls "$d" | tr '\n' ' ')"; done
T=$(mktemp -d); curl -fsSL "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL/deploy/releases/2026-12-20-portal-v5.zip" -o "$T/r.zip"
"$PHP" -r '$z=new ZipArchive; $z->open($argv[1]); $z->extractTo($argv[2]);' "$T/r.zip" "$T/x"
echo "files still at V4 baseline: $(cd "$ROOT" && sha256sum -c "$T/x/baseline.sha256" 2>/dev/null | grep -c ': OK$') of $(wc -l < "$T/x/baseline.sha256")"
(cd "$ROOT" && sha256sum -c "$T/x/baseline.sha256" 2>&1 | grep -v ': OK$' | head -5 | sed 's/^/not V4: /')
(cd "$T/x/files" && find . -type f ! -path './public_html/build/*' | sed 's#^\./##') > "$T/list"
n=0; v=0; while read -r f; do n=$((n+1)); [ -f "$ROOT/$f" ] && cmp -s "$T/x/files/$f" "$ROOT/$f" && v=$((v+1)); done < "$T/list"
echo "files identical to V5 package (excluding build): $v of $n"
rm -rf "$T"
cd "$APP"
"$PHP" artisan migrate:status --no-interaction 2>&1 | grep -E '2026_12_2[1-4]' | sed 's/  */ /g'
grep -E '^PORTAL_ENABLED=' .env
"$PHP" artisan route:list --path=client --no-ansi 2>&1 | tail -2
"$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\DB::class; $s = Illuminate\Support\Facades\Schema::class;
  echo "tables: requests=".($s::hasTable("portal_service_requests") ? "yes" : "no")." notifications=".($s::hasTable("portal_notifications") ? "yes" : "no")." session_epoch=".($s::hasColumn("portal_client_users", "session_epoch") ? "yes" : "no")."\n";
  $c = $d::table("portal_clients")->where("slug", "kazyon")->first(); $q = fn () => $d::table("portal_claims")->where("client_id", $c->id)->where("published", true);
  echo "lines=".$q()->count()." amount=".number_format((float) $q()->sum("amount"), 4, ".", "")." members=".$d::table("portal_members")->where("client_id", $c->id)->where("published", true)->count()." users=".$d::table("portal_client_users")->count()."\n";' 2>&1 | tail -3
tail -c 1500 storage/logs/laravel.log 2>/dev/null | grep -oE '(local|production)\.(ERROR|CRITICAL): [^{]{0,240}' | tail -3
