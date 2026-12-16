#!/usr/bin/env bash
set -euo pipefail
repo_root="$(cd "$(dirname "$0")/../.." && pwd)"
guard="$repo_root/deploy/staging-preflight.sh"

bash "$guard" --self-test
if bash "$guard" --root=/home/gisooahv/domains/gisooahvaz.ir >/dev/null 2>&1; then
  echo 'Staging preflight unexpectedly accepted a caller-supplied root.' >&2
  exit 1
fi
grep -Fq "readonly STAGE_ROOT='/home/gisooahv/domains/gisooahvaz-phase4b-staging'" "$guard"
grep -Fq "readonly STAGE_DB='gisoo_phase4b_staging'" "$guard"
grep -Fq "readonly STAGE_DB_USER='gisoo_phase4b_staging'" "$guard"
grep -Fq 'realpath -m' "$guard"
echo 'Staging target guard rejects overrides and pins root/DB values; no host or database was accessed.'
