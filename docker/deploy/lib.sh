# shellcheck shell=bash
# Functions of the deploy script (docker/deploy/deploy.sh). Sourcing this
# file has no side effect. Every function runs with the checkout root as the
# current directory and writes its errors to stderr.

# Refuses a checkout that is not on `main`, has changes to tracked files or
# cannot fast-forward to origin/main (fetched here). Untracked files (logs,
# backups) do not count.
deploy_preflight() {
    local branch changes

    branch="$(git rev-parse --abbrev-ref HEAD)"
    if [[ "$branch" != "main" ]]; then
        echo "The checkout is on '$branch', not 'main'." >&2
        return 1
    fi

    changes="$(git status --porcelain --untracked-files=no)"
    if [[ -n "$changes" ]]; then
        echo "The checkout has local changes:" >&2
        echo "$changes" >&2
        return 1
    fi

    git fetch --quiet origin main

    if ! git merge-base --is-ancestor HEAD origin/main; then
        echo "origin/main does not fast-forward from $(git rev-parse --short HEAD)." >&2
        return 1
    fi
}

# Reads the compose configuration as JSON (deploy.sh pipes it here) on stdin
# and prints only the published ports per service (the config carries the .env secrets, so
# nothing else of it is ever printed). Passes only when caddy alone
# publishes 80 and 443 (443 twice: TCP and UDP for HTTP/3).
deploy_check_ports() {
    python3 -c '
import json, sys

services = json.load(sys.stdin).get("services", {})
ports = {
    name: sorted(str(port.get("published")) for port in service.get("ports", []))
    for name, service in services.items()
    if service.get("ports")
}
print("Published ports: %s" % ports)

if ports != {"caddy": ["443", "443", "80"]}:
    print("Only caddy may publish ports (80 and 443).", file=sys.stderr)
    sys.exit(1)
'
}

# Prints `caddy` when the Caddyfile (its only single-file mount, which
# `up -d` does not pick up on its own) changed between <from> and <to>. An
# empty <from> (no successful deploy by the button yet) prints it too.
deploy_services_to_recreate() {
    local from="$1" to="$2"

    if [[ -z "$from" ]] || ! git diff --quiet "$from" "$to" -- docker/caddy/Caddyfile; then
        echo "caddy"
    fi
}

# Deletes the files of <dir> matching <glob>, except the <keep> with the
# greatest names (names start with the UTC date, so name order is time order).
deploy_prune() {
    local dir="$1" glob="$2" keep="$3"

    [[ -d "$dir" ]] || return 0

    find "$dir" -maxdepth 1 -type f -name "$glob" -printf '%f\n' \
        | sort -r \
        | tail -n +"$((keep + 1))" \
        | while IFS= read -r name; do
            rm -f "$dir/$name"
        done
}

# Asks the app's health route (/up) through nginx up to <attempts> times,
# <interval> seconds apart, until it answers 200.
deploy_wait_for_up() {
    local attempts="$1" interval="$2" attempt

    for ((attempt = 1; attempt <= attempts; attempt++)); do
        if docker compose exec -T webserver wget -q -O /dev/null http://127.0.0.1/up; then
            echo "/up answers 200 (attempt $attempt)."
            return 0
        fi

        if ((attempt < attempts)); then
            sleep "$interval"
        fi
    done

    echo "/up did not answer 200 after $attempts attempts." >&2
    return 1
}
