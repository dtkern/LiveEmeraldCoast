#!/usr/bin/env bash
# Deploy (docs/runbook.md, "Deploy now"): publishes origin/main on the VPS.
# Started by docker/deploy/entry.sh (the GitHub workflow `Deploy`, run by the
# owner only) or by hand from the checkout root. Two phases:
#   1. lock, check the checkout, back up the database, fast-forward to
#      origin/main, then `exec` the script as it is in the new version;
#   2. (`--after-update <last successful commit>`) ports, build, migrations
#      (with the new image, before the switch), containers, caches, restarts,
#      the /up check, bookkeeping.
# Every step can run again: pressing the button after a failure redoes all
# of them. Never prints the .env or the compose configuration.
set -euo pipefail

export COMPOSE_FILE="${COMPOSE_FILE:-compose.prod.yml}"

STATE_DIR="${DEPLOY_STATE_DIR:-storage/logs/deploys}"
BACKUP_DIR="${DEPLOY_BACKUP_DIR:-backups}"
KEEP="${DEPLOY_KEEP:-14}"
UP_ATTEMPTS="${DEPLOY_UP_ATTEMPTS:-12}"
UP_INTERVAL="${DEPLOY_UP_INTERVAL:-10}"
CURRENT_STEP=""

step() {
    CURRENT_STEP="$1"
    echo "==> $1"
}

report_failure() {
    local status=$?

    if ((status != 0)) && [[ -n "$CURRENT_STEP" ]]; then
        echo "Deploy failed at: $CURRENT_STEP"
    fi
}

lock() {
    mkdir -p "$STATE_DIR"
    exec 9> "$STATE_DIR/deploy.lock"

    if ! flock -n 9; then
        echo "Another deploy is running."
        echo "(Or the backup timer is dumping the database: press again in a few minutes.)"
        exit 75
    fi
}

back_up_database() {
    local file

    mkdir -p "$BACKUP_DIR"
    file="$BACKUP_DIR/lec-$(date -u +%Y%m%d-%H%M%S)-deploy.sql.gz"

    # The password stays inside the mysql container.
    # shellcheck disable=SC2016
    if ! docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --routines "$MYSQL_DATABASE"' | gzip > "$file.partial"; then
        rm -f "$file.partial"
        return 1
    fi

    mv "$file.partial" "$file"
    # The dump holds subscribers' and members' addresses: only its owner reads it.
    chmod 600 "$file"
    echo "Backup: $file"

    deploy_prune "$BACKUP_DIR" 'lec-*-deploy.sql.gz' "$KEEP"
}

phase_one() {
    local from=""

    lock

    step "Checking the checkout"
    deploy_preflight

    step "Backing up the database"
    back_up_database

    if [[ -f "$STATE_DIR/last-success" ]]; then
        from="$(cat "$STATE_DIR/last-success")"
    fi

    step "Updating the checkout"
    git merge --ff-only --quiet origin/main
    echo "Now at $(git rev-parse --short HEAD)."

    # The fast-forward may have changed this script: run the new version.
    exec bash docker/deploy/deploy.sh --after-update "$from"
}

phase_two() {
    local from="$1" to service

    step "Checking published ports"
    docker compose config --format json | deploy_check_ports

    # The images hold the code, Composer's production packages and the built assets.
    step "Building the images"
    docker compose build

    # Migrate with the new image while the old containers still serve: a
    # failed migration stops the deploy with the old code running.
    step "Running migrations"
    docker compose up -d --wait mysql
    docker compose run --rm --no-deps app php artisan migrate --force

    step "Starting the containers"
    docker compose up -d --remove-orphans

    for service in $(deploy_services_to_recreate "$from" HEAD); do
        step "Recreating $service"
        docker compose up -d --force-recreate "$service"
    done

    # Each PHP container has its own bootstrap/cache.
    for service in app worker scheduler; do
        step "Caching configuration, routes and views ($service)"
        docker compose exec -T "$service" php artisan config:cache
        docker compose exec -T "$service" php artisan route:cache
        docker compose exec -T "$service" php artisan view:cache
    done

    step "Restarting worker and scheduler"
    docker compose restart worker scheduler

    step "Clearing the cache"
    docker compose exec -T app php artisan cache:clear

    step "Waiting for /up"
    deploy_wait_for_up "$UP_ATTEMPTS" "$UP_INTERVAL"

    step "Recording the deploy"
    to="$(git rev-parse HEAD)"
    echo "$to" > "$STATE_DIR/last-success"
    deploy_prune "$STATE_DIR" 'deploy-*.log' "$KEEP"
    deploy_prune "$STATE_DIR" 'deploy-*.status' "$KEEP"

    if [[ -z "$from" ]]; then
        echo "SUMMARY: Deployed $(git rev-parse --short "$to") (first deploy by the button)"
    else
        echo "SUMMARY: Deployed $(git rev-parse --short "$from")..$(git rev-parse --short "$to")"
        git log --merges --format='SUMMARY: - %s' "$from..$to"
    fi
}

main() {
    cd "$(dirname "${BASH_SOURCE[0]}")/../.."
    # shellcheck source=docker/deploy/lib.sh
    source docker/deploy/lib.sh
    trap report_failure EXIT

    if [[ "${1:-}" == "--after-update" ]]; then
        phase_two "${2:-}"
    else
        phase_one
    fi
}

main "$@"
