#!/bin/bash
# READ-ONLY family-linkage analysis (one-off cron):  curl …/portal-family-analysis.run.sh | bash -s wafa-cbt.com <commit>
# Aggregates and identifier shapes only (no names or numbers). Changes nothing.
set -uo pipefail
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
REL="${2:?commit}"; APP="$HOME/domains/$1/wafa-app"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
T="$HOME/deploy-work/portal-family-analysis-$REL.php"; umask 077
curl -fsSL "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL/deploy/tools/portal-family-analysis.php" -o "$T" || { echo "ABORT: download failed"; exit 1; }
cd "$APP" && "$PHP" -d memory_limit=1536M "$T" kazyon 2>&1 | tee "$HOME/deploy-work/family-analysis-$1.txt"
rm -f "$T"
