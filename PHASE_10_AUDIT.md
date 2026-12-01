# PHASE 10 — SEO, PWA & Performance

**Phase:** 10 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

---

## 1. Scope covered

Titles/meta, canonicals, sitemap, robots, structured data, image optimisation/lazy-load,
bundle size, N+1/cache, PWA manifest + icons, service-worker cache/branding, offline
behaviour.

---

## 2. Files reviewed

| File | Status |
|---|---|
| `public/sw.js` | REVIEWED (full) — **F30** |
| `public/manifest.webmanifest` | REVIEWED (full) — valid UTF-8 |
| `resources/views/components/layouts/public.blade.php` | REVIEWED (head) — JSON-LD added |
| `resources/views/components/layouts/app.blade.php` | REVIEWED (manifest link) |
| `resources/views/welcome.blade.php` | REVIEWED — lazy-load added |
| `routes/web.php` (robots + sitemap) | REVIEWED |
| `app/Models/Hall.php` / `Package.php` | REVIEWED — cache invalidation |
| `tests/browser/responsive-proof.spec.ts` | REVIEWED + run |

---

## 3. Findings

### F30 — Stale EventHub service-worker cache/branding — **CONFIRMED, FIXED**
- **Location:** `public/sw.js`
- **Evidence:** `CACHE_NAME = 'eventhub-pwa-v1'` and `PRECACHE_ASSETS` included
  `/images/eventhub-logo.png` (an EventHub asset, not Riwaj Grand). Because the precache
  entry 404s, the install step silently failed (`.catch(() => {})`) and the old cache was
  never version-bumped.
- **Impact:** stale branding, a cache that never refreshes, and a broken precache.
- **Fix:** `CACHE_NAME = 'riwaj-grand-pwa-v2'` (forces purge of the old cache on
  `activate`) and precache `/images/riwaj-grand-mark-192.png`.
- **Verified:** `node --check public/sw.js` passes; the served file contains
  `riwaj-grand-pwa-v2` and no `eventhub` reference.

### P3-16 — Homepage featured cache never invalidated — **FIXED**
- **Evidence:** `routes/web.php` caches `home.featured.v3` for 120s, but `Hall`/`Package`
  had no save/delete hook, so a new or edited listing could be stale for up to 2 minutes.
- **Fix:** `Hall::booted()` and `Package::booted()` call `Cache::forget('home.featured.v3')`
  on `saved`/`deleted`.

### P3-17 — Below-the-fold images not lazy-loaded — **FIXED**
- **Evidence:** 8 `<img>` tags (featured hall cover, city cards, gallery) had no
  `loading` attribute; only the hero slideshow was optimised.
- **Fix:** `loading="lazy"` added to those 8 images; the LCP hero image keeps
  `fetchpriority="high"` (no lazy).

### P3-18 — No site-wide structured data — **FIXED**
- **Evidence:** JSON-LD existed only on `public-hall-details.blade.php` (`EventVenue`).
- **Fix:** `Organization` + `WebSite` JSON-LD added to the public layout.

### Verified already correct (no change)

| Item | Evidence |
|---|---|
| `<title>` | per-page, brand + tagline |
| Meta description | layout default + per-page override |
| Canonical | computed route URL, filters excluded |
| robots.txt | dynamic route → 200, disallows admin/dashboard/vendor/customer/documents |
| sitemap.xml | dynamic → 200, 6.3 KB, `<loc>` entries |
| OG/Twitter | og:type/title/description/url/image + twitter:card |
| Manifest | Riwaj Grand name, theme #171513, 192/512 maskable icons |
| SW registration | `public.blade.php` registers `/sw.js` |
| N+1 | homepage uses `with(['venue','tenant'])` + `Cache::remember` |
| Bundles | CSS 190 kB (27.8 kB gzip), JS 53 kB (20.2 kB gzip) |

### Not verified (environment)

- Lighthouse: not run (no Lighthouse/Chrome DevTools harness available). No score is claimed.
- 1920px viewport: `responsive-proof.spec.ts` caps at 1280.
- Firefox/WebKit E2E: not run.

---

## 4. Phase 10 completion

| Criterion | Status |
|---|---|
| Titles/meta | VERIFIED |
| Canonical/robots/sitemap | VERIFIED (200) |
| Structured data | **FIXED** (Organization + WebSite) |
| Image lazy-load | **FIXED** (8 images) |
| Bundle optimisation | VERIFIED (build) |
| N+1 / cache | VERIFIED + **cache invalidation fixed** |
| PWA manifest/icons | VERIFIED |
| SW cache/branding (F30) | **FIXED** |
| Offline fallback | VERIFIED (SW fetch handler) |
| Lighthouse | NOT RUN (documented) |
| Browser regression | PASS |

**Phase 10 status: COMPLETE** — F30 + 3 performance/SEO fixes, browser proof green.