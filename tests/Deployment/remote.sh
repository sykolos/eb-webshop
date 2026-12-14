#!/usr/bin/env bash
set -Eeuo pipefail
# CI runners differ (sudo-rs, uutils); name the failing line instead of exiting silently.
report_failure() {
  local line=$1 command=$2 log
  echo "FAILED: tests/Deployment/remote.sh line $line: $command" >&2
  for log in "${home:-}/result.log" "${home:-}/build.log"; do
    if [[ -s $log ]]; then echo "--- $log" >&2; cat "$log" >&2; fi
  done
}
trap 'report_failure "$LINENO" "$BASH_COMMAND"' ERR

# Linux filesystem integration test. PHP commands are simulated; no database or SSH.
root=$(cd "$(dirname "$0")/../.." && pwd)
home=$(mktemp -d /home/eb-deploy-test-XXXXXX)
# Production layout needs /home/USER/myapp and /home/USER/public_html directly.
prod_home=$(mktemp -d /home/eb-deploy-prod-XXXXXX)
trap '[[ $home == /home/eb-deploy-test-* ]] && rm -rf -- "$home"; [[ $prod_home == /home/eb-deploy-prod-* ]] && rm -rf -- "$prod_home"' EXIT
revision=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
base="$home/ebtest"
app="$base/myapp"
public="$base/public_html"
incoming="$base/.deploy-incoming/$revision"
export TRACE_FILE="$home/commands.log"

# The hosting runs under CageFS without /dev/fd: process substitution fails there.
if grep -nE '[<>]\(' "$root/scripts/deploy/remote.sh"; then
  echo 'FAIL remote.sh uses process substitution' >&2; exit 1
fi
echo 'PASS remote.sh has no process substitution'

cat >"$home/fake-php" <<'BASH'
#!/usr/bin/env bash
set -euo pipefail
printf '%s|%s\n' "$PWD" "$*" >> "$TRACE_FILE"
case "$1" in
  scripts/deploy/configure-path.php)
    [[ ${FAIL_CONFIGURE:-0} != 1 ]] || exit 1
    printf '%s' "$DEPLOY_PATH" > public/.laravel-path.php ;;
  scripts/deploy/sync-media.php)
    php "$@" ;;
  scripts/deploy/check.php)
    grep -qx 'APP_KEY=unchanged-test-key' .env
    [[ $# == 2 || ( $# == 3 && $3 == --production ) ]]
    [[ $(cat "$2/.laravel-path.php") == "$PWD" ]] ;;
  artisan)
    case "$2" in
      down) mkdir -p storage/framework; touch storage/framework/down ;;
      migrate) [[ ${FAIL_MIGRATION:-0} != 1 ]] ;;
      backup:database) [[ ${FAIL_DB_BACKUP:-0} != 1 ]]; mkdir -p "${3#--path=}"; touch "${3#--path=}/db-test-pre-deploy.sql.gz" ;;
      up) rm -f storage/framework/down ;;
      config:cache) touch bootstrap/cache/config.php ;;
    esac ;;
  *) exit 1 ;;
esac
BASH
chmod +x "$home/fake-php"

prepare() {
  [[ $base == "$home/ebtest" || $base == "$prod_home" ]] || exit 1
  rm -rf -- "$base" "$home/release"
  : > "$TRACE_FILE"
  mkdir -p "$app/app" "$app/storage/app/public" "$app/storage/framework" "$public/.well-known" "$incoming"
  printf 'old-code' > "$app/app/old.php"
  printf 'old-public' > "$public/old.js"
  printf 'keep-media' > "$app/storage/app/public/photo.jpg"
  printf 'keep-challenge' > "$public/.well-known/token"
  mkdir -p "$public/media"
  printf 'keep-public-media' > "$public/media/existing.jpg"
  printf 'APP_ENV=local\nAPP_KEY=unchanged-test-key\n' > "$app/.env"
  touch "$app/artisan"
  ln -s "$app/storage/app/public" "$public/storage"
  mkdir -p "$home/release"/{app,bootstrap/cache,config,database,lang,resources,routes,scripts/deploy,vendor,public/build}
  cp "$root/scripts/deploy/package.sh" "$root/scripts/deploy/sync-media.php" "$root/scripts/deploy/env-overrides.sh" "$home/release/scripts/deploy/"
  printf '%s' "$revision" > "$home/release/REVISION"
  printf 'new-code' > "$home/release/app/new.php"
  printf 'new-public' > "$home/release/public/index.php"
  printf '%s' "$app" > "$home/release/public/.laravel-path.php"
  printf '{}' > "$home/release/public/build/manifest.json"
  touch "$home/release/artisan" "$home/release/composer.json" "$home/release/composer.lock"
  bash "$home/release/scripts/deploy/package.sh" "$incoming"
}

deploy() {
  bash "$root/scripts/deploy/remote.sh" "$app" "$public" "$revision" "$home/fake-php" >"$home/result.log" 2>&1
}

assert_untouched() {
  [[ $(cat "$app/app/old.php") == old-code ]]
  [[ $(cat "$public/old.js") == old-public ]]
  [[ $(cat "$app/storage/app/public/photo.jpg") == keep-media ]]
  [[ $(cat "$public/media/existing.jpg") == keep-public-media ]]
  [[ ! -f "$app/storage/framework/down" ]]
  ! grep -q 'artisan down' "$TRACE_FILE"
}

assert_private_cleanup() {
  [[ ! -e "$incoming/env.deploy" && ! -e "$incoming/env.overrides" ]]
  [[ -z $(find "$incoming" -maxdepth 1 -name 'preflight.*' -type d -print) ]]
}

prepare
cp "$app/.env" "$home/original.env"
deploy
cmp "$home/original.env" "$app/.env"
[[ $(cat "$app/app/new.php") == new-code && ! -e "$app/app/old.php" ]]
[[ $(cat "$public/index.php") == new-public && ! -e "$public/old.js" ]]
[[ $(cat "$public/storage/photo.jpg") == keep-media ]]
[[ $(cat "$public/.well-known/token") == keep-challenge ]]
[[ $(cat "$public/media/photo.jpg") == keep-media ]]
[[ $(cat "$public/media/existing.jpg") == keep-public-media ]]
[[ $(stat -c %a "$public/media/photo.jpg") == 644 ]]
grep -qF "'$public'" "$app/bootstrap/public-path.php"
[[ ! -f "$app/storage/framework/down" ]]
preflight_line=$(grep -n 'preflight.*scripts/deploy/check.php' "$TRACE_FILE" | head -1 | cut -d: -f1)
down_line=$(grep -n 'artisan down' "$TRACE_FILE" | cut -d: -f1)
[[ $preflight_line -lt $down_line ]]
backup=$(find "$base/.deploy-backups" -mindepth 1 -maxdepth 1 -type d)
(cd "$backup" && sha256sum --check SHA256SUMS)
mkdir -p "$home/restored/app" "$home/restored/public"
tar -xzf "$backup/app.tgz" -C "$home/restored/app"
tar -xzf "$backup/public.tgz" -C "$home/restored/public"
[[ $(cat "$home/restored/app/app/old.php") == old-code ]]
[[ $(cat "$home/restored/public/old.js") == old-public ]]
[[ ! -e "$home/restored/app/.env" && ! -e "$home/restored/app/storage" && ! -e "$home/restored/public/media" ]]
[[ -f "$base/.db-backups/db-test-pre-deploy.sql.gz" ]]
db_backup_line=$(grep -n 'artisan backup:database' "$TRACE_FILE" | cut -d: -f1)
migrate_line=$(grep -n 'artisan migrate' "$TRACE_FILE" | cut -d: -f1)
[[ $down_line -lt $db_backup_line && $db_backup_line -lt $migrate_line ]]
grep 'artisan backup:database' "$TRACE_FILE" | grep -q '/preflight\.'
assert_private_cleanup
echo 'PASS: ordered preflight, deployment, preservation and code snapshot unpacking'

prepare
if FAIL_DB_BACKUP=1 deploy; then exit 1; fi
[[ $(cat "$app/app/old.php") == old-code && ! -e "$app/app/new.php" ]]
[[ ! -f "$app/storage/framework/down" ]]
if grep -q 'artisan migrate' "$TRACE_FILE"; then exit 1; fi
assert_private_cleanup
echo 'PASS: failed database backup stops the release before code replacement and migrations'

prepare
for i in $(seq -w 1 12); do mkdir -p "$base/.deploy-backups/200001${i}T000000Z-old"; done
deploy
[[ $(find "$base/.deploy-backups" -mindepth 1 -maxdepth 1 -type d | wc -l) == 10 ]]
[[ ! -e "$base/.deploy-backups/20000101T000000Z-old" ]]
echo 'PASS: code snapshots are pruned to the newest ten'

prepare
printf 'APP_ENV=production\n' > "$app/.env"
cp "$app/.env" "$incoming/env.deploy"
if deploy; then exit 1; fi
assert_untouched
assert_private_cleanup
echo 'PASS: invalid environment rejected before maintenance'

prepare
if FAIL_CONFIGURE=1 deploy; then exit 1; fi
assert_untouched
assert_private_cleanup
echo 'PASS: path configuration failure cannot be swallowed by the preflight subshell'

prepare
printf 'corrupt' >> "$incoming/app.tgz"
if deploy; then exit 1; fi
assert_untouched
echo 'PASS: checksum mismatch rejected before maintenance'

prepare
printf 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb' > "$home/release/REVISION"
bash "$home/release/scripts/deploy/package.sh" "$incoming"
if deploy; then exit 1; fi
assert_untouched
assert_private_cleanup
echo 'PASS: wrong release revision rejected'

prepare
rm "$public/storage"
mkdir "$public/storage"
printf 'unmigrated' > "$public/storage/photo.jpg"
if deploy; then exit 1; fi
assert_untouched
[[ $(cat "$public/storage/photo.jpg") == unmigrated ]]
echo 'PASS: real public storage is never deleted'

prepare
mv "$app/storage" "$home/shared-storage"
ln -s "$home/shared-storage" "$app/storage"
if deploy; then exit 1; fi
assert_untouched
echo 'PASS: shared runtime storage is refused'

prepare
if flock "$base/.deploy.lock" bash "$root/scripts/deploy/remote.sh" "$app" "$public" "$revision" "$home/fake-php" >"$home/result.log" 2>&1; then exit 1; fi
assert_untouched
echo 'PASS: concurrent deploy is refused'

prepare
if FAIL_MIGRATION=1 deploy; then exit 1; fi
[[ ! -f "$app/storage/framework/down" ]]
[[ $(cat "$app/app/new.php") == new-code && ! -e "$app/app/old.php" ]]
[[ -n $(find "$base/.deploy-backups" -name app.tgz -print) ]]
[[ $(cat "$app/storage/app/public/photo.jpg") == keep-media ]]
assert_private_cleanup
echo 'PASS: failed migration restores service mode and retains the code snapshot'

# Dedicated staging secrets: build validation (values must never be printed).
overrides_tool="$root/scripts/deploy/env-overrides.sh"
APP_URL=' https://ebtest.example.test ' QUEUE_CONNECTION=database SESSION_LIFETIME=480 \
  MAIL_FROM_ADDRESS=noreply@example.test STAGING_MAIL_TO='' \
  bash "$overrides_tool" build "$home/built.overrides" >"$home/build.log" 2>&1
[[ $(cat "$home/built.overrides") == $'APP_URL=https://ebtest.example.test\nQUEUE_CONNECTION=database\nSESSION_LIFETIME=480\nMAIL_FROM_ADDRESS=noreply@example.test' ]]
[[ $(stat -c %a "$home/built.overrides") == 600 ]]
[[ ! -s "$home/build.log" ]]
# shellcheck disable=SC2016 # literal ${...} must be rejected
for bad in $'https://a.test\nAPP_KEY=stolen' 'https://a.test"' "https://a.test'" 'https://a.test/${APP_KEY}' 'https://a.test x' 'javascript:alert(1)'; do
  if APP_URL=$bad bash "$overrides_tool" build "$home/bad.overrides" >"$home/build.log" 2>&1; then exit 1; fi
  [[ ! -e "$home/bad.overrides" ]]
  if grep -qF -- "$bad" "$home/build.log"; then exit 1; fi
  grep -q 'secret APP_URL' "$home/build.log"
done
if SESSION_LIFETIME=abc bash "$overrides_tool" build "$home/bad.overrides" 2>/dev/null; then exit 1; fi
if QUEUE_CONNECTION='database;rm' bash "$overrides_tool" build "$home/bad.overrides" 2>/dev/null; then exit 1; fi
if STAGING_MAIL_TO='a@b.test,c@d.test' bash "$overrides_tool" build "$home/bad.overrides" 2>/dev/null; then exit 1; fi
if MAIL_FROM_ADDRESS='noreply@example.test"' bash "$overrides_tool" build "$home/bad.overrides" 2>/dev/null; then exit 1; fi
echo 'PASS: dedicated secrets are trimmed, validated and never echoed'

# Overrides replace existing keys of the server .env without duplicates.
prepare
printf 'APP_ENV=local\nAPP_KEY=unchanged-test-key\nAPP_URL=http://old.test\nexport QUEUE_CONNECTION=sync\n  SESSION_LIFETIME = 525600\nAPP_URL=http://old-duplicate.test\nMAIL_MAILER=log' > "$app/.env"
cp "$app/.env" "$home/original.env"
printf 'APP_URL=https://ebtest.example.test\nQUEUE_CONNECTION=database\nSESSION_LIFETIME=480\nSTAGING_MAIL_TO=sink@example.test\n' > "$incoming/env.overrides"
deploy
for key in APP_URL QUEUE_CONNECTION SESSION_LIFETIME STAGING_MAIL_TO; do
  [[ $(grep -cE "^[[:space:]]*(export[[:space:]]+)?${key}[[:space:]]*=" "$app/.env") == 1 ]]
done
grep -qx 'APP_URL=https://ebtest.example.test' "$app/.env"
grep -qx 'QUEUE_CONNECTION=database' "$app/.env"
grep -qx 'SESSION_LIFETIME=480' "$app/.env"
grep -qx 'STAGING_MAIL_TO=sink@example.test' "$app/.env"
grep -qx 'APP_KEY=unchanged-test-key' "$app/.env"
grep -qx 'MAIL_MAILER=log' "$app/.env"
[[ $(stat -c %a "$app/.env") == 600 ]]
cmp "$home/original.env" "$(find "$base/.deploy-backups" -name env.previous -print)"
if grep -qF 'ebtest.example.test' "$home/result.log"; then exit 1; fi
grep -q 'Environment overrides applied for: APP_URL QUEUE_CONNECTION SESSION_LIFETIME STAGING_MAIL_TO' "$home/result.log"
assert_private_cleanup
echo 'PASS: dedicated secrets replace server .env keys once, previous .env kept privately'

# Same values again: the server .env is not rewritten.
cp "$app/.env" "$home/merged.env"
prepare
cp "$home/merged.env" "$app/.env"
printf 'APP_URL=https://ebtest.example.test\n' > "$incoming/env.overrides"
deploy
cmp "$home/merged.env" "$app/.env"
[[ -z $(find "$base/.deploy-backups" -name env.previous -print) ]]
echo 'PASS: unchanged overrides leave the server .env alone'

# First install: ENV_DEVELOP (env.deploy) is merged with the dedicated secrets.
prepare
rm "$app/.env" "$app/artisan"
printf 'APP_ENV=local\nAPP_KEY=unchanged-test-key\nSESSION_LIFETIME=525600\n' > "$incoming/env.deploy"
printf 'SESSION_LIFETIME=480\nMAIL_FROM_ADDRESS=noreply@example.test\n' > "$incoming/env.overrides"
deploy
[[ $(cat "$app/.env") == $'APP_ENV=local\nAPP_KEY=unchanged-test-key\nSESSION_LIFETIME=480\nMAIL_FROM_ADDRESS=noreply@example.test' ]]
assert_private_cleanup
echo 'PASS: first install merges ENV_DEVELOP with the dedicated secrets'

# A tampered overrides file is rejected before maintenance.
for tampered in $'APP_URL=https://a.test\nAPP_KEY=stolen\n' $'APP_URL="https://a.test"\n' $'APP_URL=https://a.test\nAPP_URL=https://b.test\n'; do
  prepare
  cp "$app/.env" "$home/original.env"
  printf '%s' "$tampered" > "$incoming/env.overrides"
  if deploy; then exit 1; fi
  assert_untouched
  cmp "$home/original.env" "$app/.env"
  if grep -qF 'a.test' "$home/result.log"; then exit 1; fi
  assert_private_cleanup
done
echo 'PASS: tampered or duplicated overrides are rejected before maintenance'

# Production layout: /home/USER/myapp + /home/USER/public_html (common parent).
base="$prod_home"
app="$base/myapp"
public="$base/public_html"
incoming="$base/.deploy-incoming/$revision"
secret=Prod_Maintenance-Secret_1234567890

prepare_production() {
  prepare
  printf 'keep-php-ini' > "$public/php.ini"
  printf 'keep-user-ini' > "$public/.user.ini"
  mkdir -p "$public/cgi-bin"
  printf 'old-zip' > "$public/public.zip"
  chmod 750 "$public"
}

prepare_production
deploy
[[ $(cat "$app/app/new.php") == new-code && ! -e "$app/app/old.php" ]]
[[ $(cat "$public/php.ini") == keep-php-ini && $(cat "$public/.user.ini") == keep-user-ini && -d "$public/cgi-bin" ]]
[[ ! -e "$public/public.zip" && ! -e "$public/old.js" ]]
[[ $(cat "$public/.well-known/token") == keep-challenge && $(cat "$public/media/photo.jpg") == keep-media ]]
[[ $(stat -c %a "$public") == 750 ]]
[[ ! -f "$app/storage/framework/down" ]]
grep -q 'preflight.*scripts/deploy/check.php .* --production' "$TRACE_FILE"
[[ -n $(find "$base/.deploy-backups" -name app.tgz -print) && -f "$base/.db-backups/db-test-pre-deploy.sql.gz" ]]
assert_private_cleanup
echo 'PASS: production layout deploys, keeps hosting PHP settings and document root mode'

prepare_production
printf '%s\n' "$secret" > "$incoming/maintenance.secret"
KEEP_DOWN=true deploy
[[ $(cat "$app/app/new.php") == new-code ]]
[[ -f "$app/storage/framework/down" ]]
grep -q "^$app|artisan down --render=errors::503 --retry=60 --secret=$secret$" "$TRACE_FILE"
if grep -q 'artisan up' "$TRACE_FILE"; then exit 1; fi
if grep -qF "$secret" "$home/result.log"; then exit 1; fi
[[ ! -e "$incoming/maintenance.secret" ]]
assert_private_cleanup
echo 'PASS: KEEP_DOWN keeps production in maintenance with the secret, never logged'

# A later release while kept down must not open the site before preflight.
printf '%s\n' "$secret" > "$incoming/maintenance.secret"
: > "$TRACE_FILE"
sleep 1 # code snapshot folders are named per second
KEEP_DOWN=true deploy
[[ -f "$app/storage/framework/down" ]]
if grep -q 'artisan up' "$TRACE_FILE"; then exit 1; fi
echo 'PASS: KEEP_DOWN redeploy keeps an existing maintenance state'

prepare_production
if KEEP_DOWN=true deploy; then exit 1; fi
assert_untouched
grep -q 'KEEP_DOWN requires a valid maintenance secret' "$home/result.log"
echo 'PASS: KEEP_DOWN without a secret is rejected before maintenance'

prepare_production
printf '%s\n' "$secret" > "$incoming/maintenance.secret"
if FAIL_MIGRATION=1 KEEP_DOWN=true deploy; then exit 1; fi
[[ -f "$app/storage/framework/down" ]]
if grep -q 'artisan up' "$TRACE_FILE"; then exit 1; fi
if grep -qF "$secret" "$home/result.log"; then exit 1; fi
[[ ! -e "$incoming/maintenance.secret" ]]
echo 'PASS: failed production migration with KEEP_DOWN stays in maintenance'

prepare_production
printf '%s\n' "$secret" > "$incoming/maintenance.secret"
if FAIL_DB_BACKUP=1 KEEP_DOWN=true deploy; then exit 1; fi
[[ $(cat "$app/app/old.php") == old-code && ! -e "$app/app/new.php" ]]
[[ -f "$app/storage/framework/down" ]]
echo 'PASS: KEEP_DOWN failure before replacement keeps the old code in maintenance'

prepare_production
for pair in "$base/myapp|$base/www" "$base/app|$base/public_html" "$base/myapp|$base/myapp" "$base/ebtest/myapp|$base/public_html"; do
  if bash "$root/scripts/deploy/remote.sh" "${pair%%|*}" "${pair#*|}" "$revision" "$home/fake-php" >"$home/result.log" 2>&1; then exit 1; fi
done
assert_untouched
echo 'PASS: other production paths are refused'
