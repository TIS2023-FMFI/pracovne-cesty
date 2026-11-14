#!/usr/bin/env bash
# Backup taken right before a deployment (task 0.11): everything needed to go back to the running
# version. Prints the directory it wrote. Rollback steps are in deploy/README.md.
#
# Settings: see lib/backup-common.sh. The application database is APP_DATABASE ("cesty");
# KEEP_DEPLOY (10) backups are kept, as each holds a copy of .env with its passwords.
set -euo pipefail

# shellcheck source=lib/backup-common.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/backup-common.sh"

APP_DATABASE="${APP_DATABASE:-cesty}"
KEEP_DEPLOY="${KEEP_DEPLOY:-10}"

# Everything that differs from the commit: changed and staged files as one patch, new files as an archive.
keep_changes_made_on_the_server() {
    local target="$1"

    git -C "$APP_DIR" status --porcelain > "$target/git-status"
    git -C "$APP_DIR" diff --binary HEAD > "$target/local-changes.diff"
    git -C "$APP_DIR" ls-files --others --exclude-standard -z \
        | tar -C "$APP_DIR" --null -T - -czf "$target/untracked.tar.gz"
}

main() {
    local commit target

    commit="$(git -C "$APP_DIR" rev-parse HEAD)" || fail "$APP_DIR is not a git checkout"
    target="$BACKUP_DIR/deploy/$(date +%F-%H%M%S)-${commit:0:7}"
    prepare_private_dir "$target"

    dump_database "$APP_DATABASE" "$target"
    echo "$commit" > "$target/commit"
    keep_changes_made_on_the_server "$target"
    cp "$APP_DIR/src/.env" "$target/env"
    cp "$APP_DIR/src/composer.lock" "$target/composer.lock"

    keep_newest "$BACKUP_DIR/deploy" "$KEEP_DEPLOY"
    echo "Backup before deployment: $target"
}

main
