#!/usr/bin/env bash
# Tests of the backup scripts (task 0.11). Runs in the development container against its MySQL:
#   ./vendor/bin/sail exec laravel.test bash deploy/tests/backup-test.sh
# Uses a throw-away application directory and backup directory; reads the database `cesty`.
set -uo pipefail

DEPLOY_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

FAILURES=0
pass() { echo "  ok   $1"; }
fail() { echo "  FAIL $1"; FAILURES=$((FAILURES + 1)); }
check() { local name="$1"; shift; if "$@"; then pass "$name"; else fail "$name"; fi; }

# --- fixtures ---------------------------------------------------------------------------------

make_mysql_credentials() {
    cat > "$WORK/my.cnf" <<EOF
[client]
host=${DB_HOST:-mysql}
user=${DB_USERNAME:-sail}
password="${DB_PASSWORD:-password}"
EOF
    chmod 600 "$WORK/my.cnf"
}

make_application() {
    local app="$WORK/app"
    mkdir -p "$app/src/storage/app/user_uploads"
    echo "pozvanka" > "$app/src/storage/app/user_uploads/pozvanka.pdf"
    echo "APP_KEY=secret" > "$app/src/.env"
    echo '{}' > "$app/src/composer.lock"
    git -C "$app" init -q
    git -C "$app" -c user.email=t@t -c user.name=t commit -q --allow-empty -m start
    echo "local change" >> "$app/src/.env.local-edit"
    git -C "$app" add -A >/dev/null
    git -C "$app" -c user.email=t@t -c user.name=t commit -q -m files
    echo "edited on the server" > "$app/src/composer.lock"
    echo "staged on the server" > "$app/src/staged.txt"
    git -C "$app" add src/staged.txt
    echo "new file on the server" > "$app/src/untracked.txt"
}

nightly() {
    APP_DIR="$WORK/app" BACKUP_DIR="$WORK/backups" MYSQL_DEFAULTS_FILE="$WORK/my.cnf" \
        DATABASES="${1:-cesty}" TODAY="${TODAY:-2026-11-15}" \
        bash "$DEPLOY_DIR/backup-nightly.sh"
}

before_deploy() {
    APP_DIR="$WORK/app" BACKUP_DIR="$WORK/backups" MYSQL_DEFAULTS_FILE="$WORK/my.cnf" \
        bash "$DEPLOY_DIR/backup-before-deploy.sh"
}

inode() { stat -c %i "$1" 2>/dev/null || echo "missing:$1"; }
is_complete_dump() { gzip -t "$1" && zcat "$1" | tail -n 1 | grep -q 'Dump completed'; }

make_mysql_credentials
make_application

# --- nightly ----------------------------------------------------------------------------------

echo "nightly backup"
output="$(nightly 2>&1)"; status=$?
check "succeeds quietly (cron mails only failures)" test "$status" -eq 0 -a -z "$output"
day="$WORK/backups/daily/2026-11-15"
check "dumps the database, complete" is_complete_dump "$day/cesty.sql.gz"
check "copies the attachments" cmp -s "$day/uploads/pozvanka.pdf" "$WORK/app/src/storage/app/user_uploads/pozvanka.pdf"
check "only the owner can read the backups" test "$(stat -c %a "$WORK/backups")" = 700

TODAY=2026-11-16 nightly >/dev/null 2>&1
check "an unchanged attachment is not stored twice" \
    test "$(inode "$WORK/backups/daily/2026-11-16/uploads/pozvanka.pdf")" = "$(inode "$day/uploads/pozvanka.pdf")"

TODAY=2026-11-15 nightly >/dev/null 2>&1   # a Sunday
check "a Sunday backup is kept as a weekly one" test -f "$WORK/backups/weekly/2026-11-15/cesty.sql.gz"
TODAY=2026-12-01 nightly >/dev/null 2>&1
check "the backup of the 1st is kept as a monthly one" test -f "$WORK/backups/monthly/2026-12-01/cesty.sql.gz"

for d in $(seq -w 1 20); do TODAY="2027-01-$d" nightly >/dev/null 2>&1; done
check "keeps the 14 newest daily backups" test "$(ls "$WORK/backups/daily" | wc -l)" -eq 14
check "the oldest kept daily backup is 14 days old" test -d "$WORK/backups/daily/2027-01-07"

for w in $(seq 1 10); do TODAY="$(date -d "2027-02-07 +$((w * 7)) days" +%F)" nightly >/dev/null 2>&1; done
check "keeps the 8 newest weekly backups" test "$(ls "$WORK/backups/weekly" | wc -l)" -eq 8

TODAY=2027-04-18 nightly >/dev/null 2>&1   # a Sunday, already backed up above
check "running again on the same day keeps the weekly copy" test -f "$WORK/backups/weekly/2027-04-18/cesty.sql.gz"

output="$(TODAY=2027-04-19 nightly no_such_database 2>&1)"; status=$?
check "fails loudly when the database cannot be dumped" test "$status" -ne 0 -a -n "$output"
check "a failed backup leaves nothing behind" test -z "$(ls -A "$WORK/backups/daily" | grep -e 2027-04-19 -e partial)"

mv "$WORK/app/src/storage/app/user_uploads" "$WORK/uploads-away"
output="$(TODAY=2027-04-20 nightly 2>&1)"; status=$?
mv "$WORK/uploads-away" "$WORK/app/src/storage/app/user_uploads"
check "fails loudly when the attachments are missing" test "$status" -ne 0 -a -n "$output"
check "and leaves no half-made backup" test ! -e "$WORK/backups/daily/2027-04-20"

receipts="$WORK/app/src/storage/app/user_uploads/receipts"
mkdir "$receipts" && chmod 000 "$receipts"
daily_before="$(ls "$WORK/backups/daily")"
output="$(TODAY=2027-04-21 nightly 2>&1)"; status=$?
check "fails loudly when a folder of attachments cannot be read" test "$status" -ne 0 -a -n "$output"
check "but keeps the databases of that night, complete" is_complete_dump "$WORK/backups/databases-only/2027-04-21/cesty.sql.gz"
check "and tells where they are" test "${output/databases-only\/2027-04-21/}" != "$output"
check "without the attachments copied in part" test ! -e "$WORK/backups/databases-only/2027-04-21/uploads"
check "such a night pushes no complete backup out" test "$(ls "$WORK/backups/daily")" = "$daily_before"

for d in $(seq -w 1 16); do TODAY="2027-05-$d" nightly >/dev/null 2>&1; done
check "keeps the 14 newest nights with databases only" test "$(ls "$WORK/backups/databases-only" 2>/dev/null | wc -l)" -eq 14

chmod 700 "$receipts"
TODAY=2027-05-16 nightly >/dev/null 2>&1
check "a complete backup later that day replaces the databases alone" \
    test -d "$WORK/backups/daily/2027-05-16/uploads/receipts" -a ! -e "$WORK/backups/databases-only/2027-05-16"

# --- before a deployment ----------------------------------------------------------------------

echo "backup before a deployment"
output="$(before_deploy 2>&1)"; status=$?
check "succeeds" test "$status" -eq 0
deploy_dir="$(ls -d "$WORK"/backups/deploy/* 2>/dev/null | head -n 1)"
commit="$(git -C "$WORK/app" rev-parse HEAD)"
check "is named after the deployed commit" test -n "$deploy_dir" -a "${deploy_dir##*-}" = "${commit:0:7}"
check "tells where it is" test -n "$deploy_dir" -a "${output/$deploy_dir/}" != "$output"
check "dumps the application database, complete" is_complete_dump "$deploy_dir/cesty.sql.gz"
check "records the commit" test "$(cat "$deploy_dir/commit")" = "$commit"
check "keeps the changes made by hand on the server" grep -q "edited on the server" "$deploy_dir/local-changes.diff"
check "keeps changes already staged on the server" grep -q "staged on the server" "$deploy_dir/local-changes.diff"
check "keeps new files made on the server" bash -c "tar -xOzf '$deploy_dir/untracked.tar.gz' src/untracked.txt | grep -q 'new file on the server'"
check "keeps the configuration" cmp -s "$deploy_dir/env" "$WORK/app/src/.env"
check "keeps composer.lock" cmp -s "$deploy_dir/composer.lock" "$WORK/app/src/composer.lock"
check "the copy of the configuration is private" test "$(stat -c %a "$deploy_dir/env")" = 600

for i in $(seq 1 11); do before_deploy >/dev/null 2>&1; sleep 1; done
check "keeps the 10 newest backups before a deployment" test "$(ls "$WORK/backups/deploy" | wc -l)" -eq 10

echo
if [ "$FAILURES" -eq 0 ]; then echo "all backup tests passed"; else echo "$FAILURES backup test(s) failed"; exit 1; fi
