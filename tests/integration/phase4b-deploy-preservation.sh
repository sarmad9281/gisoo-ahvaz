#!/usr/bin/env bash
set -euo pipefail
repo_root="$(cd "$(dirname "$0")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
public_html="$tmp/domain/public_html"
mkdir -p "$public_html/uploads/products"
printf 'persistent-test-bytes' > "$public_html/uploads/products/retained.jpg"
DOMAIN_DIR="$tmp/domain" PUBLIC_HTML="$public_html" APP_DIR="$tmp/domain/app" bash "$repo_root/deploy/deploy.sh"
[[ "$(cat "$public_html/uploads/products/retained.jpg")" == 'persistent-test-bytes' ]]
grep -q 'app/src/bootstrap.php' "$public_html/index.php"
grep -q 'SetHandler default-handler' "$public_html/uploads/.htaccess"
# FTP delivery is configured to exclude runtime upload files from its deployment payload.
grep -q 'uploads/\*\*' "$repo_root/.github/workflows/deploy-ftp.yml"
echo 'Phase 4B isolated deploy preservation test passed; no production destination was used.'
