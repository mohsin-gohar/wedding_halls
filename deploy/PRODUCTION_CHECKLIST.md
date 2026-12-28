# Riwaj Grand Production Go-Live Checklist

Use this checklist for every production release. It complements
[`DEPLOYMENT.md`](DEPLOYMENT.md) and [`SCALING.md`](SCALING.md); it is deliberately
short enough to copy into a release ticket.

---

## 1. Pre-flight (run locally / CI)

- [ ] GitHub Actions passes on the exact release commit, including Docker
      Compose validation, Caddy/Nginx config validation, image build, MySQL
      tests, and Playwright browser QA.
- [ ] `php artisan test` passes.
- [ ] `vendor/bin/pint --test` passes (or `vendor/bin/pint` has been committed).
- [ ] `npm ci && npm run build` completes without errors.
- [ ] `php artisan route:list --except-vendor` has no unexpected public routes.
- [ ] No secrets, `.env`, SQL dumps, or `storage/logs/*.log` are committed.
- [ ] Changelog / release notes list migrations, env changes, and rollback notes.

## 2. Server and PHP runtime

- [ ] A supported PHP release (prefer PHP 8.4 for a new host) with `bcmath ctype curl dom fileinfo json mbstring openssl pcre pdo tokenizer xml redis`.
- [ ] Composer 2.x, supported Node LTS (prefer Node 24 for the asset build), Nginx, and Redis 7+. Rehearse MySQL 8.4 LTS on isolated staging before changing an existing database; see the [runtime gate](../docs/RELEASE_VERIFICATION.md#production-runtime-gate).
- [ ] `storage/` and `bootstrap/cache/` are writable by the web user (`www-data`).
- [ ] `php artisan storage:link` has been run **if** `FILESYSTEM_DISK=public` on a conventional shared/Nginx webroot. The Docker VPS stack serves the dedicated public-media volume through an explicit Nginx alias and does not depend on a symlink.
      With S3/R2 the link is not required, but the bucket policy must allow the
      public/CDN reads used by hall galleries.
- [ ] Supervisor queue worker and cron scheduler are installed (see §5–6 of
      `DEPLOYMENT.md`).
- [ ] Nginx client body size, timeouts, and TLS settings match
      `deploy/nginx-riwaj-grand.conf`.
- [ ] Trusted proxies are configured if TLS terminates at Cloudflare, a load
      balancer, or another reverse proxy; `FORCE_HTTPS=true` only when
      `Request::secure()` can be trusted.

## 3. Environment and secrets

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`.
- [ ] `APP_KEY` generated **once** and backed up in the secret manager.
- [ ] Database, Redis, S3, mail, and WhatsApp credentials are real production
      values (no `CHANGE_ME`, no sandbox tokens).
- [ ] `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, and
      `SESSION_DOMAIN` matches the production host.
- [ ] `CACHE_STORE`, `QUEUE_CONNECTION`, and `BOOKING_LOCK_STORE` are **not**
      `array`/`sync` in production. The dashboard cache, rate limiters and
      booking reservation locks depend on a shared store.
- [ ] `LOG_CHANNEL=daily` (or a centralized driver) and `LOG_LEVEL=warning`.
- [ ] `WHATSAPP_APP_SECRET` and `WHATSAPP_VERIFY_TOKEN` are set before enabling
      the webhook.
- [ ] `SECURITY_HEADERS_CSP=true` unless Nginx/CDN is already injecting an
      equivalent policy.

## 4. Database and files

- [ ] Take encrypted off-site database **and uploaded-file** backups before
      running migrations; verify archive checksums.
- [ ] Complete a restore drill into an isolated staging database and restore
      the corresponding public/private storage archive into a separate staging
      directory; verify critical tenant, booking, payment and file relationships.
- [ ] `php artisan migrate --force` completes; no pending migrations remain.
- [ ] `php artisan rbac:catalog` succeeds on the target after migrations. If canonical roles or permissions are missing, verify an encrypted backup and run `php artisan rbac:catalog --apply`, then repeat the read-only check. This creates only absent canonical catalog entries and never attaches roles to existing users. Existing grant discrepancies require a separate audit; do not run broad demo seeders in production.
- [ ] Seed/reference data (subscription plans, platform settings) exists.
- [ ] Object storage bucket exists, has the expected region, and lifecycle/
      versioning rules are intentional.
- [ ] Livewire temporary upload storage is the private local disk, independent
      of the public gallery disk. On isolated staging, test voice Cancel (no
      upload), scanner rejection (visible error, no retained voice or row;
      temporary media and metadata removed), and verified Send (private file,
      scoped playback, denied unrelated viewer). Never test with real recordings.
- [ ] Webserver config denies direct legacy `/storage/hall-voice-messages/`
      URLs, while legitimate public gallery assets remain accessible. Verify
      Apache/LiteSpeed or Nginx and any CDN using a disposable synthetic file;
      do not request existing recordings. Hold historical media unavailable
      until an authorized inventory, scan, and restore/migration review.
- [ ] Verify an authenticated database archive with its checksum and row-count
      manifest. For `backup:restore-test`, provision a **fresh empty** MySQL 8
      or MariaDB 12.3 (Hostinger 12.3.4) database and a dedicated account with
      grants only on that database. Match the source engine/version. Do not
      infer cross-engine recovery capability from a same-engine drill.
      The guard refuses privileges inherited from mandatory MySQL roles or
      MariaDB PUBLIC, unknown engine capabilities and broad or wildcard grants.
      On the isolated operator runner supply `RIWAJ_DR_DB_HOST`,
      `RIWAJ_DR_DB_PORT`, `RIWAJ_DR_DB_DATABASE` (name ending `_dr_test`),
      `RIWAJ_DR_DB_USERNAME`, and `RIWAJ_DR_DB_PASSWORD` securely. Never reuse
      the source application's account or grant rights on other databases.
      Escape underscores in MySQL database-level grants unless the server
      treats them literally. Run `php artisan backup:restore-test --file=/secure/path/backup.sql.enc --force-dr-test-db`.
      Confirm `RESTORE VERIFIED`; never rerun on a populated target. Legacy
      unauthenticated encrypted archives need a separately reviewed recovery.
      Set and escrow a separate stable `BACKUP_ENCRYPTION_KEY` outside the
      hosting account; configure that same key on the isolated restore runner.
      Rebuild Laravel's configuration cache after changing backup settings.
      Existing archives encrypted using the application key still require that
      original key; retain it securely until those archives expire.
      The CI probe uses a committed synthetic row, cached configuration with
      a dedicated environment-file-only key, independent application keys
      and PHP `exec` disabled; it also rejects a wrong backup key.
      This does not prove a production or uploaded-file restore.

## 5. Cache, queue, and scheduler

- [ ] `php artisan optimize:clear` then `php artisan optimize` (config, routes,
      views, events).
- [ ] `php artisan queue:restart` so workers load the new code.
- [ ] Queue worker logs show successful jobs after deploy.
- [ ] `php artisan schedule:list` shows `subscriptions:check-expiry` and any
      other expected tasks.
- [ ] Cron entry is present for the deploy user:
      `* * * * * cd /var/www/riwaj-grand && php artisan schedule:run >> /dev/null 2>&1`.
- [ ] Redis eviction policy is appropriate for cache + sessions + queues
      (do not use `allkeys-lru` for a queue-bearing Redis without review).

## 6. Security verification

- [ ] `https://<host>/.env` returns 403/404, never file contents.
- [ ] `https://<host>/up` returns 200 and leaks no debug information.
- [ ] `https://<host>/ready` returns 200 only when MySQL, the configured
      atomic cache-lock store, and private filesystem are usable.
- [ ] Response headers include `Strict-Transport-Security`,
      `X-Content-Type-Options`, `X-Frame-Options`/`frame-ancestors`, and CSP.
- [ ] `/admin` returns **403** for non-super-admin accounts (not a redirect that
      confirms the route).
- [ ] Login throttling works (5 failed attempts per email/IP per minute).
- [ ] Public page throttles are active (`public-pages`, `public-availability`)
      and contact/RSVP actions have per-component limits.
- [ ] The Super Admin account uses a unique password and MFA at the edge/
      identity provider where available.
- [ ] Only `ROLE_SUPER_ADMIN` can reach the platform console; tenant staff
      cannot cross tenant boundaries (spot-check a tenant URL with another
      tenant's account).
- [ ] A GET request to `/logout` returns 405; the POST form still signs out.
- [ ] Newly created API tokens are read-only and expire in ~90 days unless
      wildcard access was explicitly requested.

## 7. Smoke tests (production URL)

- [ ] Home, `/venues`, a hall showcase, `/gallery`, `/packages`, `/services`,
      `/about`, `/contact`, `/faqs`, and `/check-availability` return 200.
- [ ] Public calendar shows the current year through current year + 5 and
      refuses past dates / past months.
- [ ] A test availability lookup returns correct booked/available shifts.
- [ ] Contact form and RSVP forms submit successfully and are rate-limited.
- [ ] Super Admin can log in, open every console tab, and see cached counters.
- [ ] A privileged action (e.g. suspend a test user or create a task) writes an
      audit entry and the counters refresh.
- [ ] Queue-backed mail/WhatsApp notifications are delivered or logged as
      configured.
- [ ] PDF/document downloads work from the configured filesystem disk.
- [ ] A cash service payment submission stays `PENDING` until staff verify it,
      and verification never pushes `paid_amount` above the booking total.

## 8. Observability and rollback

- [ ] Uptime monitor points at `/up`, `/ready`, and the public home page.
- [ ] Alert delivery is configured and a test alert is received.
- [ ] Error tracking (Sentry or equivalent) receives a test event if an error
      tracking provider has been provisioned; do not mark it complete based on
      daily log files alone.
- [ ] Alerts exist for 5xx rate, queue backlog, failed jobs, disk usage, and
      database/Redis availability.
- [ ] Log rotation is configured and logs are shipped off-box.
- [ ] Rollback plan is written: previous release tag, `php artisan down`
      behaviour, migration rollback (or forward-fix) decision, and cache clear.
- [ ] On-call owner and escalation channel are recorded in the release ticket.

---

### Fast rollback

```bash
php artisan down --retry=60
git checkout <previous-release-tag>
composer install --no-dev --optimize-autoloader
php artisan optimize:clear
php artisan migrate --force        # only if the release is forward-compatible
php artisan optimize
php artisan queue:restart
php artisan up
```

If a migration is destructive or irreversible, restore the pre-deploy backup
instead of rolling back blindly.


## Hosting-model note

Hostinger Shared/Cloud without persistent workers uses database cache/locks,
database sessions, database queues, and cron-driven scheduler/queue workers.
The Docker/Caddy/Redis/Uptime Kuma stack is for a VPS only. Follow
[PRODUCTION_OPERATIONS.md](PRODUCTION_OPERATIONS.md) rather than mixing the two
deployment models.
