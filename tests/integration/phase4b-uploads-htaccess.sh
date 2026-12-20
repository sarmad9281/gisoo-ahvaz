#!/usr/bin/env bash
set -euo pipefail

repo_root="$(cd "$(dirname "$0")/../.." && pwd)"
[[ "$(id -u)" -eq 0 ]] || { echo 'Run this isolated Apache test as root.' >&2; exit 2; }
command -v apache2 >/dev/null || { echo 'apache2 is required for this test.' >&2; exit 2; }
command -v curl >/dev/null || { echo 'curl is required for this test.' >&2; exit 2; }

module_dir="${APACHE_MODULE_DIR:-/usr/lib/apache2/modules}"
for module in mpm_event authz_core dir mime rewrite cgid; do
  [[ -f "$module_dir/mod_${module}.so" ]] || { echo "Missing Apache module: mod_${module}.so" >&2; exit 2; }
done

work="$(mktemp -d)"
chmod 755 "$work"
active_configs=()
cleanup() {
  for config in "${active_configs[@]}"; do
    apache2 -f "$config" -k stop >/dev/null 2>&1 || true
  done
  rm -rf "$work"
}
trap cleanup EXIT

htdocs="$work/htdocs"
mkdir -p "$htdocs/uploads/products" "$htdocs/uploads/catalog/ormus"
chmod -R 755 "$htdocs"
cp "$repo_root/public/uploads/.htaccess" "$htdocs/uploads/.htaccess"
printf 'plain text fixture\n' > "$htdocs/uploads/check.txt"
printf '<?php echo "EXECUTED-PHP"; ?>\n' > "$htdocs/uploads/check.php"
printf 'intermediate suffix fixture\n' > "$htdocs/uploads/check.php.jpg"
for suffix in php7 phtml phar cgi pl py sh; do
  printf 'executable-suffix fixture\n' > "$htdocs/uploads/check.$suffix"
done
hash='0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef'
managed="$htdocs/uploads/products/$hash.jpg"
cat > "$managed" <<'CGI'
#!/bin/sh
printf 'Content-Type: text/plain\n\n'
printf '%s' 'RVhFQ1VURUQtQ0dJ' | base64 -d
printf '\n'
CGI
chmod 755 "$managed"
cp "$managed" "$htdocs/uploads/catalog/ormus/fixture.jpg"
cp "$managed" "$htdocs/uploads/catalog/ormus/a..b.jpg"

pick_port() {
  python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1", 0)); print(s.getsockname()[1]); s.close()'
}
write_config() {
  local root="$1" port="$2" with_rewrite="$3" config="$4"
  mkdir -p "$root/run"
  chown www-data:www-data "$root/run"
  cat > "$config" <<EOF
ServerRoot "$root"
DefaultRuntimeDir "$root/run"
PidFile "$root/httpd.pid"
Listen 127.0.0.1:$port
ServerName localhost
LoadModule mpm_event_module $module_dir/mod_mpm_event.so
LoadModule authz_core_module $module_dir/mod_authz_core.so
LoadModule dir_module $module_dir/mod_dir.so
LoadModule mime_module $module_dir/mod_mime.so
LoadModule cgid_module $module_dir/mod_cgid.so
ScriptSock "$root/run/cgisock"
EOF
  if [[ "$with_rewrite" == yes ]]; then
    printf 'LoadModule rewrite_module %s/mod_rewrite.so\n' "$module_dir" >> "$config"
  fi
  cat >> "$config" <<EOF
User www-data
Group www-data
ErrorLog "$root/error.log"
LogLevel warn
DocumentRoot "$htdocs"
TypesConfig /etc/mime.types
AddHandler cgi-script .jpg
<Directory "$htdocs">
    Require all granted
    AllowOverride FileInfo
    Options +ExecCGI
</Directory>
EOF
}
expect_status() {
  local url="$1" expected="$2" label="$3" output="$work/response"
  local got
  got="$(curl --silent --show-error --output "$output" --write-out '%{http_code}' "$url")"
  if [[ "$got" != "$expected" ]]; then
    echo "$label: expected HTTP $expected, got $got" >&2
    cat "$output" >&2 || true
    return 1
  fi
}

port="$(pick_port)"
config="$work/with-rewrite.conf"
write_config "$work/apache-enabled" "$port" yes "$config"
active_configs+=("$config")
apache2 -f "$config" -k start
url="http://127.0.0.1:$port/uploads"
ready=0
for _ in $(seq 1 50); do
  if curl --silent --output /dev/null "$url/check.txt" 2>/dev/null; then ready=1; break; fi
  sleep 0.1
done
if [[ "$ready" -ne 1 ]]; then cat "$work/apache-enabled/error.log" >&2 || true; exit 1; fi
expect_status "$url/check.txt" 403 'Non-managed text file must be denied'
expect_status "$url/check.php" 403 'PHP suffix must be denied'
expect_status "$url/check.php.jpg" 403 'Intermediate executable suffix must be denied'
for suffix in php7 phtml phar cgi pl py sh; do
  expect_status "$url/check.$suffix" 403 "Executable suffix .$suffix must be denied"
done
expect_status "$url/catalog/ormus/fixture.jpg" 200 'Catalog image must be served'
if grep -q 'EXECUTED-CGI' "$work/response"; then echo 'Catalog image reached CGI handler.' >&2; exit 1; fi
expect_status "$url/catalog/ormus/a..b.jpg" 403 'Double dot catalog name must be denied'
expect_status "$url/catalog/unknown/fixture.jpg" 403 'Unknown catalog must be denied'
expect_status "$url/products/$hash.jpg" 200 'Managed image path must be served'
if grep -q 'EXECUTED-CGI' "$work/response"; then
  echo 'A managed JPEG reached the inherited CGI handler instead of static delivery.' >&2
  exit 1
fi
if ! cmp -s "$managed" "$work/response"; then
  echo 'The allowed managed image was not returned as the original static file bytes.' >&2
  exit 1
fi
apache2 -f "$config" -k stop
active_configs=()

# If the host lacks mod_rewrite, RewriteEngine in .htaccess must break requests
# rather than silently disabling protection as an <IfModule> block would.
port="$(pick_port)"
config="$work/without-rewrite.conf"
write_config "$work/apache-disabled" "$port" no "$config"
active_configs+=("$config")
apache2 -f "$config" -k start
url="http://127.0.0.1:$port/uploads"
ready=0
for _ in $(seq 1 50); do
  if curl --silent --output /dev/null "$url/check.txt" 2>/dev/null; then ready=1; break; fi
  sleep 0.1
done
if [[ "$ready" -ne 1 ]]; then cat "$work/apache-disabled/error.log" >&2 || true; exit 1; fi
expect_status "$url/check.txt" 500 'Without mod_rewrite uploads must fail closed'
expect_status "$url/products/$hash.jpg" 500 'Without mod_rewrite even managed images must fail closed'
grep -q 'RewriteEngine' "$work/apache-disabled/error.log"

printf 'Phase 4B uploads .htaccess tests passed on isolated Apache: allowlist, PHP/intermediate suffix denial, inherited CGI-handler suppression, and no-mod_rewrite fail-closed behavior.\n'
