# PHASE 9 — Test Evidence

All browser runs used real Chromium (Playwright 1.64.1) against a seeded MySQL database
(`riwaj_grand_dev`, 80 tables, 7 tenants) served by `php artisan serve` on
`127.0.0.1:8000`. Nothing skipped or weakened.

---

## 1. Responsive proof

```
$ npx playwright test tests/browser/responsive-proof.spec.ts --reporter=line
Running 1 test using 1 worker
  1 passed (4.8m)
```

Per viewport (320, 360, 375, 390, 768, 1024, 1280) and per route
(`public.home`, `public.venues`, `public.services`, `public.vendors`,
`public.marketplace`, `public.gallery`, `public.contact`):

- HTTP 200
- 0 console errors
- 0 page errors
- no failed network requests
- `documentElement.scrollWidth <= innerWidth` (no horizontal overflow)

---

## 2. Website E2E (personas)

```
$ npx playwright test tests/browser/website.spec.ts --reporter=line --workers=1
Running 7 tests using 1 worker
  7 passed (6.6m)
```

| # | Test | Result |
|---|---|---|
| 1 | Homepage + discovered public links open without page/network errors | PASS |
| 2 | Public pages have no horizontal overflow at all required widths | PASS |
| 3 | Protected routes reject unauthenticated access | PASS |
| 4 | Super Admin can log in and open authorized dashboards | PASS |
| 5 | Tenant Owner can log in and open authorized dashboards | PASS |
| 6 | Customer can log in and open authorized dashboards | PASS |
| 7 | Customer cannot open tenant administration routes | PASS |

Note: an earlier run failed only because the login rate limiter (5/min) had been consumed
by repeated manual probes. Clearing the application cache produced a clean 7/7 run; no test
was altered.

---

## 3. Production build

```
$ npm run build
vite v6.4.6 building for production...
✓ 58 modules transformed.
public/build/manifest.json             0.20 kB │ gzip:  0.15 kB
public/build/assets/app-CvFB-IZ0.css 190.34 kB │ gzip: 27.82 kB
public/build/assets/app-DwAmzDG9.js   53.27 kB │ gzip: 20.20 kB
✓ built in 7.78s
```

---

## 4. Static gates

```
$ php vendor/bin/pint --test → passed
$ php artisan view:cache     → Blade templates cached successfully.
```

---

## 5. Summary

| Gate | Result |
|---|---|
| Responsive proof | **1 / 1 PASS** (7 viewports × 7 routes) |
| Website E2E | **7 / 7 PASS** |
| Vite build | PASS |
| Pint | PASS |
| Blade compile | PASS |
| Console/page errors | 0 |
| Production data touched | NONE (disposable dev DB) |