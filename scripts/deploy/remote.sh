#!/usr/bin/env bash
set -euo pipefail
umask 077

app=${1:?Application path required}
public=${2:?Public path required}
revision=${3:?Release revision required}
php_bin=${4:-php}
[[ $revision =~ ^[a-f0-9]{40}$ ]] || exit 1
[[ $php_bin =~ ^[a-zA-Z0-9_./-]+$ ]] || exit 1
# KEEP_DOWN=true leaves the site in maintenance mode after a successful release
# (production first release); the bypass secret arrives as a private file.
keep_down=${KEEP_DOWN:-false}
[[ $keep_down == true || $keep_down == false ]] || { echo 'KEEP_DOWN must be true or false.' >&2; exit 1; }

# Two accepted layouts: staging (/home/USER/ebtest/X siblings) and the existing
# production account (/home/USER/myapp with /home/USER/public_html).
staging_path='^/home/[a-zA-Z0-9_-]+/ebtest/[a-zA-Z0-9_-]+$'
if [[ $app =~ $staging_path && $public =~ $staging_path ]]; then
  layout=staging
elif [[ $app =~ ^/home/[a-zA-Z0-9_-]+/myapp$ && $public == "$(dirname "$app")/public_html" ]]; then
  layout=production
else
  echo 'Deployment paths must be sibling directories inside /home/USER/ebtest, or /home/USER/myapp with /home/USER/public_html.' >&2; exit 1
fi
for path in "$app" "$public"; do
  [[ $(realpath -m "$path") == "$path" ]] || { echo 'Symlinked deployment path refused.' >&2; exit 1; }
done
[[ $app != "$public" && $(dirname "$app") == "$(dirname "$public")" ]] || exit 1
base=$(dirname "$app")
incoming="$base/.deploy-incoming/$revision"
for path in "$incoming" "$base/.deploy-backups" "$app/storage" "$app/storage/app/public" "$app/storage/framework" "$app/storage/logs" "$public/media"; do
  [[ $(realpath -m "$path") == "$path" ]] || { echo 'Symlinked runtime or release path refused.' >&2; exit 1; }
done
[[ ! -L "$base/.deploy.lock" ]] || exit 1
mkdir -p "$app" "$public" "$base/.deploy-backups"
exec 9>"$base/.deploy.lock"
flock -n 9 || { echo 'Another deployment is active.' >&2; exit 1; }
cd "$incoming"
maintenance_secret=''
if [[ $keep_down == true ]]; then
  maintenance_secret=$(cat "$incoming/maintenance.secret" 2>/dev/null || true)
  rm -f -- "$incoming/maintenance.secret"
  [[ $maintenance_secret =~ ^[A-Za-z0-9_-]{16,128}$ ]] || { echo 'KEEP_DOWN requires a valid maintenance secret (not printed).' >&2; exit 1; }
fi
# The bypass secret must never reach the log: Artisan prints it, so stdout is dropped.
enter_kept_maintenance() {
  (cd "$app" && "$php_bin" artisan down --render=errors::503 --retry=60 --secret="$maintenance_secret") >/dev/null
}
candidate=''
backup='not-created'
maintenance_started=false
replacement_started=false
cleanup() {
  code=$?
  trap - EXIT
  rm -f -- "$incoming/env.deploy" "$incoming/env.overrides" "$incoming/maintenance.secret"
  if [[ -n $candidate && $candidate == "$incoming"/preflight.* ]]; then
    rm -rf -- "$candidate"
  fi
  if [[ $code -ne 0 ]]; then
    echo "Deployment failed; backup: $backup" >&2
    if $maintenance_started && [[ $keep_down == true ]]; then
      echo 'Deployment failed after maintenance; KEEP_DOWN keeps the site in maintenance mode for diagnosis.' >&2
      if [[ -f "$app/artisan" ]]; then
        enter_kept_maintenance || true
      fi
      test -f "$app/storage/framework/down" || echo 'WARNING: maintenance marker missing; check the site immediately.' >&2
    elif $maintenance_started; then
      echo 'Deployment failed after maintenance; restoring service mode for the current release.' >&2
      if [[ -f "$app/artisan" ]]; then
        (cd "$app" && "$php_bin" artisan up) || true
      fi
      rm -f -- "$app/storage/framework/down"
      echo 'Maintenance marker cleared; the current release is available for diagnosis.' >&2
    elif $replacement_started; then
      echo 'Initial installation is incomplete; inspect before retrying.' >&2
    else
      echo 'Stopped before live code replacement.' >&2
    fi
  fi
  exit "$code"
}
trap cleanup EXIT
sha256sum --check SHA256SUMS
tar -tzf app.tgz >/dev/null
tar -tzf public.tgz >/dev/null
echo 'Release archives validated.'
[[ ! -e "$public/storage" || -L "$public/storage" ]] || {
  echo 'public/storage is a real directory; migrate uploads before deployment.' >&2; exit 1;
}
if [[ $keep_down == true && -f "$app/storage/framework/down" ]]; then
  # A kept-down site (e.g. a fix release before opening) must not open here.
  echo 'Existing maintenance state kept (KEEP_DOWN).'
elif [[ -f "$app/storage/framework/down" ]]; then
  echo 'Stale maintenance state detected; restoring the current release before preflight.'
  if [[ -f "$app/artisan" ]]; then
    (cd "$app" && "$php_bin" artisan up) || rm -f -- "$app/storage/framework/down"
  else
    rm -f -- "$app/storage/framework/down"
  fi
fi
if [[ $keep_down != true ]]; then
  test ! -f "$app/storage/framework/down" || { echo 'Existing maintenance state; inspect before deploying.' >&2; exit 1; }
  echo 'Existing maintenance state cleared.'
fi

# Boot the candidate with a private copy of the actual environment before downtime.
environment="$app/.env"
if [[ ! -f "$environment" ]]; then environment="$incoming/env.deploy"; fi
test -r "$environment" || { echo 'Missing staging environment.' >&2; exit 1; }
candidate=$(mktemp -d "$incoming/preflight.XXXXXX")
tar -C "$candidate" -xzf app.tgz
[[ $(cat "$candidate/REVISION") == "$revision" ]] || { echo 'Archive revision does not match requested release.' >&2; exit 1; }
mkdir -p "$candidate/public" "$candidate"/storage/{app/public,framework/{cache,sessions,testing,views},logs} "$candidate/bootstrap/cache"
tar -C "$candidate/public" -xzf public.tgz
install -m 600 "$environment" "$candidate/.env"
# Dedicated staging secrets (APP_URL, QUEUE_CONNECTION, ...) replace the same
# keys of the environment; values are validated again and never printed.
if [[ -f "$incoming/env.overrides" ]]; then
  bash "$candidate/scripts/deploy/env-overrides.sh" apply "$environment" "$incoming/env.overrides" "$candidate/.env" || {
    echo 'Environment overrides rejected. Live code was not changed.' >&2; exit 1;
  }
fi
if ! (
  cd "$candidate" || exit 1
  DEPLOY_PATH="$candidate" PUBLIC_PATH="$candidate/public" "$php_bin" scripts/deploy/configure-path.php || exit 1
  if [[ $layout == production ]]; then
    "$php_bin" scripts/deploy/check.php "$candidate/public" --production
  else
    "$php_bin" scripts/deploy/check.php "$candidate/public"
  fi
) >"$incoming/preflight.log" 2>&1; then
  echo 'Candidate validation failed; inspect the private preflight.log. Live code was not changed.' >&2
  exit 1
fi
echo 'Candidate environment and application validated before maintenance.'

backup="$base/.deploy-backups/$(date -u +%Y%m%dT%H%M%SZ)-$revision"
mkdir "$backup"
echo 'Creating the previous-release backup.'
# These are code snapshots. The database dump follows in .db-backups; uploads
# are archived weekly by the scheduler (backup:files).
tar -C "$app" -czf "$backup/app.tgz" --exclude='./.env*' --exclude='./storage' --exclude='./bootstrap/cache/*.php' .
tar -C "$public" -czf "$backup/public.tgz" --exclude='./storage' --exclude='./media' --exclude='./.well-known' .
(cd "$backup" && sha256sum app.tgz public.tgz > SHA256SUMS)
# Keep the newest code snapshots only; shared hosting quota is limited.
# No process substitution: CageFS hosts have no /dev/fd.
old_backups=$(find "$base/.deploy-backups" -mindepth 1 -maxdepth 1 -type d -name '20*' | sort | head -n -10)
while IFS= read -r old_backup; do
  if [[ -n $old_backup && $old_backup == "$base/.deploy-backups/"20* ]]; then rm -rf -- "$old_backup"; fi
done <<< "$old_backups"

if [[ ! -f "$app/.env" ]]; then
  install -m 600 "$candidate/.env" "$app/.env"
fi
if [[ -f "$app/artisan" ]]; then
  echo 'Entering maintenance mode.'
  (cd "$app" && "$php_bin" artisan down --render=errors::503 --retry=60)
  maintenance_started=true
  # Database dump before any migration; a failed dump stops the release while
  # the current code is still in place. The candidate carries the new command
  # and a copy of the live environment.
  echo 'Creating the pre-deploy database backup.'
  mkdir -p "$base/.db-backups"
  (cd "$candidate" && "$php_bin" artisan backup:database --path="$base/.db-backups" --keep=10 --label=pre-deploy)
fi

# Remove stale runtime code, but never environment, uploads or runtime storage.
replacement_started=true
if ! cmp -s "$candidate/.env" "$app/.env"; then
  # Only the validated overrides differ; keep the previous file privately.
  install -m 600 "$app/.env" "$backup/env.previous"
  install -m 600 "$candidate/.env" "$app/.env"
  echo 'Server environment updated from the dedicated staging secrets; previous copy kept in the code backup.'
fi
echo 'Replacing application and public files.'
for entry in app bootstrap config database lang resources routes scripts/deploy vendor artisan composer.json composer.lock REVISION; do
  rm -rf -- "${app:?}/$entry"
done
tar -C "$app" -xzf app.tgz
mkdir -p "$app"/storage/{app/public,framework/{cache,sessions,testing,views},logs} "$app/bootstrap/cache"
rm -f "$app/bootstrap/cache/config.php" "$app"/bootstrap/cache/routes-*.php "$app/bootstrap/cache/events.php"
# Public uploads live in PUBLIC_PATH/media so Apache serves them without PHP.
printf "<?php\nreturn '%s';\n" "$public" > "$app/bootstrap/public-path.php"

# Validated, fixed path; preserve uploads, certificate challenge files and the
# hosting panel's PHP settings.
public_mode=$(stat -c %a "$public")
find "$public" -mindepth 1 -maxdepth 1 ! -name storage ! -name media ! -name .well-known ! -name index.php ! -name .htaccess ! -name .laravel-path.php ! -name php.ini ! -name .user.ini ! -name cgi-bin -exec rm -rf -- {} +
tar -C "$public" -xzf public.tgz
# Production: the release .htaccess replaces the cPanel MultiPHP handler block,
# so write it again for the PHP version the deployment itself runs with.
if [[ $layout == production && $php_bin =~ ^/opt/cpanel/ea-php([0-9]{2})/root/usr/bin/php$ ]] && ! grep -q 'cPanel-generated handler' "$public/.htaccess"; then
  php_package="ea-php${BASH_REMATCH[1]}"
  printf '\n# php -- BEGIN cPanel-generated handler, do not edit\n# Set the "%s" package as the default "PHP" programming language.\n<IfModule mime_module>\n  AddHandler application/x-httpd-%s .php .php8 .phtml\n</IfModule>\n# php -- END cPanel-generated handler, do not edit\n' "$php_package" "$php_package" >> "$public/.htaccess"
  echo "PHP handler set to $php_package for the public directory."
fi
(cd "$app" && "$php_bin" scripts/deploy/sync-media.php "$app/storage/app/public" "$public/media")
find "$public" -type d -exec chmod 755 {} +
find "$public" -type f -exec chmod 644 {} +
if [[ $layout == production ]]; then
  chmod "$public_mode" "$public"
else
  chmod 755 "$public"
fi
ln -sfn "$app/storage/app/public" "$public/storage"
cd "$app"
echo 'Running post-deploy validation and migrations.'
"$php_bin" scripts/deploy/check.php "$public"
"$php_bin" artisan optimize:clear
"$php_bin" artisan migrate --force
echo 'Rebuilding application caches.'
"$php_bin" artisan config:cache
"$php_bin" artisan view:cache
if [[ $keep_down == true ]]; then
  echo 'KEEP_DOWN: the site stays in maintenance mode; open it with php artisan up after the checks.'
  enter_kept_maintenance
else
  echo 'Restoring live mode.'
  "$php_bin" artisan up
fi
# Ask an existing supervised worker to reload the deployed code. A server using
# sync queues or another cache backend must not turn a successful release into
# a maintenance-mode outage.
"$php_bin" artisan queue:restart || echo 'Queue restart signal skipped; existing worker configuration unchanged.'
echo "Release $revision installed. Code backup: $backup"
