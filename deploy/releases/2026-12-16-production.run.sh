#!/bin/bash
# Launcher for the cumulative 2026-12-16 PRODUCTION release (one-off cron):  ... | bash -s wafa-cbt.com
# Contains every change Stage2 received since the Dec 12 production release (Dec 13 UX refinement + fix,
# mobile UX pass, client final revisions) as one patch on top of commit 4dc0926 (what production runs).
# hostinger-patch.sh verifies the checksum and the baseline of every replaced file BEFORE changing anything,
# backs up replaced files and takes a full private database backup, then runs the two pending migrations
# (2026_12_13 homepage/brand, 2026_12_16 client revisions) on PRODUCTION'S OWN database. No Stage2 data is used.
set -euo pipefail
[ "${1:-}" = "wafa-cbt.com" ] || { echo "ABORT: this launcher is for wafa-cbt.com only"; exit 1; }
REL=c6709d9fa991147b5efdf8167b7a30561ddc630a
SUM=29e5085dbb71bff341348e6e4085d5235027bd6211630630a73866e23a8448fb
BASE=https://raw.githubusercontent.com/Nadergamgoum/Wafa-CBT-Claude/$REL
ROOT="$HOME/domains/$1"
mkdir -p "$HOME/backups" && chmod 700 "$HOME/backups"
MB="$HOME/backups/media-removed-$(date +%Y%m%d-%H%M%S)-$1.tgz"
(cd "$ROOT/public_html/uploads" && ls wafa/engagement-3.26.40-PM-7.* wafa/engagement-3.26.40-PM-7-[0-9]*.* 2>/dev/null | tar czf "$MB" -T -) && echo "media backup=$MB ($(tar tzf "$MB" | wc -l) files)" || echo "media backup: nothing to back up"
mkdir -p "$HOME/deploy-work"; S="$HOME/deploy-work/hostinger-patch-$REL.sh"
curl -fsSL "$BASE/deploy/hostinger-patch.sh" -o "$S"
bash "$S" "$1" "$BASE/deploy/releases/2026-12-16-production.zip" "$SUM" migrate
rm -f "$S"
rm -f "$ROOT/wafa-app/database/seeders/assets/engagement/engagement-3.26.40-PM-7.jpg"
echo "public files left for the removed photo: $(ls "$ROOT/public_html/uploads/wafa/" | grep -c '^engagement-3\.26\.40-PM-7[.-]' || true)"
echo "robots: $(grep -c '^Disallow: /$' "$ROOT/public_html/robots.txt" 2>/dev/null || echo none) blanket-disallow lines (must be 0 on production)"
