#!/usr/bin/env bash
set -euo pipefail

# Gisoo Beauty - DirectAdmin deploy script
# Run from the extracted repo root (the folder that contains public/, src/, config/).
# Safe to run repeatedly. Does NOT overwrite config.local.php or uploads.

DOMAIN_DIR="${DOMAIN_DIR:-/home/gisooahv/domains/gisooahvaz.ir}"
PUBLIC_HTML="${PUBLIC_HTML:-$DOMAIN_DIR/public_html}"
APP_DIR="${APP_DIR:-$DOMAIN_DIR/app}"

SRC_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

# Safety guard: the immutable release layout (deploy/release.php init) replaces
# public_html with a gate and keeps releases outside the web root. This legacy
# in-place script would destroy that layout, so refuse when it is initialized.
if [ -f "$DOMAIN_DIR/state/state.json" ]; then
  echo "REFUSED: the immutable release layout is initialized at $DOMAIN_DIR." >&2
  echo "Use 'php deploy/release.php' instead; this legacy in-place deploy must not run." >&2
  exit 2
fi

echo "==> Deploying from $SRC_ROOT"
echo "==> public_html: $PUBLIC_HTML"
echo "==> app dir: $APP_DIR"

mkdir -p "$PUBLIC_HTML" "$APP_DIR/src" "$APP_DIR/config" "$APP_DIR/database" "$APP_DIR/docs" "$PUBLIC_HTML/uploads"

# Sync app code (outside web root)
if command -v rsync >/dev/null 2>&1; then
  rsync -a --delete "$SRC_ROOT/src/" "$APP_DIR/src/"
  rsync -a --delete "$SRC_ROOT/database/" "$APP_DIR/database/"
  rsync -a --delete "$SRC_ROOT/docs/" "$APP_DIR/docs/"
  rsync -a "$SRC_ROOT/config/" "$APP_DIR/config/"
else
  rm -rf "$APP_DIR/src" "$APP_DIR/database" "$APP_DIR/docs"
  cp -a "$SRC_ROOT/src" "$APP_DIR/src"
  cp -a "$SRC_ROOT/database" "$APP_DIR/database"
  cp -a "$SRC_ROOT/docs" "$APP_DIR/docs"
  cp -a "$SRC_ROOT/config/." "$APP_DIR/config/"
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
  cp -a "$SRC_ROOT/public/." "$PUBLIC_HTML/"
fi

# Ensure uploads protective files exist (do not delete user uploads)
mkdir -p "$PUBLIC_HTML/uploads"
if [ -f "$SRC_ROOT/public/uploads/.htaccess" ]; then
  cp -f "$SRC_ROOT/public/uploads/.htaccess" "$PUBLIC_HTML/uploads/.htaccess"
fi
if [ -f "$SRC_ROOT/public/uploads/.gitkeep" ] && [ ! -f "$PUBLIC_HTML/uploads/.gitkeep" ]; then
  cp -f "$SRC_ROOT/public/uploads/.gitkeep" "$PUBLIC_HTML/uploads/.gitkeep"
fi

# Adjust entrypoint for DirectAdmin layout
php -r '
  $f = $argv[1];
  $s = file_get_contents($f);
  $s2 = str_replace(
    "dirname(__DIR__) . \'/src/bootstrap.php\'",
    "dirname(__DIR__) . \'/app/src/bootstrap.php\'",
    $s
  );
  if ($s2 === $s && strpos($s, "/app/src/bootstrap.php") === false) {
    fwrite(STDERR, "index.php pattern not found\n");
    exit(1);
  }
  file_put_contents($f, $s2);
' "$PUBLIC_HTML/index.php"

echo "==> Deploy complete."
