# PHASE 13 — Fixes

No production server was touched and nothing was deployed.

---

## 1. P1-07 — `deploy/deploy.sh`

```bash
# before — failure swallowed, deploy reported success
php artisan storage:link || true

# after — a failed symlink aborts the deploy (set -euo pipefail is active)
php artisan storage:link
```

---

## 2. P1-08 — `app/Console/Commands/HostingerDeployCommand.php`

```php
// before — Artisan::call returns an exit code, so catch never fired and
// the command printed the success banner regardless
try {
    Artisan::call('storage:link');
} catch (\Throwable $e) {
    $this->warn('...');
}

// after
$exit = Artisan::call('storage:link');

if ($exit !== 0 || ! file_exists($publicLink)) {
    $this->error('Public storage symlink creation failed: '.trim(Artisan::output()));
    return self::FAILURE;
}
```

---

## 3. Files changed

| File | Change |
|---|---|
| `deploy/deploy.sh` | P1-07 |
| `app/Console/Commands/HostingerDeployCommand.php` | P1-08 |

No Dockerfile, compose, nginx, supervisor, backup or env file was modified.

---

## 4. Documented gaps (not fixed here)

- **P3-24** ClamAV not integrated (needs a service + scanning hook).
- **P3-25** `php-fpm` runs as root in `supervisor.conf`.
- No deployment, no DNS/TLS issuance, no production DB change (no approval).