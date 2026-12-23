#!/usr/bin/env bash
# Proves the newest backup restores (docs/runbook.md, 6): loads the newest
# dump of backups/ (or the file given) into a scratch database inside the
# mysql container, prints the row counts of the main tables next to
# production's, checks the newest media archive lists files, and drops the
# scratch database. Exits non-zero when a table that has rows in production
# comes back empty, or the archive is empty while production has media.
#
# Run as root, with the same settings as the backup:
#   set -a; . /etc/liveemeraldcoast/backup.env; set +a; lec-restore-check
set -Eeuo pipefail

: "${APP_DIR:=/srv/liveemeraldcoast}"
: "${BACKUP_DIR:=backups}"

export COMPOSE_FILE="${COMPOSE_FILE:-compose.prod.yml}"

scratch_db="lec_restore_check"
tables=(pages areas towns beaches events media subscribers house_ads)

# Runs the mysql client as root inside the mysql container; the password stays there.
mysql_root() {
    # shellcheck disable=SC2016
    docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot "$@"' sh "$@"
}

live_db() {
    # shellcheck disable=SC2016
    docker compose exec -T mysql sh -c 'printf %s "$MYSQL_DATABASE"'
}

clean_up() {
    mysql_root -e "DROP DATABASE IF EXISTS $scratch_db" || true
}

count_rows() {
    mysql_root -N -e "SELECT COUNT(*) FROM \`$1\`.\`$2\`"
}

cd "$APP_DIR"

dump="${1:-$(find "$BACKUP_DIR" -maxdepth 1 -name 'lec-*.sql.gz' -printf '%f\n' | sort | tail -n 1)}"
dump="${dump#"$BACKUP_DIR"/}"
media="$(find "$BACKUP_DIR" -maxdepth 1 -name 'lec-storage-*.tar.gz' -printf '%f\n' | sort | tail -n 1)"

if [[ -z "$dump" || ! -f "$BACKUP_DIR/$dump" ]]; then
    echo "lec-restore-check: no dump in $BACKUP_DIR." >&2
    exit 1
fi

trap clean_up EXIT
live="$(live_db)"

mysql_root -e "DROP DATABASE IF EXISTS $scratch_db; CREATE DATABASE $scratch_db"
gunzip -c "$BACKUP_DIR/$dump" | mysql_root "$scratch_db"

missing=0
echo "Dump: $dump"
printf '%-18s %12s %12s\n' table production restored

for table in "${tables[@]}"; do
    production="$(count_rows "$live" "$table")"
    restored="$(count_rows "$scratch_db" "$table")"
    printf '%-18s %12s %12s\n' "$table" "$production" "$restored"

    if [[ "$production" -gt 0 && "$restored" -eq 0 ]]; then
        missing=1
    fi
done

live_files="$(docker compose exec -T app find /var/www/storage/app/public -type f | wc -l | tr -d ' ')"
archived_files=0

if [[ -n "$media" ]]; then
    archived_files="$(tar -tzf "$BACKUP_DIR/$media" | grep -c '^app/public/.*[^/]$' || true)"
fi

printf '%-18s %12s %12s\n' "media (files)" "$live_files" "$archived_files"

if [[ "$live_files" -gt 0 && "$archived_files" -eq 0 ]]; then
    missing=1
fi

if [[ $missing -ne 0 ]]; then
    echo "lec-restore-check: something with data in production restored empty." >&2
    exit 1
fi

echo "lec-restore-check: the newest backup restores."
