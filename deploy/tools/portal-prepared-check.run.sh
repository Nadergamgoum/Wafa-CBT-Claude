#!/bin/bash
# READ-ONLY pre-check of the prepared six-month import on Production (one-off cron):  ... | bash -s <tool-commit>
# Runs portal-prepared-import.php with CHECK_ONLY=1 (verifies file, policy and the published months; changes nothing)
# with PHP errors shown. Output also goes to ~/deploy-work/prepared-check.log (mode 600).
set -uo pipefail
REL=${1:?commit}; APP="$HOME/domains/wafa-cbt.com/wafa-app"; LOG="$HOME/deploy-work/prepared-check.log"; touch "$LOG"; chmod 600 "$LOG"
{
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
echo "check $(date -u +%FT%TZ) php=$PHP"
T="$HOME/deploy-work/prepared-check-$REL.php"
curl -fsSL "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL/deploy/tools/portal-prepared-import.php" -o "$T" && echo "tool $(wc -c < "$T") bytes"
ls -l "$HOME/deploy-work/kazyon-m1-6.xlsx" "$HOME/deploy-work/kazyon-m1-6.expect.json" | awk '{print $1, $5, $NF}' | sed "s#$HOME/##"
cd "$APP" && CHECK_ONLY=1 "$PHP" -d display_errors=stderr -d error_reporting=-1 -d memory_limit=1536M "$T" kazyon "$HOME/deploy-work/kazyon-m1-6.xlsx" "$HOME/deploy-work/kazyon-m1-6.expect.json"; echo "rc=$?"
rm -f "$T"
} 2>&1 | tee -a "$LOG"
