#!/bin/bash
# READ-ONLY CMS content digest (one-off cron):  ... | bash -s <site>   — changes nothing, prints only hashes and counts.
set -euo pipefail
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
REL=9a7283deb0aabea5a7dd57fd7675e17617210d9b
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
mkdir -p "$HOME/deploy-work"; S="$HOME/deploy-work/digest-$REL.php"
curl -fsSL "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL/deploy/tools/content-digest.php" -o "$S"
cd "$HOME/domains/$1/wafa-app" && "$PHP" "$S" 2>&1 | head -c 60000
rm -f "$S"
