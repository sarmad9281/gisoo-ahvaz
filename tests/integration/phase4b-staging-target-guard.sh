#!/usr/bin/env bash
set -euo pipefail
repo_root="$(cd "$(dirname "$0")/../.." && pwd)"
guard="$repo_root/deploy/staging-preflight.sh"

self_test_output="$(bash "$guard" --self-test)"
grep -Fq 'lexical-only target checks' <<<"$self_test_output"
grep -Fq 'not staging approval' <<<"$self_test_output"
if grep -Eiq 'mysql .*<|release\.php (init|activate)|database/schema\.sql|legacy-drained-confirmed' <<<"$self_test_output"; then
  echo 'Self-test emitted a destructive/copyable staging command.' >&2
  exit 1
fi

if bash "$guard" --root=/home/gisooahv/domains/gisooahvaz.ir >/dev/null 2>&1; then
  echo 'Staging preflight unexpectedly accepted a caller-supplied root.' >&2
  exit 1
fi

set +e
actual_output="$(bash "$guard" 2>&1)"
actual_status=$?
set -e
if [[ "$actual_status" -ne 2 ]]; then
  echo "Expected fail-closed preflight exit 2, got $actual_status." >&2
  exit 1
fi
grep -Fq 'REFUSED: static checks cannot prove' <<<"$actual_output"
if grep -Eiq 'mysql .*<|release\.php (init|activate)|database/schema\.sql|legacy-drained-confirmed' <<<"$actual_output"; then
  echo 'Fail-closed preflight emitted a destructive/copyable staging command.' >&2
  exit 1
fi

for forbidden in 'mysql --defaults-extra-file' 'release.php init' 'database/schema.sql' 'legacy-drained-confirmed' 'config.local.php' 'parse_ini_file' 'php -r'; do
  if grep -Fq "$forbidden" "$guard"; then
    echo "Guard source contains forbidden staging instructions: $forbidden" >&2
    exit 1
  fi
done

grep -Fq "readonly STAGE_ROOT='/home/gisooahv/domains/gisooahvaz-phase4b-staging'" "$guard"
grep -Fq "readonly STAGE_DB='gisoo_phase4b_staging'" "$guard"
grep -Fq "readonly STAGE_DB_USER='gisoo_phase4b_staging'" "$guard"
grep -Fq 'realpath -m' "$guard"
echo 'Staging guard is a fixed lexical self-test and always refuses unproven host/DB isolation; no host/database was accessed and no DDL/init/deploy commands were emitted.'
