# Shared steps of the backup scripts (task 0.11). Sourced, not run.
#
# Settings (environment variables, with the production defaults):
#   APP_DIR              the git checkout of the application  (/var/www/cesty/pracovne-cesty)
#   BACKUP_DIR           where backups go, owner-only         ($HOME/backups)
#   MYSQL_DEFAULTS_FILE  MySQL client credentials, mode 600   ($HOME/.my.cnf)

APP_DIR="${APP_DIR:-/var/www/cesty/pracovne-cesty}"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups}"
MYSQL_DEFAULTS_FILE="${MYSQL_DEFAULTS_FILE:-$HOME/.my.cnf}"

UPLOADS_DIR="$APP_DIR/src/storage/app/user_uploads"
DUMP_COMPLETED_MARK='Dump completed'

fail() {
    echo "backup FAILED: $*" >&2
    exit 1
}

prepare_private_dir() {
    umask 077
    mkdir -p "$1" || fail "cannot create $1"
    chmod 700 "$BACKUP_DIR"
}

# dump_database <database> <target directory>: <target>/<database>.sql.gz, checked to be complete.
dump_database() {
    local database="$1" target="$2/$1.sql.gz"
    local partial="$target.partial"

    if ! mysqldump --defaults-extra-file="$MYSQL_DEFAULTS_FILE" \
            --single-transaction --no-tablespaces --routines "$database" | gzip > "$partial"; then
        rm -f "$partial"
        fail "mysqldump of database '$database' did not finish"
    fi
    if ! zcat "$partial" | tail -n 1 | grep -q "$DUMP_COMPLETED_MARK"; then
        rm -f "$partial"
        fail "the dump of database '$database' is incomplete"
    fi
    mv "$partial" "$target"
}

# copy_uploads <target directory> [<previous snapshot>]: unchanged files are hard links to the previous snapshot.
copy_uploads() {
    local target="$1/uploads" previous="${2:-}"
    local link_dest=()

    [ -d "$UPLOADS_DIR" ] || fail "the attachments directory $UPLOADS_DIR is missing"
    [ -n "$previous" ] && [ -d "$previous/uploads" ] && link_dest=(--link-dest="$previous/uploads")
    rsync -a --delete "${link_dest[@]}" "$UPLOADS_DIR/" "$target/" || fail "copying the attachments failed"
}

# keep_newest <directory> <count>: removes all but the <count> newest dated subdirectories
# (names starting with a dot are unfinished backups and are not counted).
keep_newest() {
    local directory="$1" count="$2"

    [ -d "$directory" ] || return 0
    find "$directory" -mindepth 1 -maxdepth 1 -type d ! -name '.*' | sort | head -n "-$count" | xargs -r rm -rf
}

# only_one_at_a_time: stops when another backup still runs (a slow night must not overlap the next one).
only_one_at_a_time() {
    exec 9> "$BACKUP_DIR/.lock"
    flock -n 9 || fail "another backup is still running"
}

# keep_copy_of <snapshot> <directory>: a hard-linked copy that costs no extra space.
# An older copy of the same day is replaced only once the new one is complete.
keep_copy_of() {
    local snapshot="$1" directory="$2"
    local copy="$directory/$(basename "$snapshot")"
    local unfinished="$directory/.$(basename "$snapshot").partial"

    mkdir -p "$directory"
    rm -rf "$unfinished"
    cp -al "$snapshot" "$unfinished" || { rm -rf "$unfinished"; fail "cannot keep $snapshot in $directory"; }
    rm -rf "$copy"
    mv "$unfinished" "$copy"
}
