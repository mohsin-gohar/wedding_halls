#!/usr/bin/env bash
set -euo pipefail
# Invoke ONLY from the GitHub Actions disposable MySQL service job. The PHP
# probe refuses any other source, and the restore command checks target grants.
test "${GITHUB_ACTIONS:-}" = true
php tests/Operations/mysql-dr-probe.php
export RIWAJ_DR_DB_HOST=127.0.0.1 RIWAJ_DR_DB_PORT=3306
export RIWAJ_DR_DB_DATABASE=riwaj_grand_dr_test RIWAJ_DR_DB_USERNAME=riwaj_dr_ci
export RIWAJ_DR_DB_PASSWORD="$(openssl rand -hex 24)"
export BACKUP_ENCRYPTION_KEY="$(openssl rand -hex 32)"
MYSQL_PWD="$CI_MYSQL_ROOT_PASSWORD" mysql -h127.0.0.1 -uroot --execute "CREATE DATABASE \`riwaj_grand_dr_test\` CHARACTER SET utf8mb4; CREATE USER 'riwaj_dr_ci'@'%' IDENTIFIED BY '$RIWAJ_DR_DB_PASSWORD'; GRANT ALL PRIVILEGES ON \`riwaj\\_grand\\_dr\\_test\`.* TO 'riwaj_dr_ci'@'%';"
dest="$(mktemp -d)"
trap 'rm -rf -- "$dest"' EXIT
php -d disable_functions=exec artisan backup:database --encrypt --destination="$dest"
php -d disable_functions=exec artisan backup:database --verify-only --destination="$dest"
mapfile -t archives < <(find "$dest" -maxdepth 1 -type f -name 'backup_*.sql.enc')
test "${#archives[@]}" = 1
test -f "${archives[0]}.sha256"
test -f "${archives[0]}.rows.json"
test -z "$(find "$dest" -maxdepth 1 -type f -name '*.sql' -print -quit)"
php -d disable_functions=exec artisan backup:restore-test --file="${archives[0]}" --force-dr-test-db
value="$(MYSQL_PWD="$RIWAJ_DR_DB_PASSWORD" mysql -h127.0.0.1 -u"$RIWAJ_DR_DB_USERNAME" "$RIWAJ_DR_DB_DATABASE" --batch --skip-column-names --execute "SELECT JSON_UNQUOTE(value) FROM platform_settings WHERE \`key\`='dr.ci.committed.probe'")"
test "$value" = synthetic-ci-restore-verified
# A second attempt against a populated target must fail without overwriting.
if php -d disable_functions=exec artisan backup:restore-test --file="${archives[0]}" --force-dr-test-db > "$dest/retry.txt" 2>&1; then
  echo 'Unsafe nonempty restore was accepted' >&2
  exit 1
fi
grep -F 'database is not empty' "$dest/retry.txt"
echo 'Verified encrypted committed-snapshot restore with exec disabled, including nonempty target refusal.'
