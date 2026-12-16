#!/bin/bash
# READ-ONLY server audit (one-off cron):  curl …/audit.run.sh | bash -s <site>
# Prints permissions, exposure checks, cron/backup/deploy-work inventory and the application audit
# (deploy/tools/server-audit.php). Never prints secret values. Changes nothing (only a temp copy of the PHP tool).
set -uo pipefail
case "${1:-}" in stage2.wafa-cbt.com|wafa-cbt.com) ;; *) echo "ABORT: unknown site"; exit 1;; esac
REL=9723f68493f51a2efff4c42edf656eade147738a
SITE=$1; ROOT="$HOME/domains/$SITE"; APP="$ROOT/wafa-app"; PUB="$ROOT/public_html"
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
echo "== site $SITE  php-cli $($PHP -r 'echo PHP_VERSION;')"
echo "== permissions (mode owner path)"
for p in "$HOME" "$ROOT" "$APP" "$APP/.env" "$APP/storage" "$APP/storage/logs" "$APP/storage/framework/sessions" "$APP/bootstrap/cache" "$PUB" "$PUB/index.php" "$PUB/.htaccess" "$PUB/uploads" "$PUB/uploads/.htaccess" "$HOME/backups" "$HOME/deploy-work"; do
  [ -e "$p" ] && echo "$(stat -c '%a %U' "$p") ${p#$HOME/}" || echo "--- missing ${p#$HOME/}"
done
echo "world-writable files/dirs under wafa-app (excluding vendor): $(find "$APP" -path "$APP/vendor" -prune -o -perm -o+w -print 2>/dev/null | wc -l)"
echo "world-writable under public_html: $(find "$PUB" -perm -o+w 2>/dev/null | wc -l)"
echo "== public_html top level"; ls -la "$PUB" | awk 'NR>1{print $1, $5, $9}'
echo "== sensitive-looking files inside public_html (should be none)"
find "$PUB" \( -name '.env*' -o -name '*.sql' -o -name '*.sql.gz' -o -name '*.zip' -o -name '*.tgz' -o -name '*.tar*' -o -name '*.bak' -o -name '*.log' -o -name '.git' -o -name 'composer.json' -o -name '*.sh' \) -print 2>/dev/null | sed "s#$HOME/##" | head -40
echo "php files under uploads (should be none): $(find "$PUB/uploads" -name '*.php*' 2>/dev/null | wc -l)"
[ -f "$PUB/uploads/.htaccess" ] && { echo "uploads/.htaccess:"; sed 's/^/   /' "$PUB/uploads/.htaccess"; }
echo "== storage sizes"; timeout 60 du -sh "$APP/storage/logs" "$APP/storage/framework/sessions" "$PUB/uploads" "$APP" 2>/dev/null | sed "s#$HOME/##"
echo "== home directory (names only)"; ls -A "$HOME" | tr '\n' ' '; echo
echo "== domains"; ls "$HOME/domains"
echo "== backups (newest first; total $(timeout 60 du -sh "$HOME/backups" 2>/dev/null | cut -f1))"; ls -lt "$HOME/backups" 2>/dev/null | awk 'NR>1{print $1, $5, $6, $7, $8, $9}' | head -40
echo "== deploy-work leftovers"; find "$HOME/deploy-work" -maxdepth 2 2>/dev/null | sed "s#$HOME/##" | head -40
echo "== user crontab"; crontab -l 2>/dev/null | sed 's/^/   /' || echo "   (none / not readable)"
echo "== application audit"
mkdir -p "$HOME/deploy-work"; S="$HOME/deploy-work/audit-$REL.php"
curl -fsSL "https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL/deploy/tools/server-audit.php" -o "$S"
cd "$APP" && "$PHP" "$S" 2>&1 | head -c 50000
rm -f "$S"
