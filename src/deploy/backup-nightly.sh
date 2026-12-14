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

previous_daily_snapshot() {
    find "$BACKUP_DIR/daily" -mindepth 1 -maxdepth 1 -type d ! -name '.*' ! -name "$TODAY" | sort | tail -n 1
}

# The backup is made under a hidden name and gets its date only when complete, so a failed night
# leaves nothing that would count as a backup or push a good one out.
UNFINISHED=""
forget_unfinished_backup() {
    [ -n "$UNFINISHED" ] && rm -rf "$UNFINISHED"
    return 0
}
trap forget_unfinished_backup EXIT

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
    copy_uploads "$UNFINISHED" "$previous"
    rm -rf "$snapshot"
    mv "$UNFINISHED" "$snapshot"
    UNFINISHED=""

    [ "$(date -d "$TODAY" +%u)" = "$SUNDAY" ] && keep_copy_of "$snapshot" "$BACKUP_DIR/weekly"
    [ "$(date -d "$TODAY" +%d)" = "$FIRST_OF_MONTH" ] && keep_copy_of "$snapshot" "$BACKUP_DIR/monthly"

    keep_newest "$BACKUP_DIR/daily" "$KEEP_DAILY"
    keep_newest "$BACKUP_DIR/weekly" "$KEEP_WEEKLY"
    keep_newest "$BACKUP_DIR/monthly" "$KEEP_MONTHLY"
}

main
