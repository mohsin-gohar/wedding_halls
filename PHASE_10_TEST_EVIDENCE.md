# PHASE 10 — Test Evidence

Environment: PHP 8.2.12, seeded MySQL (`riwaj_grand_dev`), `php artisan serve` on
`127.0.0.1:8000`, Chromium via Playwright 1.64.1.

---

## 1. Service worker

```
$ node --check public/sw.js
(no output, exit 0)

$ php probe
SW_NEW=yes   (contains "riwaj-grand-pwa-v2")
SW_OLD=no    (no "eventhub" reference)
```

---

## 2. SEO endpoints

```
$ php probe
HOME=125392  LDJSON=yes  ORG=yes
ROBOTS=yes   (contains "Sitemap:")

robots.txt → HTTP 200
  User-agent: *
  Allow: /
  Disallow: /admin, /dashboard, /vendor/*, /customer/dashboard, /documents/
  Sitemap: http://127.0.0.1:8000/sitemap.xml

sitemap.xml → HTTP 200, 6354 bytes, first <loc> = http://127.0.0.1:8000
```

---

## 3. Responsive browser proof (after Phase 10 changes)

```
$ npx playwright test tests/browser/responsive-proof.spec.ts --reporter=line
Running 1 test using 1 worker
  1 passed (5.1m)
```

7 viewports (320–1280) × 7 public routes: HTTP 200, 0 console errors, 0 page errors,
no failed requests, no horizontal overflow.

---

## 4. Production build

```
$ npm run build
✓ 58 modules transformed.
manifest.json             0.20 kB │ gzip:  0.15 kB
app-CvFB-IZ0.css        190.34 kB │ gzip: 27.82 kB
app-DwAmzDG9.js          53.27 kB │ gzip: 20.20 kB
✓ built in 3.23s
```

---

## 5. Static gates

```
$ php -l app/Models/Hall.php     → No syntax errors
$ php -l app/Models/Package.php  → No syntax errors
$ php artisan view:cache         → Blade templates cached successfully.
$ php vendor/bin/pint --test     → passed
```

---

## 6. Not run (honest)

| Check | Reason |
|---|---|
| Lighthouse | no harness available; no score claimed |
| 1920px viewport | spec caps at 1280 |
| Firefox/WebKit E2E | not executed |

---

## 7. Summary

| Gate | Result |
|---|---|
| sw.js syntax + content | PASS |
| robots/sitemap | PASS (200) |
| Homepage JSON-LD | PASS |
| Responsive proof | **1 / 1 PASS** |
| Build | PASS |
| Pint / blade compile | PASS |
| Production data touched | NONE |