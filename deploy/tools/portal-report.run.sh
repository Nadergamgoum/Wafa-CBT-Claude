#!/bin/bash
# READ-ONLY portal report (one-off cron):  ... | bash -s <site>   (stage2.wafa-cbt.com or wafa-cbt.com)
# Prints the recent backup folders, the last migrations and `php artisan portal:status`. Changes nothing.
set -uo pipefail
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
APP="$HOME/domains/$1/wafa-app"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
echo "== $1 $(date -u +%FT%TZ)"
echo "backups:"; ls -1dt "$HOME/backups/"*"$1"* 2>/dev/null | head -4 | xargs -r -n1 basename
for d in $(ls -1dt "$HOME/backups/patch-"*"-$1" 2>/dev/null | head -1); do echo "latest patch backup contents:"; ls -1 "$d" | head; du -sh "$d" | cut -f1; done
echo "done markers:"; ls -1t "$HOME/deploy-work/"*.done 2>/dev/null | head -3 | xargs -r -n1 basename
cd "$APP" || exit 1
echo "flags: $(grep -E '^(PORTAL_ENABLED|PORTAL_DEMO_DATA|SEO_FORCE_NOINDEX)=' .env | tr '\n' ' ')"
"$PHP" artisan migrate:status --no-ansi 2>&1 | grep -E '2026_12_1[0-9]|2026_12_2|Pending' | tail -4
"$PHP" artisan portal:status --no-ansi 2>&1; echo "portal:status exit=$?"
