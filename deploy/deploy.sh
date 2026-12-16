#!/usr/bin/env bash
set -euo pipefail

# Gisoo Beauty - DirectAdmin deploy script
# Run from the extracted repo root (the folder that contains public/, src/, config/).
# Safe to run repeatedly. Does NOT overwrite config.local.php or uploads.

DOMAIN_DIR="${DOMAIN_DIR:-/home/gisooahv/domains/gisooahvaz.ir}"
PUBLIC_HTML="${PUBLIC_HTML:-$DOMAIN_DIR/public_html}"
APP_DIR="${APP_DIR:-$DOMAIN_DIR/app}"

SRC_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

# Safety guard: refuse the deprecated in-place deploy if either the release
# state exists or public_html already contains the immutable gate. Keep the
# upload/config protection checks before any tree mutation.
if [ -f "$DOMAIN_DIR/state/state.json" ] || { [ -f "$PUBLIC_HTML/index.php" ] && grep -q 'GISOO_RELEASE_GATE' "$PUBLIC_HTML/index.php"; }; then
  echo "REFUSED: immutable release layout is initialized at $DOMAIN_DIR; use deploy/release.php." >&2
  exit 2
fi

PROTECTION_HELPER="$SRC_ROOT/deploy/lib/LegacyUploadProtection.php"
PROTECTION_SOURCE="$SRC_ROOT/public/uploads/.htaccess"
if [ ! -r "$PROTECTION_HELPER" ] || [ ! -r "$PROTECTION_SOURCE" ]; then
  echo "REFUSED: required uploads-protection source/helper is missing or unreadable." >&2
  exit 1
fi
php -r 'require $argv[1]; \GisooRelease\LegacyUploadProtection::readAndValidate($argv[2]);' "$PROTECTION_HELPER" "$PROTECTION_SOURCE"

CONFIG_LOCAL="$APP_DIR/config/config.local.php"
CONFIG_HASH=""
if [ -f "$CONFIG_LOCAL" ]; then
  CONFIG_HASH="$(sha256sum "$CONFIG_LOCAL" | awk '{print $1}')"
fi
UPLOADS_SNAPSHOT='{}'
if [ -d "$PUBLIC_HTML/uploads" ]; then
  UPLOADS_SNAPSHOT="$(php -r 'require $argv[1]; echo json_encode(\GisooRelease\LegacyUploadProtection::snapshotUploads($argv[2]), JSON_UNESCAPED_SLASHES);' "$PROTECTION_HELPER" "$PUBLIC_HTML/uploads")"
fi
echo "==> Deploying from $SRC_ROOT"
echo "==> public_html: $PUBLIC_HTML"
echo "==> app dir: $APP_DIR"

mkdir -p "$PUBLIC_HTML" "$APP_DIR/src" "$APP_DIR/config" "$APP_DIR/database" "$APP_DIR/docs" "$PUBLIC_HTML/uploads"
# Install the protector before touching either app tree or web assets.
php -r 'require $argv[1]; \GisooRelease\LegacyUploadProtection::install($argv[2], $argv[3]);' \
  "$PROTECTION_HELPER" "$PROTECTION_SOURCE" "$PUBLIC_HTML/uploads/.htaccess"

# Sync app code (outside web root)
if command -v rsync >/dev/null 2>&1; then
  rsync -a --delete "$SRC_ROOT/src/" "$APP_DIR/src/"
  rsync -a --delete "$SRC_ROOT/database/" "$APP_DIR/database/"
  rsync -a --delete "$SRC_ROOT/docs/" "$APP_DIR/docs/"
  rsync -a --exclude='/config.local.php' "$SRC_ROOT/config/" "$APP_DIR/config/"
else
  rm -rf "$APP_DIR/src" "$APP_DIR/database" "$APP_DIR/docs"
  cp -a "$SRC_ROOT/src" "$APP_DIR/src"
  cp -a "$SRC_ROOT/database" "$APP_DIR/database"
  cp -a "$SRC_ROOT/docs" "$APP_DIR/docs"
  find "$SRC_ROOT/config" -mindepth 1 -maxdepth 1 ! -name 'config.local.php' -exec cp -a {} "$APP_DIR/config/" \;
fi

# Never overwrite real config
if [ ! -f "$APP_DIR/config/config.local.php" ]; then
  echo "!! WARNING: $APP_DIR/config/config.local.php not found. Create it from config.example.php"
fi

# Sync public web root
if command -v rsync >/dev/null 2>&1; then
  rsync -a --delete --exclude 'uploads/' "$SRC_ROOT/public/" "$PUBLIC_HTML/"
else
  # fallback without rsync: copy but keep uploads
  find "$PUBLIC_HTML" -mindepth 1 -maxdepth 1 ! -name 'uploads' -exec rm -rf {} +
  find "$SRC_ROOT/public" -mindepth 1 -maxdepth 1 ! -name 'uploads' -exec cp -a {} "$PUBLIC_HTML/" \;
fi

# Keep the optional placeholder; do not sync or replace runtime upload files.
mkdir -p "$PUBLIC_HTML/uploads"
if [ -f "$SRC_ROOT/public/uploads/.gitkeep" ] && [ ! -f "$PUBLIC_HTML/uploads/.gitkeep" ]; then
  cp "$SRC_ROOT/public/uploads/.gitkeep" "$PUBLIC_HTML/uploads/.gitkeep"
  cmp -s "$SRC_ROOT/public/uploads/.gitkeep" "$PUBLIC_HTML/uploads/.gitkeep"
fi

# Adjust entrypoint for DirectAdmin layout
php -r "$(cat <<'PHP'
$f = $argv[1];
$s = file_get_contents($f);
$s2 = str_replace(
    "dirname(__DIR__) . '/src/bootstrap.php'",
    "dirname(__DIR__) . '/app/src/bootstrap.php'",
    $s
);
if ($s2 === $s && strpos($s, '/app/src/bootstrap.php') === false) {
    fwrite(STDERR, "index.php pattern not found\n");
    exit(1);
}
file_put_contents($f, $s2);
PHP
)" "$PUBLIC_HTML/index.php"

if [ -n "$CONFIG_HASH" ]; then
  if [ ! -f "$CONFIG_LOCAL" ] || [ "$(sha256sum "$CONFIG_LOCAL" | awk '{print $1}')" != "$CONFIG_HASH" ]; then
    echo "ERROR: private config changed or disappeared during deploy." >&2
    exit 1
  fi
fi
php -r 'require $argv[1]; \GisooRelease\LegacyUploadProtection::assertUploadsPreserved(json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR), $argv[3]);' \
  "$PROTECTION_HELPER" "$UPLOADS_SNAPSHOT" "$PUBLIC_HTML/uploads"

echo "==> Deploy complete."
