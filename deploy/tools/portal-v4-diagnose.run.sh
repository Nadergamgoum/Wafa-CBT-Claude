#!/bin/bash
# READ-ONLY diagnosis of a stopped V4 patch (one-off cron):  curl …/portal-v4-diagnose.run.sh | bash -s wafa-cbt.com
# Prints: markers, newest backups, which replaced files differ from the package baseline (paths only), migration state.
set -uo pipefail
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
REL=e542699b0c4e866a48be8c6688e96dd4243c2aba
ROOT="$HOME/domains/$1"; APP="$ROOT/wafa-app"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
echo "markers: $(ls -1 "$HOME/deploy-work" | grep -E 'portal-v4-' | tr '\n' ' ')"
for f in "$HOME"/deploy-work/portal-v4-*.failed; do [ -e "$f" ] && echo "FAILED: $(cat "$f")"; done
ls -1dt "$HOME/backups/"*"-$1" 2>/dev/null | head -3 | while read -r d; do echo "backup ${d#$HOME/}: $(ls "$d" | tr '\n' ' ')"; done
ls -1dt "$HOME/deploy-work/"*"-$1" 2>/dev/null | head -2 | sed "s#$HOME/#work #"
T=$(mktemp -d); curl -fsSL "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL/deploy/releases/2026-12-20-portal-v4.zip" -o "$T/r.zip"
"$PHP" -r '$z=new ZipArchive; $z->open($argv[1]); $z->extractTo($argv[2]);' "$T/r.zip" "$T/x"
(cd "$ROOT" && sha256sum -c "$T/x/baseline.sha256" 2>&1 | grep -v ': OK$' | sed 's/^/baseline: /')
echo "baseline files: $(wc -l < "$T/x/baseline.sha256")"
rm -rf "$T"
cd "$APP" && "$PHP" artisan migrate:status --no-interaction 2>&1 | grep -E '2026_12_2[1-3]' | sed 's/  */ /g'
grep -E '^PORTAL_ENABLED=' .env
"$PHP" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  echo "value_mappings table: ".(Illuminate\Support\Facades\Schema::hasTable("portal_value_mappings") ? "yes" : "no")." plan_label column: ".(Illuminate\Support\Facades\Schema::hasColumn("portal_claims", "plan_label") ? "yes" : "no")."\n";'
