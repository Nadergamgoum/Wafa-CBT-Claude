#!/usr/bin/env bash
# Builds a small Hostinger patch release from the working tree:
#   scripts/build-patch.sh <name> <git-base-commit> <file>...      (paths relative to the repo)
# Repo paths are mapped to the server layout: public/... -> public_html/..., everything else -> wafa-app/...
# baseline.sha256 records the BASE commit's version of every replaced application file, so the
# server can refuse to apply the patch on top of unexpected code. public/build is always included.
# Optional: ALT_BASE=<commit> ALT_PATHS='<shell glob>' takes the baseline of matching files from another commit
# (e.g. resources/css, which earlier asset-only patches did not ship, so the server still holds an older copy).
set -euo pipefail
NAME=$1; BASE=$2; shift 2
ROOT=$(cd "$(dirname "$0")/.." && pwd); T=$(mktemp -d); mkdir -p "$T/files"
map() { case "$1" in public/*) echo "public_html/${1#public/}";; *) echo "wafa-app/$1";; esac; }
: > "$T/baseline.sha256"
for f in "$@"; do
  d=$(map "$f"); mkdir -p "$T/files/$(dirname "$d")"; cp "$ROOT/$f" "$T/files/$d"
  B=$BASE; if [ -n "${ALT_BASE:-}" ]; then case "$f" in $ALT_PATHS) B=$ALT_BASE;; esac; fi
  case "$f" in public/*) ;; *) if git -C "$ROOT" cat-file -e "$B:$f" 2>/dev/null; then
      echo "$(git -C "$ROOT" show "$B:$f" | sha256sum | cut -d' ' -f1)  $d" >> "$T/baseline.sha256"; fi;; esac
done
mkdir -p "$T/files/public_html/build"; cp -R "$ROOT/public/build/." "$T/files/public_html/build/"
mkdir -p "$ROOT/deploy/releases"; rm -f "$ROOT/deploy/releases/$NAME.zip"
(cd "$T" && zip -qrX9 "$ROOT/deploy/releases/$NAME.zip" baseline.sha256 files)
sha256sum "$ROOT/deploy/releases/$NAME.zip"; rm -rf "$T"
