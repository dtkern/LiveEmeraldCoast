#!/usr/bin/env bash
# Forced command of the GitHub Actions key on the VPS (docs/runbook.md, 4):
#   restrict,command="/srv/liveemeraldcoast/docker/deploy/entry.sh" ssh-ed25519 …
# Accepts only the command `deploy`; anything else is refused before any
# change. The deploy runs in its own session (setsid), detached from the SSH
# connection: if the connection drops or the run is cancelled on GitHub, it
# still finishes, and its log stays in storage/logs/deploys/. This script
# follows that log and exits with the deploy's exit code.
set -euo pipefail

run_deploy() {
    local root state_dir log status_file pid
    root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
    cd "$root"

    state_dir="${DEPLOY_STATE_DIR:-storage/logs/deploys}"
    mkdir -p "$state_dir"
    log="$state_dir/deploy-$(date -u +%Y%m%d-%H%M%S).log"
    status_file="${log%.log}.status"
    : > "$log"

    # shellcheck disable=SC2016 # expanded by the inner bash
    setsid --wait bash -c 'bash "$1"; echo $? > "$2"' _ docker/deploy/deploy.sh "$status_file" > "$log" 2>&1 < /dev/null &
    pid=$!

    tail -n +1 -f --pid="$pid" "$log"

    if [[ -f "$status_file" ]]; then
        exit "$(cat "$status_file")"
    fi

    exit 1
}

case "${SSH_ORIGINAL_COMMAND:-}" in
    deploy)
        run_deploy
        ;;
    *)
        echo "Only 'deploy' is allowed." >&2
        exit 2
        ;;
esac
