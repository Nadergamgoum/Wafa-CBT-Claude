#!/bin/bash
# Launcher for the 2026-12-16 client final revisions (one-off cron):  ... | bash -s stage2.wafa-cbt.com
# STAGE2 FIRST. Runs the data migration after a private database backup (hostinger-patch.sh "migrate").
# Before that, the photo files the migration removes (the one photo the client asked to remove and its
# generated variants) are copied into a private backup folder outside public_html, so a rollback can restore them.
set -euo pipefail
[ "${1:-}" = "stage2.wafa-cbt.com" ] || { echo "ABORT: this launcher is for stage2.wafa-cbt.com only"; exit 1; }
REL=1351b1ec7fa49c07dcccf19fa1718a7cd36d6e67
SUM=4df72f9da677d9b2b56191e3a24b37e14ac5fe7fe27325b406e8809ea947079f
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"
mkdir -p "$HOME/backups" && chmod 700 "$HOME/backups"
MB="$HOME/backups/media-removed-$(date +%Y%m%d-%H%M%S)-$1.tgz"
(cd "$ROOT/public_html/uploads" && ls wafa/engagement-3.26.40-PM-7.* wafa/engagement-3.26.40-PM-7-[0-9]*.* 2>/dev/null | tar czf "$MB" -T -) && echo "media backup=$MB ($(tar tzf "$MB" | wc -l) files)" || echo "media backup: nothing to back up"
mkdir -p "$HOME/deploy-work"; S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-16-final-revisions.zip" "$SUM" migrate
rm -f "$S"
# The removed photo is no longer part of the seed assets either.
rm -f "$ROOT/wafa-app/database/seeders/assets/engagement/engagement-3.26.40-PM-7.jpg"
echo "public files left for the removed photo: $(ls "$ROOT/public_html/uploads/wafa/" | grep -c '^engagement-3\.26\.40-PM-7[.-]' || true)"
