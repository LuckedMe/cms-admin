#!/usr/bin/env bash
#
# Downloads the live database of cms-admin from the VPS and can load it into the local one.
# Run it on your machine, from anywhere:
#
#   bin/download-live-dump.sh                       # download, then ask whether to load it locally
#   bin/download-live-dump.sh --import              # download and load without asking
#   bin/download-live-dump.sh --no-import           # download only
#   bin/download-live-dump.sh --new                 # also keep the new dump on the server
#   bin/download-live-dump.sh --import-file <file>  # load an already downloaded dump (no download)
#   bin/download-live-dump.sh --help
#
# Environment (all optional):
#   DEPLOY_HOST   ssh target of the VPS               (default: dad@100.91.57.78, Tailscale IP)
#   DEPLOY_DIR    project folder on the server        (default: /home/dad/workspace/www/cms)
#   SERVER_DUMP_DIR  folder for --new                  (default: /home/dad/workspace/backups/dump)
#   LOCAL_DB      load into this local database       (default: the one of the mysql container;
#                                                      another name skips the migrations)
#
# Dumps are saved to var/storage/dump-database/. Loading REPLACES the local database; a copy of
# it is saved to the same folder first. See docs/download-live-dump.md.

set -Eeuo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DUMP_DIR="$PROJECT_DIR/var/storage/dump-database"
DEPLOY_HOST="${DEPLOY_HOST:-dad@100.91.57.78}"
DEPLOY_DIR="${DEPLOY_DIR:-/home/dad/workspace/www/cms}"
SERVER_DUMP_DIR="${SERVER_DUMP_DIR:-/home/dad/workspace/backups/dump}"
LOCAL_DB="${LOCAL_DB:-}"

IMPORT=ask
IMPORT_FILE=""
SERVER_DUMP=0
PARTIAL=""

log()  { printf '\033[36m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[33mWARN: %s\033[0m\n' "$*" >&2; }
die()  { printf '\033[31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

usage() {
    sed -n '3,21p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --import)      [[ "$IMPORT" != no ]] || die "--import and --no-import exclude each other"; IMPORT=yes ;;
        --no-import)   [[ "$IMPORT" != yes ]] || die "--import and --no-import exclude each other"; IMPORT=no ;;
        --import-file) [[ $# -ge 2 && -n "$2" ]] || die "--import-file needs a file"; IMPORT_FILE="$2"; shift ;;
        --new) SERVER_DUMP=1 ;;
        -h|--help)     usage; exit 0 ;;
        *)             die "unknown option: $1 (see --help)" ;;
    esac
    shift
done

[[ -z "$IMPORT_FILE" || "$IMPORT" != no ]] || die "--import-file and --no-import exclude each other"
[[ -z "$IMPORT_FILE" || $SERVER_DUMP -eq 0 ]] || die "--import-file and --new exclude each other"
[[ -z "$LOCAL_DB" || "$LOCAL_DB" =~ ^[A-Za-z0-9_]+$ ]] || die "LOCAL_DB may contain only letters, digits and _"

# a relative --import-file is relative to where the script was called from
[[ -z "$IMPORT_FILE" || "$IMPORT_FILE" == /* ]] || IMPORT_FILE="$PWD/$IMPORT_FILE"

trap 'die "failed at line $LINENO (command: $BASH_COMMAND)"' ERR
trap '[[ -z "$PARTIAL" ]] || rm -f "$PARTIAL"' EXIT

cd "$PROJECT_DIR"

# dumps hold live user accounts: readable by the owner only
umask 077

# true when the file is an intact gzip and mysqldump reached its end
complete_dump() {
    gzip -t "$1" 2>/dev/null && [[ "$(gzip -dc "$1" | tail -n 1)" == "-- Dump completed"* ]]
}

# runs a shell snippet in the local mysql container, with the root password from its environment
local_mysql() {
    docker compose exec -T mysql sh -c 'export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"; '"$1" sh "${@:2}"
}

require_local_mysql() {
    command -v docker >/dev/null || die "docker is not installed"
    grep -qx mysql <<<"$(docker compose ps --services --status running)" \
        || die "the local mysql container is not running: docker compose up -d"
}

download() {
    command -v ssh >/dev/null || die "ssh is not installed"
    mkdir -p "$DUMP_DIR"

    local stamp file remote server_file=""
    stamp="$(date +%Y%m%d-%H%M%S)"
    file="$DUMP_DIR/cms-admin-live-$stamp.sql.gz"
    # same name pattern as the nightly backups, so the server's cleanup of old backups covers it
    [[ $SERVER_DUMP -eq 0 ]] || server_file="$SERVER_DUMP_DIR/cms-admin-$stamp.sql.gz"

    # runs on the server: the same compose files as bin/deploy.sh. stdout carries the dump only.
    # $1 = project folder, $2 = file to keep on the server (empty: write nothing there)
    remote='set -o pipefail
cd "$1" || exit 1
files=(-f docker-compose.prod.yaml)
[[ -f docker-compose.traefik.yaml ]] && files+=(-f docker-compose.traefik.yaml)
dump() {
    docker compose "${files[@]}" --env-file .env.prod.local exec -T mysql sh -c '\''MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --routines --triggers --no-tablespaces --set-gtid-purged=OFF "$MYSQL_DATABASE"'\'' | gzip
}
if [[ -z "$2" ]]; then
    dump
    exit
fi
umask 077
mkdir -p "$(dirname "$2")" || exit 1
partial="$2.partial"
trap '\''rm -f "$partial"'\'' EXIT
dump >"$partial" || exit 1
[[ "$(gzip -dc "$partial" | tail -n 1)" == "-- Dump completed"* ]] || exit 1
mv "$partial" "$2" || exit 1
echo "saved on the server: $2" >&2
cat "$2"'

    log "downloading the live database from $DEPLOY_HOST:$DEPLOY_DIR"
    PARTIAL="$file.partial"
    ssh -o ConnectTimeout=15 "$DEPLOY_HOST" "bash -c $(printf '%q' "$remote") bash $(printf '%q %q' "$DEPLOY_DIR" "$server_file")" >"$PARTIAL" \
        || die "the download failed (is Tailscale up? try: ssh $DEPLOY_HOST)"
    complete_dump "$PARTIAL" || die "the downloaded dump is incomplete, nothing was saved"
    mv "$PARTIAL" "$file"
    PARTIAL=""

    log "saved $file ($(du -h "$file" | cut -f1))"
    IMPORT_FILE="$file"
}

import() {
    local file="$1" default_db db backup

    [[ -f "$file" ]] || die "no such file: $file"
    complete_dump "$file" || die "not a complete .sql.gz dump: $file"
    require_local_mysql

    default_db="$(local_mysql 'printf %s "$MYSQL_DATABASE"')"
    db="${LOCAL_DB:-$default_db}"
    [[ -n "$db" ]] || die "cannot tell the local database name: set LOCAL_DB"

    backup=""
    if [[ -n "$(local_mysql 'mysql -uroot -N -e "SHOW DATABASES LIKE '\''$1'\''"' "$db")" ]]; then
        mkdir -p "$DUMP_DIR"
        backup="$DUMP_DIR/cms-admin-local-before-import-$(date +%Y%m%d-%H%M%S).sql.gz"
        log "saving a copy of the local database $db"
        PARTIAL="$backup.partial"
        local_mysql 'exec mysqldump -uroot --single-transaction --routines --triggers --no-tablespaces "$1"' "$db" \
            | gzip >"$PARTIAL"
        complete_dump "$PARTIAL" || die "could not save the local database, it was not changed"
        mv "$PARTIAL" "$backup"
        PARTIAL=""
        log "saved $backup"
    fi

    log "replacing the local database $db with $(basename "$file")"
    # recreated, so that no table of the old database survives
    local_mysql 'exec mysql -uroot -e "DROP DATABASE IF EXISTS \`$1\`; CREATE DATABASE \`$1\` CHARACTER SET utf8mb4"' "$db"
    if ! gzip -dc "$file" | local_mysql 'exec mysql -uroot "$1"' "$db"; then
        [[ -z "$backup" ]] || warn "to get the old database back: bin/download-live-dump.sh --import-file $backup"
        die "loading the dump failed, the local database $db is incomplete"
    fi

    if [[ "$db" != "$default_db" ]]; then
        log "loaded into $db (migrations skipped: the application uses $default_db)"
        return
    fi

    log "running local migrations"
    docker compose exec -T php-fpm bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration \
        || die "the dump is loaded, but the migrations failed: see var/log/dev.log"

    log "done: the local database has the live data (log in with the live accounts)"
}

if [[ -n "$IMPORT_FILE" ]]; then
    import "$IMPORT_FILE"
    exit 0
fi

# fail before the download, not after it
[[ "$IMPORT" != yes ]] || require_local_mysql

download

if [[ "$IMPORT" == ask ]]; then
    IMPORT=no
    if [[ -t 0 ]]; then
        read -r -p "Load it into the local database (its current content is replaced)? [y/N] " answer
        [[ "$answer" == [yY] || "$answer" == [yY][eE][sS] ]] && IMPORT=yes
    fi
fi

if [[ "$IMPORT" == yes ]]; then
    import "$IMPORT_FILE"
else
    log "not loaded; later: bin/download-live-dump.sh --import-file ${IMPORT_FILE#"$PROJECT_DIR"/}"
fi
