#!/usr/bin/env bash
set -euo pipefail
repo_root="$(cd "$(dirname "$0")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
public_html="$tmp/domain/public_html"
app_dir="$tmp/domain/app"
mkdir -p "$public_html/uploads/products" "$app_dir/config"
printf 'persistent-test-bytes' > "$public_html/uploads/products/retained.jpg"
printf '%s\n' "<?php return ['ci_marker' => 'do-not-overwrite'];" > "$app_dir/config/config.local.php"
cp "$app_dir/config/config.local.php" "$tmp/config.local.expected.php"
DOMAIN_DIR="$tmp/domain" PUBLIC_HTML="$public_html" APP_DIR="$app_dir" bash "$repo_root/deploy/deploy.sh"
[[ "$(cat "$public_html/uploads/products/retained.jpg")" == 'persistent-test-bytes' ]]
cmp "$app_dir/config/config.local.php" "$tmp/config.local.expected.php"
grep -q 'app/src/bootstrap.php' "$public_html/index.php"
grep -Fq 'products/[a-f0-9]{64}' "$public_html/uploads/.htaccess"
grep -Fq 'H=default-handler' "$public_html/uploads/.htaccess"
grep -Fq 'RewriteRule ^ - [F,NC,L]' "$public_html/uploads/.htaccess"
! grep -q '<IfModule mod_rewrite.c>' "$public_html/uploads/.htaccess"
# FTP delivery is configured to exclude runtime upload files from its deployment payload.
grep -q 'uploads/\*\*' "$repo_root/.github/workflows/deploy-ftp.yml"
echo 'Phase 4B isolated deploy preservation test passed; no production destination was used.'
