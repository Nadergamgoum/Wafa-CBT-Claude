#!/bin/bash
# Applies a small, verified release to one WAFA site on Hostinger shared hosting.
# Usage (run by a one-off cron job):  bash hostinger-patch.sh <site-domain> <release-url> <release-sha256>
#   e.g. stage2.wafa-cbt.com  https://raw.githubusercontent.com/<repo>/<commit>/deploy/releases/<name>.zip  <sha256>
# Safety: verifies the release checksum and every server file the release replaces (baseline.sha256)
# BEFORE changing anything, backs up all replaced files outside public_html, keeps .env, storage,
# uploads and the database untouched, then clears and rebuilds Laravel's caches.
set -euo pipefail
SITE="$1"; URL="$2"; SUM="$3"
ROOT="$HOME/domains/$SITE"
[ -d "$ROOT/wafa-app" ] && [ -d "$ROOT/public_html" ] || { echo "ABORT: $ROOT is not a WAFA site"; exit 1; }
PHP=$(for p in /opt/alt/php83/usr/bin/php /opt/alt/php84/usr/bin/php /usr/bin/php php; do command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_VERSION_ID>=80300?0:1);' 2>/dev/null && { echo "$p"; break; }; done)
[ -n "$PHP" ] || { echo "ABORT: no PHP >= 8.3 CLI found"; exit 1; }
TS=$(date +%Y%m%d-%H%M%S); WORK="$HOME/deploy-work/$TS-$SITE"; BK="$HOME/backups/patch-$TS-$SITE"
mkdir -p "$WORK" "$BK"; chmod 700 "$HOME/backups" "$HOME/deploy-work" 2>/dev/null || true
echo "site=$SITE php=$($PHP -r 'echo PHP_VERSION;')"
curl -fsSL "$URL" -o "$WORK/release.zip"
echo "$SUM  $WORK/release.zip" | sha256sum -c - >/dev/null || { echo "ABORT: release checksum mismatch"; exit 1; }
mkdir "$WORK/x"; "$PHP" -r '$z=new ZipArchive; if($z->open($argv[1])!==true) exit(1); $z->extractTo($argv[2]); $z->close();' "$WORK/release.zip" "$WORK/x"
cd "$ROOT"
if [ -f "$WORK/x/baseline.sha256" ]; then
  sha256sum -c "$WORK/x/baseline.sha256" >/dev/null 2>&1 || { echo "ABORT: server files differ from the expected baseline:"; sha256sum -c "$WORK/x/baseline.sha256" 2>&1 | grep -v ': OK$' || true; exit 1; }
  echo "baseline verified"
fi
(cd "$WORK/x/files" && find . -type f | sed 's#^\./##') > "$WORK/list.txt"
while read -r f; do [ -e "$f" ] && echo "$f"; done < "$WORK/list.txt" > "$WORK/existing.txt"
tar czf "$BK/replaced-files.tgz" -T "$WORK/existing.txt"; cp "$WORK/list.txt" "$BK/release-file-list.txt"
echo "backup=$BK ($(wc -l < "$WORK/existing.txt") files)"
cp -R "$WORK/x/files/." "$ROOT/"
cd "$ROOT/wafa-app" && "$PHP" artisan optimize:clear >/dev/null && "$PHP" artisan optimize >/dev/null && echo "caches rebuilt"
rm -rf "$WORK"; echo "DONE $(wc -l < "$BK/release-file-list.txt") files"
