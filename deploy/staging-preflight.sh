#!/usr/bin/env bash
set -euo pipefail

# Deliberately no environment/CLI overrides: this planner can only name the
# isolated staging root and test DB below. It never runs init/migrate/deploy.
readonly PROD_DEFAULT='/home/gisooahv/domains/gisooahvaz.ir'
readonly STAGE_ROOT='/home/gisooahv/domains/gisooahvaz-phase4b-staging'
readonly STAGE_URL='https://phase4b-staging.gisooahvaz.ir'
readonly STAGE_DB='gisoo_phase4b_staging'
readonly STAGE_DB_USER='gisoo_phase4b_staging'
readonly STAGE_MYSQL_CNF='/home/gisooahv/.config/gisoo-phase4b-staging.cnf'

fail() { printf 'REFUSED: %s\n' "$1" >&2; exit 2; }

is_isolated_path() {
  local candidate="$1" production="$2" canonical
  canonical="$(realpath -m -- "$candidate")" || return 1
  [[ "$candidate" == "$canonical" ]] || return 1
  [[ "$candidate" != "$production" ]] || return 1
  [[ "$candidate/" != "$production/"* ]] || return 1
  [[ "$production/" != "$candidate/"* ]] || return 1
  [[ "$candidate" == '/home/gisooahv/domains/gisooahvaz-phase4b-staging' ]]
}

if [[ "${1:-}" == '--self-test' ]]; then
  is_isolated_path '/home/gisooahv/domains/gisooahvaz-phase4b-staging' "$PROD_DEFAULT" \
    || fail 'fixed staging fixture was rejected'
  ! is_isolated_path "$PROD_DEFAULT" "$PROD_DEFAULT" \
    || fail 'production default was accepted as staging'
  ! is_isolated_path "$PROD_DEFAULT/public_html" "$PROD_DEFAULT" \
    || fail 'production webroot was accepted as staging'
  ! is_isolated_path '/home/gisooahv/domains' "$PROD_DEFAULT" \
    || fail 'production parent was accepted as staging'
  printf 'Staging target guard passed (literal staging path only; no host or database accessed).\n'
  exit 0
fi

[[ "$#" -eq 0 ]] || fail 'arguments and target overrides are not supported'
is_isolated_path "$STAGE_ROOT" "$PROD_DEFAULT" || fail 'staging path is not canonical and isolated'
[[ "$STAGE_URL" == 'https://phase4b-staging.gisooahvaz.ir' ]] || fail 'unexpected staging URL'
[[ "$STAGE_URL" != 'https://gisooahvaz.ir' && "$STAGE_URL" != 'https://www.gisooahvaz.ir' ]] \
  || fail 'production URL cannot be a staging target'
[[ -f "$STAGE_ROOT/shared/config.local.php" && ! -L "$STAGE_ROOT/shared/config.local.php" ]] \
  || fail 'staging shared config is missing or a symlink'
[[ -f "$STAGE_MYSQL_CNF" && ! -L "$STAGE_MYSQL_CNF" ]] || fail 'staging MySQL option file is missing or a symlink'
[[ "$(stat -c '%a' "$STAGE_MYSQL_CNF")" == '600' ]] || fail 'staging MySQL option file must have mode 0600'
command -v php >/dev/null 2>&1 || fail 'native PHP CLI is required for staging preflight'

php -r '
$config = require $argv[1];
$db = $config["db"] ?? [];
if (($config["app"]["base_url"] ?? "") !== $argv[2]
    || ($db["host"] ?? "") !== "127.0.0.1"
    || ($db["name"] ?? "") !== $argv[3]
    || ($db["user"] ?? "") !== $argv[4]) {
    fwrite(STDERR, "REFUSED: application config is not the fixed staging URL/database/user.\\n");
    exit(2);
}
$options = parse_ini_file($argv[5], true, INI_SCANNER_RAW);
$client = is_array($options) ? ($options["client"] ?? null) : null;
$allowed = ["host", "user", "password", "port", "protocol", "database"];
if (!is_array($client) || array_diff(array_keys($client), $allowed) !== []
    || ($client["host"] ?? "") !== "127.0.0.1"
    || ($client["user"] ?? "") !== $argv[4]
    || (isset($client["database"]) && $client["database"] !== $argv[3])
    || (isset($options["client"]) && count($options) !== 1)
    || !isset($client["password"]) || $client["password"] === "") {
    fwrite(STDERR, "REFUSED: MySQL option file is not restricted to the staging DB user/host.\\n");
    exit(2);
}
' "$STAGE_ROOT/shared/config.local.php" "$STAGE_URL" "$STAGE_DB" "$STAGE_DB_USER" "$STAGE_MYSQL_CNF" \
  || fail 'staging config/database isolation check failed'

printf 'Preflight passed. Review before manually executing ONLY these staging commands:\n'
printf '  php deploy/release.php capabilities --root=%q --json\n' "$STAGE_ROOT"
printf '  mysql --defaults-extra-file=%q --database=%q < database/schema.sql\n' "$STAGE_MYSQL_CNF" "$STAGE_DB"
printf '  mysql --defaults-extra-file=%q --database=%q < database/migrations/2026_12_12_0001_phase4b_inventory_version.sql\n' "$STAGE_MYSQL_CNF" "$STAGE_DB"
printf '  php deploy/release.php init --root=%q --web-url=%q --legacy-drained-confirmed --drain-note=%q\n' \
  "$STAGE_ROOT" "$STAGE_URL" 'isolated disposable staging; no old workers configured'
printf '  # deploy/activate/rollback: always repeat --root=%q and use full SHA values\n' "$STAGE_ROOT"
