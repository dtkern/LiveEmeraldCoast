#!/usr/bin/env bash
# Daily backup of production (docs/runbook.md, 6): a dump of the database
# and an archive of storage/app (the media library) into backups/, keeping
# the newest BACKUP_KEEP (14) of each. With RESTIC_REPOSITORY set, an
# encrypted copy of both and of the .env goes off-site too, encrypted on this
# machine before it leaves it.
#
# Run as root by lec-backup.timer from the root-owned copy
# /usr/local/sbin/lec-backup; settings come from /etc/liveemeraldcoast/backup.env
# (docker/deploy/backup.env.example). Waits for a running deploy (its
# migrations) to finish first. Never prints the .env or a password.
set -Eeuo pipefail

# The dumps hold subscribers' and members' addresses: only their owner reads them.
umask 077

: "${APP_DIR:=/srv/liveemeraldcoast}"
: "${BACKUP_DIR:=backups}"
: "${BACKUP_KEEP:=14}"
: "${DEPLOY_STATE_DIR:=storage/logs/deploys}"
: "${DEPLOY_LOCK_WAIT:=1800}"

export COMPOSE_FILE="${COMPOSE_FILE:-compose.prod.yml}"

partial=""

on_error() {
    local status=$?

    trap - ERR
    [[ -n "$partial" ]] && rm -f "$partial"
    echo "lec-backup: FAILED (exit $status)." >&2
    exit "$status"
}

trap on_error ERR

# Deletes the files of <dir> matching <glob>, except the <keep> newest (names
# start with the UTC date). Its own copy of deploy_prune: root never sources
# a file of the checkout, which the deploy user can write.
prune() {
    local dir="$1" glob="$2" keep="$3"

    find "$dir" -maxdepth 1 -type f -name "$glob" -printf '%f\n' \
        | sort -r \
        | tail -n +"$((keep + 1))" \
        | while IFS= read -r name; do
            rm -f "$dir/$name"
        done
}

cd "$APP_DIR"

owner="$(stat -c '%u:%g' .)"

if [[ ! -d "$BACKUP_DIR" ]]; then
    mkdir "$BACKUP_DIR"
    chown "$owner" "$BACKUP_DIR"
fi

# deploy.sh holds this lock from start to end: the dump never runs next to a
# deploy's migrations. Opened read-only and only when it exists, so a root
# run never creates it (the deploy user must keep writing it).
deploy_lock="$DEPLOY_STATE_DIR/deploy.lock"

if [[ -f "$deploy_lock" ]]; then
    exec 9< "$deploy_lock"

    if ! flock -w "$DEPLOY_LOCK_WAIT" 9; then
        echo "lec-backup: a deploy is running for more than ${DEPLOY_LOCK_WAIT}s; no backup this time." >&2
        false
    fi
fi

stamp="$(date -u +%Y%m%d-%H%M)"
dump="$BACKUP_DIR/lec-$stamp.sql.gz"
media="$BACKUP_DIR/lec-storage-$stamp.tar.gz"

# The password stays inside the mysql container.
partial="$dump.partial"
# shellcheck disable=SC2016
docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --routines "$MYSQL_DATABASE"' \
    | gzip > "$partial"
mv "$partial" "$dump"

partial="$media.partial"
docker compose exec -T app tar -czf - -C /var/www/storage app > "$partial"
mv "$partial" "$media"
partial=""

chown "$owner" "$dump" "$media"
exec 9<&-
echo "lec-backup: $dump and $media."

prune "$BACKUP_DIR" 'lec-[0-9]*[0-9].sql.gz' "$BACKUP_KEEP"
prune "$BACKUP_DIR" 'lec-storage-*.tar.gz' "$BACKUP_KEEP"

if [[ -z "${RESTIC_REPOSITORY:-}" ]]; then
    echo "lec-backup: RESTIC_REPOSITORY is empty; the backup stays on this server only."
    exit 0
fi

if [[ -z "${RESTIC_PASSWORD_FILE:-}" ]]; then
    echo "lec-backup: RESTIC_PASSWORD_FILE is empty; set it in /etc/liveemeraldcoast/backup.env." >&2
    false
fi

restic backup --quiet --tag liveemeraldcoast --host liveemeraldcoast "$APP_DIR/$dump" "$APP_DIR/$media" "$APP_DIR/.env"
restic forget --quiet --tag liveemeraldcoast --host liveemeraldcoast --group-by host,tags --prune \
    --keep-daily "$BACKUP_KEEP" --keep-weekly 8 --keep-monthly 6
echo "lec-backup: off-site copy done."
