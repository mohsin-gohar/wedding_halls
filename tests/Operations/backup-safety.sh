#!/usr/bin/env bash
# Local-only smoke test. Real encryption, compression and checksums; test
# doubles for database/Compose and off-site transfer. No host is contacted.
set -Eeuo pipefail
umask 077
root="$(cd "$(dirname -- "$0")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf -- "$tmp"' EXIT
for bin in age age-keygen flock sha256sum; do command -v "$bin" >/dev/null || { echo "$bin is required" >&2; exit 1; }; done

mkdir -p "$tmp/bin" "$tmp/source/storage/app/private" "$tmp/offsite" "$tmp/backup"
printf 'synthetic uploaded file\n' > "$tmp/source/storage/app/private/proof.txt"
printf 'CREATE TABLE migrations (id INTEGER);\nINSERT INTO migrations VALUES (1);\n' > "$tmp/source/schema.sql"
export FIXTURE="$tmp/source" TEST_IMPORT="$tmp/import.sql"
export BACKUP_DIR="$tmp/backup" RCLONE_REMOTE="$tmp/offsite"
export AGE_IDENTITY="$tmp/age.key"
age-keygen -o "$AGE_IDENTITY" 2>/dev/null
AGE_RECIPIENT="$(age-keygen -y "$AGE_IDENTITY")"
export AGE_RECIPIENT

cat > "$tmp/bin/docker" <<'SH'
#!/usr/bin/env bash
case "$1:$2:$3:$4" in
  compose:config:-q:) exit 0 ;;
  compose:exec:-T:db) cat "$FIXTURE/schema.sql" ;;
  compose:exec:-T:app) tar -czf - -C "$FIXTURE" storage/app ;;
  *) exit 9 ;;
esac
SH
cat > "$tmp/bin/rclone" <<'SH'
#!/usr/bin/env bash
[[ "$1" == copyto ]] || exit 9
cp -- "$2" "$3"
SH
cat > "$tmp/bin/mysql" <<'SH'
#!/usr/bin/env bash
[[ "$*" == *' staging.example.invalid '* ]] || exit 9
case "$*" in
  *'information_schema.tables'*) if [[ -s "$TEST_IMPORT" ]]; then echo 1; else echo 0; fi ;;
  *'COUNT(*) FROM migrations'*) echo 1 ;;
  *) cat > "$TEST_IMPORT" ;;
esac
SH
cat > "$tmp/bin/date" <<'SH'
#!/usr/bin/env bash
echo 20261218T180000Z
SH
chmod 700 "$tmp/bin/"*
export PATH="$tmp/bin:$PATH"

if flock -x "$BACKUP_DIR/.backup.lock" bash "$root/deploy/backup-docker.sh" > "$tmp/lock.log" 2>&1; then
  echo "A competing backup was not rejected" >&2
  exit 1
fi
grep -q 'already running' "$tmp/lock.log"
bash "$root/deploy/backup-docker.sh"

db="$BACKUP_DIR/riwaj-grand-20261218T180000Z.sql.gz.age"
media="$BACKUP_DIR/riwaj-storage-20261218T180000Z.tar.gz.age"
for artifact in "$db" "$media" "$db.sha256" "$media.sha256"; do
  cmp -- "$artifact" "$RCLONE_REMOTE/$(basename "$artifact")"
done
if bash "$root/deploy/backup-docker.sh" > "$tmp/duplicate.log" 2>&1; then
  echo "An existing backup timestamp was not protected" >&2
  exit 1
fi
grep -q 'already exists for this timestamp' "$tmp/duplicate.log"
cmp -- "$db" "$RCLONE_REMOTE/$(basename "$db")"
cmp -- "$media" "$RCLONE_REMOTE/$(basename "$media")"

export DB_DATABASE=riwaj_live_fixture DB_HOST=production.example.invalid
export RESTORE_DB_HOST=staging.example.invalid RESTORE_DB_DATABASE=riwaj_restore_drill
export RESTORE_DB_USERNAME=fixture
RESTORE_DB_PASSWORD="$(head -c 24 /dev/urandom | base64)"
export RESTORE_DB_PASSWORD
export RESTORE_CONFIRM=riwaj_restore_drill
cp -- "$media.sha256" "$db.sha256"
if bash "$root/deploy/restore-drill.sh" "$db" > "$tmp/wrong-db.log" 2>&1; then
  echo "The database restore accepted a different archive's checksum" >&2
  exit 1
fi
grep -q 'checksum does not match' "$tmp/wrong-db.log"
test ! -e "$TEST_IMPORT"
cp -- "$RCLONE_REMOTE/$(basename "$db").sha256" "$db.sha256"
bash "$root/deploy/restore-drill.sh" "$db"
cmp -- "$TEST_IMPORT" "$FIXTURE/schema.sql"

export PRODUCTION_STORAGE_DIR="$FIXTURE/storage" RESTORE_STORAGE_DIR="$tmp/storage_restore_drill"
export RESTORE_CONFIRM=storage_restore_drill
cp -- "$db.sha256" "$media.sha256"
if bash "$root/deploy/restore-storage-drill.sh" "$media" > "$tmp/wrong-storage.log" 2>&1; then
  echo "The storage restore accepted a different archive's checksum" >&2
  exit 1
fi
grep -q 'checksum does not match' "$tmp/wrong-storage.log"
test ! -e "$RESTORE_STORAGE_DIR"
cp -- "$RCLONE_REMOTE/$(basename "$media").sha256" "$media.sha256"
bash "$root/deploy/restore-storage-drill.sh" "$media"
cmp -- "$FIXTURE/storage/app/private/proof.txt" "$RESTORE_STORAGE_DIR/storage/app/private/proof.txt"
echo "Backup safety smoke test passed (local fixtures only)."
