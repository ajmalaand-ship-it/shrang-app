#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/home/shrang/laravel-app"
SRC="$APP_DIR/resources/css/shrang.css"
DST="$APP_DIR/public/css/shrang.css"
BACKUP_DIR="$APP_DIR/public/css/backups"
STAMP="$(date +%Y%m%d-%H%M%S)"

cd "$APP_DIR"

if [ ! -f "$SRC" ]; then
  echo "ERROR: Source CSS not found: $SRC"
  exit 1
fi

SRC_SIZE="$(stat -c %s "$SRC")"

# Safety guard: the real Shrang global CSS is currently around 82K.
# Refuse to deploy a tiny/incomplete source file like the old 15K copy.
if [ "$SRC_SIZE" -lt 50000 ]; then
  echo "ERROR: Source CSS looks too small ($SRC_SIZE bytes). Refusing to overwrite public/css/shrang.css."
  echo "Expected current global CSS to be larger than 50000 bytes."
  exit 1
fi

mkdir -p "$BACKUP_DIR"

if [ -f "$DST" ]; then
  cp "$DST" "$BACKUP_DIR/shrang.css.$STAMP.bak"
fi

cp "$SRC" "$DST"
chown shrang:shrang "$DST" 2>/dev/null || true

php artisan view:clear >/dev/null
php artisan cache:clear >/dev/null

echo "Deployed Shrang global CSS safely."
echo "Source: $SRC"
echo "Public: $DST"
echo "Backup: $BACKUP_DIR/shrang.css.$STAMP.bak"
echo
ls -lah "$SRC" "$DST"
echo
sha256sum "$SRC" "$DST"
