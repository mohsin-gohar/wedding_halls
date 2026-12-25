#!/usr/bin/env bash
set -euo pipefail
# Invoke ONLY from the GitHub Actions disposable database service jobs. The PHP
# probe refuses any other source, and the restore command checks target grants.
test "${GITHUB_ACTIONS:-}" = true
php tests/Operations/mysql-dr-probe.php
export RIWAJ_DR_DB_HOST=127.0.0.1 RIWAJ_DR_DB_PORT=3306
export RIWAJ_DR_DB_DATABASE=riwaj_grand_dr_test RIWAJ_DR_DB_USERNAME=riwaj_dr_ci
export RIWAJ_DR_DB_PASSWORD="$(openssl rand -hex 24)"
unset BACKUP_ENCRYPTION_KEY BACKUP_ENCRYPTION_ENABLED APP_KEY
backup_key="$(openssl rand -hex 32)"
source_app_key="base64:$(openssl rand -base64 32)"
restore_app_key="base64:$(openssl rand -base64 32)"
test "$source_app_key" != "$restore_app_key"
MYSQL_PWD="$CI_MYSQL_ROOT_PASSWORD" mysql -h127.0.0.1 -uroot --execute "CREATE DATABASE \`riwaj_grand_dr_test\` CHARACTER SET utf8mb4; CREATE USER 'riwaj_dr_ci'@'%' IDENTIFIED BY '$RIWAJ_DR_DB_PASSWORD'; GRANT ALL PRIVILEGES ON \`riwaj\\_grand\\_dr\\_test\`.* TO 'riwaj_dr_ci'@'%';"
dest="$(mktemp -d)"
# Keep generated credentials and cache files out of source control and logs.
env_file=".env.dr-ci"
test ! -e "$env_file"
trap 'rm -f -- "$env_file"; rm -rf -- "$dest"' EXIT
umask 077
export APP_CONFIG_CACHE="$dest/config.php"

cache_config() {
  # No key in the child process environment or command-line arguments.
  # The cached Artisan invocation must use the environment-file value.
  sed -E '/^(APP_KEY|BACKUP_ENCRYPTION_KEY|BACKUP_ENCRYPTION_ENABLED)=/d' .env > "$env_file"
  printf '\nAPP_KEY=%s\nBACKUP_ENCRYPTION_KEY=%s\nBACKUP_ENCRYPTION_ENABLED=true\n' "$1" "$2" >> "$env_file"
  php -d disable_functions=exec artisan config:cache --env=dr-ci
  test -f "$APP_CONFIG_CACHE"
}

cache_config "$source_app_key" "$backup_key"
# No --encrypt flag: exercise the cached configuration switch as well.
php -d disable_functions=exec artisan backup:database --destination="$dest"
php -d disable_functions=exec artisan backup:database --verify-only --destination="$dest"
mapfile -t archives < <(find "$dest" -maxdepth 1 -type f -name 'backup_*.sql.enc')
test "${#archives[@]}" = 1
test -f "${archives[0]}.sha256"
test -f "${archives[0]}.rows.json"
test -z "$(find "$dest" -maxdepth 1 -type f -name '*.sql' -print -quit)"
# A different app key and wrong dedicated key must reject before importing.
cache_config "$restore_app_key" "$(openssl rand -hex 32)"
if php -d disable_functions=exec artisan backup:restore-test --file="${archives[0]}" --force-dr-test-db > "$dest/wrong-key.txt" 2>&1; then
  echo 'Restore accepted an incorrect backup key' >&2
  exit 1
fi
grep -F 'Restore or validation failed' "$dest/wrong-key.txt"
test "$(MYSQL_PWD="$RIWAJ_DR_DB_PASSWORD" mysql -h127.0.0.1 -u"$RIWAJ_DR_DB_USERNAME" "$RIWAJ_DR_DB_DATABASE" --batch --skip-column-names --execute 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')" = 0

cache_config "$restore_app_key" "$backup_key"
# All account changes below affect the disposable CI database only.
reject_scoped_restore() {
  if php -d disable_functions=exec artisan backup:restore-test --file="${archives[0]}" --force-dr-test-db > "$dest/grant-refusal.txt" 2>&1; then
    echo 'Restore accepted excessive privileges' >&2
    exit 1
  fi
  grep -F 'privileges must be restricted' "$dest/grant-refusal.txt"
  test "$(MYSQL_PWD="$RIWAJ_DR_DB_PASSWORD" mysql -h127.0.0.1 -u"$RIWAJ_DR_DB_USERNAME" "$RIWAJ_DR_DB_DATABASE" --batch --skip-column-names --execute 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')" = 0
}

MYSQL_PWD="$CI_MYSQL_ROOT_PASSWORD" mysql -h127.0.0.1 -uroot --execute "GRANT SELECT ON *.* TO 'riwaj_dr_ci'@'%';"
reject_scoped_restore
MYSQL_PWD="$CI_MYSQL_ROOT_PASSWORD" mysql -h127.0.0.1 -uroot --execute "REVOKE SELECT ON *.* FROM 'riwaj_dr_ci'@'%';"
if [ "${CI_DR_ENGINE:-mysql}" = mariadb ]; then
  # Verify an inherited PUBLIC grant is rejected even without a role selected.
  MYSQL_PWD="$CI_MYSQL_ROOT_PASSWORD" mysql -h127.0.0.1 -uroot --execute "GRANT SELECT ON *.* TO PUBLIC;"
  reject_scoped_restore
  MYSQL_PWD="$CI_MYSQL_ROOT_PASSWORD" mysql -h127.0.0.1 -uroot --execute "REVOKE SELECT ON *.* FROM PUBLIC;"
  echo 'Inherited MariaDB PUBLIC privilege refused.'
fi
php -d disable_functions=exec artisan backup:restore-test --file="${archives[0]}" --force-dr-test-db
value="$(MYSQL_PWD="$RIWAJ_DR_DB_PASSWORD" mysql -h127.0.0.1 -u"$RIWAJ_DR_DB_USERNAME" "$RIWAJ_DR_DB_DATABASE" --batch --skip-column-names --execute "SELECT JSON_UNQUOTE(value) FROM platform_settings WHERE \`key\`='dr.ci.committed.probe'")"
test "$value" = synthetic-ci-restore-verified
# A second attempt against a populated target must fail without overwriting.
if php -d disable_functions=exec artisan backup:restore-test --file="${archives[0]}" --force-dr-test-db > "$dest/retry.txt" 2>&1; then
  echo 'Unsafe nonempty restore was accepted' >&2
  exit 1
fi
grep -F 'database is not empty' "$dest/retry.txt"
echo 'Verified cached-config encrypted snapshot restore with distinct app keys, wrong-key rejection, exec disabled and nonempty target refusal.'
