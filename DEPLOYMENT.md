# ebtest deployment

## Current release policy (D14)

For the day-to-day Git and Actions procedure, see the [staging runbook](docs/STAGING-RUNBOOK.md).

The user chose to keep the already working deployment connection and server
configuration. A develop push deploys to https://ebtest.dekor26.hu after the
verify job succeeds. This includes documentation-only pushes. Pushes to
`codex/**` and pull requests targeting `develop` run verification only.
Production is not a deployment target.

There is no STAGING_DEPLOY_ENABLED switch, GitHub staging environment approval,
configuration-audit workflow, or requirement for new staging secrets.

Use the existing repository secrets:

| Setting | Purpose |
| --- | --- |
| SSS_HOST | Existing SSH host (the name is intentional) |
| SSH_USER | Existing deployment user |
| SSH_PORT | Existing SSH port |
| SSH_PASSWORD | Existing SSH password |
| DEPLOY_PATH | /home/dekorhu/ebtest/myapp |
| PUBLIC_PATH | /home/dekorhu/ebtest/public_html |
| ENV_DEVELOP | Existing optional first-install environment fallback |
| APP_URL, QUEUE_CONNECTION, SESSION_LIFETIME, MAIL_FROM_ADDRESS, STAGING_MAIL_TO | Optional dedicated overrides (see below) |

The existing server .env is preserved. ENV_DEVELOP is used only when that file
does not exist. Exception: the five optional dedicated secrets above. When one
is non-empty, scripts/deploy/env-overrides.sh validates it on the runner
(strict per-key format; no newline, quote, $, backslash or space; surrounding
whitespace is trimmed) and remote.sh validates it again. Its key then replaces
the same key in ENV_DEVELOP (first install) or in the existing server .env:
the first definition is replaced in place, later duplicates are removed,
missing keys are appended. The previous server .env is kept privately as
env.previous in that release's .deploy-backups folder (mode 600) and the file
is rewritten only if a value changed. Values are masked and never printed;
the log names the keys only. An invalid value stops the deployment before
maintenance mode. Empty secrets change nothing. No other environment value,
application key, cookie or database credential is changed by a release. DEPLOY_PHP_BIN is optional;
the default is php, as in the previously successful deployment.

SSH uses the established password connection with StrictHostKeyChecking=no and
UserKnownHostsFile=/dev/null. This does NOT authenticate the server host key;
pinned host-key verification is deferred by D14, not marked as implemented.

The additional Basic-auth/mail-sink guards remain tested but inactive:
config/staging.php sets enabled=false. APP_ENV=staging alone does not activate
them. The existing application login and authorization are unchanged.
The .env.staging.example and check.php --staging describe a deferred stricter
configuration, not a current release prerequisite. Do not turn these guards
back on or require their secrets without a new user decision.

## Layout and retained checks

The document root remains /home/dekorhu/ebtest/public_html. Its generated
.laravel-path.php points to /home/dekorhu/ebtest/myapp, so HTTP and Artisan use
the same application. Local development keeps the ordinary public/ layout.

Verification installs dev dependencies from the lockfile, uses isolated SQLite
tests, builds frontend assets, and runs Bash/ShellCheck plus nine Linux
filesystem deployment scenarios. Release packaging separately installs no-dev
dependencies and reuses frontend assets from the same commit.

package.sh uses a runtime allowlist. ZIP references, local inspection files,
.env files, tests, documentation, session/cache data and uploads are not shipped.
Archives have SHA256 checksums and a REVISION matching the Git commit.

remote.sh retains checks that need no new credentials:
- App/public must be distinct siblings under /home/USER/ebtest.
- Refuse symlinked runtime paths and concurrent deployments.
- Validate archive checksums and REVISION before downtime.
- Boot a temporary candidate with a private copy of the actual existing .env.
- Validate the application key, public binding, routes, views and writable paths.
- Snapshot old code before replacement; preserve .env, uploads and .well-known.
- Recover a stale maintenance marker left by an interrupted deploy before
  running the new preflight.
- Refuse to delete a real public/storage directory; existing symlinks are supported.
- Public uploads (product images, banners) live in PUBLIC_PATH/media, so Apache
  serves them as static files. The deploy writes bootstrap/public-path.php, which
  points the Laravel `public` disk there, and copies any file that still exists
  only in storage/app/public into PUBLIC_PATH/media (never overwrites, never
  deletes the source). PUBLIC_PATH/media is excluded from the package, the
  public cleanup and the code snapshot. Back it up together with the database.
  The /media/{path} Laravel route remains as a fallback for local development.
- Use prerendered maintenance, run migrations and rebuild config/view caches.
- If a failure occurs after maintenance starts, clear the maintenance marker and
  bring the current release back online so a failed staging deploy does not
  leave the site at 503. The backup remains available for manual diagnosis and
  restoration.
- Emit phase markers during remote deployment so a failed SSH run identifies
  the last completed phase without exposing environment values.
- After the release is live, signal the existing supervised queue worker to
  restart when supported; a sync queue or unavailable cache must not turn a
  successful release into a maintenance-mode outage. This does not create a
  worker or change server settings.

No APP_ENV=staging, Basic credentials, email sink, new cookie settings or sync
queue are required by the current preflight. A missing/invalid APP_KEY still
fails; never rotate an existing application's key blindly. The old
ensure-app-key.php helper is retained for an explicitly approved initial setup.

The HTTP smoke test checks /, /contact and /login for HTTP 200, as in successful
release 936fd9e. It does not require Basic credentials, noindex or release headers.
The deployment validates the packaged REVISION on the server; HTTP success alone
does not prove a specific application SHA or a logged-in partner/admin workflow.

## Verification

Local Windows backend tests:

    php -d extension=pdo_sqlite vendor/phpunit/phpunit/phpunit

Run npm run build for frontend changes. CI uses PHP 8.2.31.
The Linux deployment test runs as sudo bash tests/Deployment/remote.sh on an
isolated runner. Its nine filesystem scenarios simulate PHP/Artisan, not a real
database. SQLite tests do not prove MySQL migration compatibility.

## Backups (IG-006)

- Before migrations, after maintenance mode starts, the release runs the
  candidate's `artisan backup:database --label=pre-deploy` into
  `/home/USER/ebtest/.db-backups` (newest 10 kept). A failed dump stops the
  release before code replacement; the site returns to live mode.
- The scheduler writes a daily database dump (02:30) and a weekly archive of
  `storage/app` (Sunday 03:00) to `storage/backups` (BACKUP_PATH,
  BACKUP_KEEP_DATABASE=14, BACKUP_KEEP_FILES=4, BACKUP_ENABLED). These stay on
  the same server: copy them off the host regularly.
- Restore: `gunzip -c db-....sql.gz | mysql DBNAME` with the site in maintenance
  mode; uploads: `tar -xzf files-....tar.gz -C storage/app`, then rerun the media
  sync from the deploy script.
- Code snapshots in `.deploy-backups` are pruned to the newest 10.
- Optional `SSH_KNOWN_HOSTS` secret (`ssh-keyscan -p PORT HOST`, verified by
  hand) pins the server host key; without it the workflow warns.

## Recovery and remaining work

Code snapshots are in /home/USER/ebtest/.deploy-backups/TIMESTAMP-SHA, with
checksums. They exclude .env, database data, uploaded media and runtime storage.
They are not a database/media backup (see Backups); the newest 10 are kept.

After a failure, stop further deploys and inspect the private preflight.log or
application log. Do not print credentials, environment files or customer data.
Preflight failure leaves the current code untouched. After maintenance starts,
the failure handler attempts to bring the current release online and clears the
maintenance marker. Inspect the active code and schema before retrying migrations.

For a manual restore, acquire the same .deploy.lock and verify the chosen
snapshot's checksums and compatibility with the current database schema.
Restore the matching app/public code while preserving .env, storage, media and
.well-known. Recreate the storage symlink and public binding, clear stale caches,
rebuild config/views, validate the application, then bring it up and repeat HTTP
and authenticated checks. Do not blindly run migrate:rollback.

Actual DB/media restore drills, environment isolation, anonymized data,
server-level media protection, pinned host keys and partner/admin smoke tests
remain separately recorded work. D14 defers new infrastructure prerequisites;
it does not establish that these checks passed. Do not claim otherwise.

For HTTP 500, inspect /home/dekorhu/ebtest/myapp/storage/logs/laravel.log or the
daily Laravel log, then the cPanel PHP error log and document root. Keep debug
output off on public pages; review logs privately before sharing any excerpt.

## Naplók hibakereséshez

- `storage/logs/laravel-YYYY-MM-DD.log`: hibák teljes stack trace-szel, minden sorban `request_id`, `method`, `path`, belépett felhasználónál `user_id`. A böngésző a válasz `X-Request-Id` fejlécében kapja ugyanezt az azonosítót, így egy hibás oldal naplósora visszakereshető.
- Ugyanitt: `Order placed.` (rendelés, tételszám, összeg), `Mail sent.` és staging alatt `Staging mail redirected.` / `Staging mail dropped` (maszkolt címzettel), `Order notification failed.`, `Queued job failed.`, `Login failed.` / `Login refused` (maszkolt email, IP), valamint `Audit event recorded.` minden admin módosításnál.
- `storage/logs/performance-YYYY-MM-DD.log`: lassú kérések (`LOG_SLOW_REQUEST_MS`, alapból 1500), lassú lekérdezések SQL-szövege paraméterek nélkül (`LOG_SLOW_QUERY_MS`, alapból 300) és sok lekérdezést futtató kérések (`LOG_QUERY_COUNT_WARNING`, alapból 120).
- A naplóba jelszó, token, kérésadat és teljes email-cím nem kerül. Megőrzés: `LOG_DAILY_DAYS` (alapból 14 nap).
