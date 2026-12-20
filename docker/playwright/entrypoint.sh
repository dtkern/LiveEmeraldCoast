#!/bin/sh
# Starts as root only to manage the `playwright_node_modules` volume (created
# root-owned by Docker): installs the npm dependencies there (never into the
# host checkout) and reinstalls only when package-lock.json changes. Then it
# drops to the host UID/GID (WWWUSER/WWWGROUP) to run the given command
# (default: `npx playwright test`), so test-results/ and playwright-report/
# are owned by the host user on a Linux host.
set -e

lock_hash="$(sha256sum package-lock.json | cut -d' ' -f1)"
stamp="node_modules/.package-lock.sha256"

if [ ! -f "$stamp" ] || [ "$(cat "$stamp")" != "$lock_hash" ]; then
    npm ci --ignore-scripts --no-audit --no-fund
    echo "$lock_hash" > "$stamp"
fi

run_uid="${HOST_UID:-1000}"
run_gid="${HOST_GID:-1000}"
run_home="/tmp/playwright-home"

mkdir -p "$run_home"
chown "$run_uid:$run_gid" "$run_home"

exec setpriv --reuid="$run_uid" --regid="$run_gid" --clear-groups \
    env HOME="$run_home" npm_config_cache="$run_home/.npm" "$@"
