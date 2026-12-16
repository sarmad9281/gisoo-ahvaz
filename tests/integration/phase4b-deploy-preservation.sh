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
grep -Fq 'cmp -s public/uploads/.htaccess deploy/public_html/uploads/.htaccess' "$repo_root/.github/workflows/deploy-ftp.yml"
! grep -Fq 'cp public/uploads/.htaccess deploy/public_html/uploads/.htaccess 2>/dev/null || true' "$repo_root/.github/workflows/deploy-ftp.yml"
# Both old in-place entrypoints must refuse an already initialized release gate.
gate_domain="$tmp/gate-domain"
gate_public="$gate_domain/public_html"
gate_app="$gate_domain/app"
mkdir -p "$gate_public/uploads/products" "$gate_app/config" "$gate_domain/state"
printf '%s\n' '<?php /* GISOO_RELEASE_GATE fixture */' > "$gate_public/index.php"
printf '{"status":"closed"}\n' > "$gate_domain/state/state.json"
printf 'release-image-keep' > "$gate_public/uploads/products/keep.jpg"
printf 'private-config-keep' > "$gate_app/config/config.local.php"
set +e
DOMAIN_DIR="$gate_domain" PUBLIC_HTML="$gate_public" APP_DIR="$gate_app" bash "$repo_root/deploy/deploy.sh" >"$tmp/deploy-sh-guard.log" 2>&1
deploy_sh_status=$?
set -e
[[ "$deploy_sh_status" -eq 2 ]]
set +e
GISOO_DOMAIN_DIR="$gate_domain" GISOO_PUBLIC_HTML="$gate_public" GISOO_APP_DIR="$gate_app" GISOO_TMP_DIR="$tmp" GISOO_DEPLOY_LOG="$tmp/deploy-pull.log" php "$repo_root/deploy/deploy_pull.php" >"$tmp/deploy-pull-guard.log" 2>&1
deploy_pull_status=$?
set -e
[[ "$deploy_pull_status" -eq 2 ]]
grep -q 'REFUSED' "$tmp/deploy-sh-guard.log"
grep -q 'REFUSED' "$tmp/deploy-pull-guard.log"
[[ "$(cat "$gate_public/uploads/products/keep.jpg")" == 'release-image-keep' ]]
[[ "$(cat "$gate_app/config/config.local.php")" == 'private-config-keep' ]]

echo 'Phase 4B isolated deploy preservation and legacy-guard tests passed; no production destination was used.'
