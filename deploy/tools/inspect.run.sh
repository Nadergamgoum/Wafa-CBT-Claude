#!/bin/bash
# READ-ONLY media/settings inspection (one-off cron):  ... | bash -s <site>   — changes nothing.
set -euo pipefail
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
REL=667dd202ecd9972dc3e0aa1c780cbee958db8991
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
mkdir -p "$HOME/deploy-work"; S="$HOME/deploy-work/inspect-$REL.php"
curl -fsSL "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL/deploy/tools/inspect-media.php" -o "$S"
cd "$HOME/domains/$1/wafa-app" && "$PHP" "$S" 2>&1 | head -c 60000
rm -f "$S"
