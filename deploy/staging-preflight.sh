#!/usr/bin/env bash
set -euo pipefail

# Fixed proposal values are descriptive only. This script never grants staging
# approval or emits copyable SQL/init/deploy commands.
readonly PROD_DEFAULT='/home/gisooahv/domains/gisooahvaz.ir'
readonly STAGE_ROOT='/home/gisooahv/domains/gisooahvaz-phase4b-staging'
readonly STAGE_URL='https://phase4b-staging.gisooahvaz.ir'
readonly STAGE_DB='gisoo_phase4b_staging'
readonly STAGE_DB_USER='gisoo_phase4b_staging'

fail() { printf 'REFUSED: %s\n' "$1" >&2; exit 2; }

is_lexically_isolated() {
  local candidate="$1" production="$2" canonical
  canonical="$(realpath -m -- "$candidate")" || return 1
  [[ "$candidate" == "$canonical" ]] || return 1
  [[ "$candidate" != "$production" ]] || return 1
  [[ "$candidate/" != "$production/"* ]] || return 1
  [[ "$production/" != "$candidate/"* ]] || return 1
  [[ "$candidate" == '/home/gisooahv/domains/gisooahvaz-phase4b-staging' ]]
}

if [[ "${1:-}" == '--self-test' ]]; then
  is_lexically_isolated "$STAGE_ROOT" "$PROD_DEFAULT" \
    || fail 'fixed staging proposal failed its lexical-only test'
  ! is_lexically_isolated "$PROD_DEFAULT" "$PROD_DEFAULT" \
    || fail 'production path was accepted'
  ! is_lexically_isolated "$PROD_DEFAULT/public_html" "$PROD_DEFAULT" \
    || fail 'production webroot was accepted'
  ! is_lexically_isolated '/home/gisooahv/domains' "$PROD_DEFAULT" \
    || fail 'production parent was accepted'
  printf 'PASS: lexical-only target checks. This is not staging approval; no host, config, database, or SQL was accessed.\n'
  exit 0
fi

[[ "$#" -eq 0 ]] || fail 'arguments and target overrides are unsupported'
is_lexically_isolated "$STAGE_ROOT" "$PROD_DEFAULT" || fail 'fixed staging proposal failed its lexical-only check'

# Deliberately fail closed. realpath/string checks cannot prove canonical
# containment for every child, symlink/mount/hard-link topology, vhost routing,
# ownership/effective filesystem permissions, TOCTOU safety, or MySQL grants and
# role expansion. Loading PHP config would execute code; an option file/name is
# not proof of effective DB scope. Do not attempt to infer these facts here.
fail 'static checks cannot prove vhost, filesystem/mount/link, race, ownership, or effective database-grant isolation. STOP and obtain independent host/provider evidence. No config is loaded, no database is contacted, and no migration/init/deploy commands are emitted.'
