#!/usr/bin/env bash
# Called by a site-specific Hostinger cron. A manual hPanel Redeploy publishes
# ONLY release.json and assets.zip into the isolated inbox; never into app files.
set -Eeuo pipefail
umask 077
site="$HOME/domains/airy-lemonchiffon-chicken-75.hostingersite.com"
live="$site/public_html"
inbox="$live/.riwaj-redeploy-inbox"
control="$site/.riwaj-redeploy-control"
php=/usr/bin/php
url=https://airy-lemonchiffon-chicken-75.hostingersite.com
repo=https://github.com/mohsin-gohar/wedding_halls.git
api=https://api.github.com/repos/mohsin-gohar/wedding_halls
branch=qa/riwaj-grand-20261222
mode="${1:---apply}"
[[ "$mode" = --check || "$mode" = --apply ]] || exit 2
test -d "$control"; test -f "$control/live-revision"
exec 9>"$control/lock"
flock -n 9 || exit 0
test -s "$inbox/release.json"; test -s "$inbox/assets.zip"
test ! -L "$inbox/release.json"; test ! -L "$inbox/assets.zip"
# Strictly parse the three scalar fields. No shell evaluation of manifest content.
"$php" -r '
$m=json_decode(file_get_contents($argv[1]),true);
if (!is_array($m) || ($m["schema"]??null)!==1 || !is_string($m["source_sha"]??null) || !preg_match("/^[a-f0-9]{40}$/D",$m["source_sha"]) || !is_int($m["ci_run"]??null) || $m["ci_run"]<1 || !is_string($m["assets_sha256"]??null) || !preg_match("/^[a-f0-9]{64}$/D",$m["assets_sha256"])) exit(1);
echo $m["source_sha"],"\n",$m["ci_run"],"\n",$m["assets_sha256"],"\n";' "$inbox/release.json" > "$control/manifest-fields"
mapfile -t info < "$control/manifest-fields"
test "${#info[@]}" = 3
target="${info[0]}"; run="${info[1]}"; asset_hash="${info[2]}"
base="$(cat "$control/live-revision")"
[[ "$base" =~ ^[a-f0-9]{40}$ ]]
test -f "$live/.env"; test ! -e "$live/storage/framework/down"
test "$(sha256sum "$inbox/assets.zip" | cut -d' ' -f1)" = "$asset_hash"
# A repeated button press for the current exact release is an idempotent no-op.
if test "$target" = "$base" && test "$mode" = --apply; then
    exit 0
fi
log="$control/latest.log"
if test "$mode" = --apply; then
    # A failed build or unsatisfied gate must not hammer the API each minute.
    if test -f "$control/last-attempt" && grep -Fxq "$target" "$control/last-attempt" && test -n "$(find "$control/last-attempt" -mmin -10 -print)"; then exit 0; fi
    printf '%s\n' "$target" > "$control/last-attempt"
fi
printf 'Checking release %s at %s\n' "$target" "$(date -u +%FT%TZ)" > "$log"
# Read public CI metadata, never tokens. Require the exact QA ref and all four
# jobs, a completed successful run, and the matching SHA.
test "$(git ls-remote "$repo" "refs/heads/$branch" | cut -f1)" = "$target"
curl -fsS --max-time 20 -H 'Accept: application/vnd.github+json' "$api/actions/runs/$run" > "$control/run.json"
curl -fsS --max-time 20 -H 'Accept: application/vnd.github+json' "$api/actions/runs/$run/jobs?per_page=100" > "$control/jobs.json"
"$php" -r '
$r=json_decode(file_get_contents($argv[1]),true); $j=json_decode(file_get_contents($argv[2]),true);
if (($r["head_sha"]??"")!==$argv[3] || ($r["head_branch"]??"")!==$argv[4] || ($r["name"]??"")!=="CI" || ($r["status"]??"")!=="completed" || ($r["conclusion"]??"")!=="success") exit(1);
$required=["Static quality gates","MySQL test suite","Hostinger MariaDB 12.3.4 recovery","Playwright browser QA"];
foreach (($j["jobs"]??[]) as $job) if (($job["status"]??"")==="completed" && ($job["conclusion"]??"")==="success") $required=array_values(array_diff($required,[$job["name"]]));
exit($required?1:0);' "$control/run.json" "$control/jobs.json" "$target" "$branch"
# The inbox is protected by an Apache deny rule. Even in a misconfigured
# webserver it contains only public frontend assets and a public commit ID.
status="$(curl -sS --max-time 15 -o /dev/null -w '%{http_code}' "$url/.riwaj-redeploy-inbox/release.json")"
[[ "$status" = 403 || "$status" = 404 ]]
if test "$target" = "$base"; then
    echo 'VERIFIED INTAKE: latest tested source is already live; no changes required.' | tee -a "$log"
    exit 0
fi
if test "$mode" = --check; then
    echo 'VERIFIED INTAKE; different revision would require scoped release preparation.' | tee -a "$log"
    exit 0
fi
stage="$(mktemp -d "$control/stage.XXXXXXXX")"
rb="$(mktemp -d "$control/rollback.XXXXXXXX")"
# Copy the exact published artifact before the next hPanel deployment can alter
# it. Recheck hash after copy. Clone trusted code from the public QA branch.
cp "$inbox/assets.zip" "$stage/assets.zip"
test "$(sha256sum "$stage/assets.zip" | cut -d' ' -f1)" = "$asset_hash"
git clone --quiet --single-branch --branch "$branch" "$repo" "$stage/src"
src="$stage/src"
test "$(git -C "$src" rev-parse HEAD)" = "$target"
git -C "$src" merge-base --is-ancestor "$base" "$target"
# Never launch a migration, data import, storage rewrite, or unknown operation
# in response to the single button. Such releases need a separate deployment.
git -C "$src" diff --name-only --no-renames -z "$base" "$target" > "$stage/changed-paths"
mapfile -d '' -t changed < "$stage/changed-paths"
paths=()
for f in "${changed[@]}"; do
    [[ "$f" != *$'\n'* && "$f" != *$'\r'* && "$f" != /* && "$f" != *../* ]]
    case "$f" in
        .env.example|.env.production.example) ;; # examples are not runtime credentials
        database/migrations/*|storage/*|.env|.env.*|public/storage|public/storage/*|public/uploads/*|public/build/*|public/hot)
            echo "BLOCKED: schema, storage or environment change requires reviewed deployment" | tee -a "$log"; exit 1 ;;
        app/*|config/*|resources/*|routes/*|bootstrap/app.php|bootstrap/providers.php|public/*|lang/*|composer.json|composer.lock|package.json|package-lock.json|artisan|vite.config.js|.htaccess|database/factories/*|database/seeders/*)
            paths+=("$f") ;;
        tests/*|docs/*|deploy/*|deployment/*|docker/*|.github/*|README*|*.md|*.csv|.gitignore|.gitattributes|phpunit*.xml|playwright.config.ts|pint.json|Dockerfile|docker-compose.yml|deploy-hostinger.sh)
            ;;
        *) echo "BLOCKED: unsupported changed path; manual review required" | tee -a "$log"; exit 1 ;;
    esac
done
for f in "${paths[@]}"; do
    test ! -L "$live/$f"; test ! -L "$src/$f"
    if git -C "$src" cat-file -e "$base:$f" 2>/dev/null; then
        test -f "$live/$f"
        git -C "$src" show "$base:$f" | cmp -s - "$live/$f"
        mkdir -p "$rb/files/$(dirname "$f")"
        cp -p "$live/$f" "$rb/files/$f"
        cmp -s "$rb/files/$f" "$live/$f"
    else
        test ! -e "$live/$f"
    fi
done
# Extract only the expected regular Vite files, with no absolute/traversal names.
unzip -Z1 "$stage/assets.zip" > "$stage/zip-list"
test -s "$stage/zip-list"
if grep -Ev '^(manifest\.json|assets/[A-Za-z0-9._-]+)$' "$stage/zip-list" | grep -q .; then echo 'Unsafe asset archive'; exit 1; fi
mkdir -p "$src/public/build"
unzip -q "$stage/assets.zip" -d "$src/public/build"
test -z "$(find "$src/public/build" -type l -print -quit)"
test -s "$src/public/build/manifest.json"
"$php" -r '
$d=$argv[1]; $m=json_decode(file_get_contents($d."/manifest.json"),true);
if (!is_array($m)||!count($m))exit(1);
foreach($m as $entry) foreach(array_merge([$entry["file"]??""],$entry["css"]??[],$entry["assets"]??[]) as $f) if(!preg_match("~^assets/[A-Za-z0-9._-]+$~D",$f)||!is_file($d."/".$f))exit(1);' "$src/public/build"
# Prepare production vendor in private staging. No Composer scripts or fresh
# credentials. Then compile routes and views under isolated synthetic settings.
cd "$src"
test ! -e .env
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts >> "$log" 2>&1
chmod -R a+rX,u+w vendor
for f in "${paths[@]}"; do if [[ "$f" = *.php && -f "$src/$f" ]]; then "$php" -l "$src/$f" >/dev/null; fi; done
(
  export APP_ENV=testing APP_KEY="base64:$(openssl rand -base64 32)" DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= MAIL_MAILER=array CACHE_STORE=file SESSION_DRIVER=array QUEUE_CONNECTION=sync BOOKING_LOCK_STORE=array
  "$php" artisan package:discover --no-ansi &&
  "$php" artisan route:cache --no-ansi &&
  "$php" artisan view:cache --no-ansi
) >> "$log" 2>&1
# Back up current database in-place with encryption and verify; no copies leave
# the hosting account. No schema or data modifications are performed by rollout.
cd "$live"
"$php" artisan backup:database --encrypt --no-ansi >> "$log" 2>&1
"$php" artisan backup:database --verify-only --no-ansi >> "$log" 2>&1
test -z "$(find storage/app/backups -maxdepth 1 -type f -name '*.sql' -print -quit)"
test -s public/build/manifest.json
cp -p public/build/manifest.json "$rb/manifest.json"
env_hash="$(sha256sum .env | cut -d' ' -f1)"
refresh() {
    "$php" artisan package:discover --no-ansi &&
    "$php" artisan config:cache --no-ansi &&
    "$php" artisan route:cache --no-ansi &&
    "$php" artisan view:cache --no-ansi &&
    "$php" artisan event:cache --no-ansi
}
smoke() {
    for p in /up / /venues /contact /login /customer/login /password/forgot /password/reset; do
        test "$(curl -sSL --max-time 20 -o /dev/null -w '%{http_code}' "$url$p")" = 200 || return 1
    done
}
rollback() {
    trap - ERR INT TERM
    set +e
    failed=0
    cd "$live" || exit 1
    if test ! -e storage/framework/down; then
        "$php" artisan down --render=errors::503 --retry=60 --no-ansi >> "$log" 2>&1 || { echo 'ROLLBACK BLOCKED: maintenance unavailable' >> "$log"; exit 1; }
    fi
    for f in "${paths[@]}"; do
        if test -f "$rb/files/$f"; then install -D -m 644 "$rb/files/$f" "$live/$f" || failed=1
        elif test -e "$live/$f"; then
            if cmp -s "$src/$f" "$live/$f"; then rm -- "$live/$f" || failed=1; else failed=1; fi
        fi
    done
    if test -d "$rb/vendor"; then
        if test -d "$live/vendor"; then mv "$live/vendor" "$rb/failed-vendor" || failed=1; fi
        mv "$rb/vendor" "$live/vendor" || failed=1
    fi
    install -m 644 "$rb/manifest.json" "$live/public/build/manifest.json" || failed=1
    if test "$failed" = 0 && refresh >> "$log" 2>&1 && "$php" artisan up --no-ansi >> "$log" 2>&1; then echo 'ROLLBACK COMPLETE' >> "$log"; else echo 'ROLLBACK INCOMPLETE; MAINTENANCE ON' >> "$log"; fi
    exit 1
}
# Recheck the inbox to ensure this release is still the one manually requested.
test "$(sha256sum "$inbox/assets.zip" | cut -d' ' -f1)" = "$asset_hash"
"$php" artisan down --render=errors::503 --retry=60 --no-ansi >> "$log" 2>&1 || { if test -e storage/framework/down; then "$php" artisan up --no-ansi >> "$log" 2>&1; fi; exit 1; }
trap rollback ERR INT TERM
test -e storage/framework/down
for f in "${paths[@]}"; do
    if test -f "$src/$f"; then install -D -m 644 "$src/$f" "$live/$f"
    elif test -f "$rb/files/$f"; then cmp -s "$rb/files/$f" "$live/$f"; rm -- "$live/$f"
    fi
done
mv vendor "$rb/vendor"
mv "$src/vendor" vendor
# Keep previously hashed assets for in-flight browser sessions; overwrite
# manifest only after all new assets exist. No media directory is touched.
mkdir -p public/build/assets
rsync -a --chmod=D755,F644 "$src/public/build/assets/" public/build/assets/
install -m 644 "$src/public/build/manifest.json" public/build/manifest.json
refresh >> "$log" 2>&1
for f in "${paths[@]}"; do if test -f "$src/$f"; then cmp -s "$src/$f" "$live/$f"; else test ! -e "$live/$f"; fi; done
test "$(sha256sum .env | cut -d' ' -f1)" = "$env_hash"
"$php" artisan up --no-ansi >> "$log" 2>&1
test ! -e storage/framework/down
smoke
printf '%s\n' "$target" > "$control/live-revision.new"
mv "$control/live-revision.new" "$control/live-revision"
trap - ERR INT TERM
echo "DEPLOYED $target; public smoke passed; data/settings preserved." | tee -a "$log"
