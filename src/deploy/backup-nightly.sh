#!/usr/bin/env bash
# Nightly backup of Pracovné cesty (task 0.11): the databases and the attachments.
# Quiet when it succeeds, so cron sends an e-mail only when something fails. See deploy/README.md.
#
# Settings beyond those of lib/backup-common.sh:
#   DATABASES      databases to dump                         ("cesty dochadzka")
#   KEEP_DAILY / KEEP_WEEKLY / KEEP_MONTHLY                  (14 / 8 / 12)
#   TODAY          date of the backup, YYYY-MM-DD; for tests  (today)
set -euo pipefail

# shellcheck source=lib/backup-common.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/backup-common.sh"

DATABASES="${DATABASES:-cesty dochadzka}"
KEEP_DAILY="${KEEP_DAILY:-14}"
KEEP_WEEKLY="${KEEP_WEEKLY:-8}"
KEEP_MONTHLY="${KEEP_MONTHLY:-12}"
TODAY="${TODAY:-$(date +%F)}"

SUNDAY=7
FIRST_OF_MONTH=01
DATABASES_ONLY_DIR="$BACKUP_DIR/databases-only"

previous_daily_snapshot() {
    find "$BACKUP_DIR/daily" -mindepth 1 -maxdepth 1 -type d ! -name '.*' ! -name "$TODAY" | sort | tail -n 1
}

# The backup is made under a hidden name and gets its date only when complete, so a failed night
# leaves nothing that would count as a complete backup or push a good one out.
UNFINISHED=""
forget_unfinished_backup() {
    [ -n "$UNFINISHED" ] && rm -rf "$UNFINISHED"
    return 0
}
trap forget_unfinished_backup EXIT

# The attachments could not be copied: the finished dumps are kept apart from the complete backups,
# so they neither count as one nor push one out.
keep_databases_only() {
    local kept="$DATABASES_ONLY_DIR/$TODAY"

    rm -rf "$UNFINISHED/uploads" "$kept"
    mkdir -p "$DATABASES_ONLY_DIR"
    mv "$UNFINISHED" "$kept"
    UNFINISHED=""
    keep_newest "$DATABASES_ONLY_DIR" "$KEEP_DAILY"
    echo "only the databases are backed up: $kept" >&2
}

main() {
    local snapshot="$BACKUP_DIR/daily/$TODAY"
    local previous

    UNFINISHED="$BACKUP_DIR/daily/.$TODAY.partial"
    prepare_private_dir "$BACKUP_DIR/daily"
    only_one_at_a_time
    rm -rf "$UNFINISHED"
    mkdir "$UNFINISHED"
    previous="$(previous_daily_snapshot)"

    for database in $DATABASES; do
        dump_database "$database" "$UNFINISHED"
    done
    # In a subshell, so that its failure does not end the script before the dumps are safe
    if ! (copy_uploads "$UNFINISHED" "$previous"); then
        keep_databases_only
        exit 1
    fi
    rm -rf "$snapshot"
    mv "$UNFINISHED" "$snapshot"
    rm -rf "${DATABASES_ONLY_DIR:?}/$TODAY"
    UNFINISHED=""

    [ "$(date -d "$TODAY" +%u)" = "$SUNDAY" ] && keep_copy_of "$snapshot" "$BACKUP_DIR/weekly"
    [ "$(date -d "$TODAY" +%d)" = "$FIRST_OF_MONTH" ] && keep_copy_of "$snapshot" "$BACKUP_DIR/monthly"

    keep_newest "$BACKUP_DIR/daily" "$KEEP_DAILY"
    keep_newest "$BACKUP_DIR/weekly" "$KEEP_WEEKLY"
    keep_newest "$BACKUP_DIR/monthly" "$KEEP_MONTHLY"
}

main
