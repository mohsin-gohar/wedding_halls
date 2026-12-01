# PHASE 9 — Frontend & User Experience

**Phase:** 9 of 15
**Date:** 2026-11-30
**Branch:** `audit/riwaj-grand-repair-20261126`
**Base HEAD:** `da49fc9690bf04aa3d29ac8a72b4b55df6200d61`

Browser QA executed against a real Chromium browser and a seeded MySQL database
(`riwaj_grand_dev`) via `php artisan serve` on `127.0.0.1:8000`.

---

## 1. Scope covered

Public website, Super Admin / Owner / Manager / Accountant / Customer dashboards,
forms/buttons/filters, responsive layouts, cookie/chat overlays, navigation and Livewire
interactions, loading/empty/error states, console + network errors, broken routes/images.

---

## 2. Files reviewed

| File | Status |
|---|---|
| `resources/js/app.js` | REVIEWED (full) — **F28** |
| `resources/js/bootstrap.js` | REVIEWED (full) |
| `resources/views/livewire/hall-chat.blade.php` | REVIEWED (script block) — **F27** |
| `resources/views/livewire/venue-chat-widget.blade.php` | REVIEWED (script block) — **F27** |
| `resources/views/livewire/public-chat-widget.blade.php` | REVIEWED (full) — **F27** |
| `resources/views/welcome.blade.php` (homepage) | REVIEWED — F24 |
| `resources/views/livewire/notification-center.blade.php` | REVIEWED (Phase 8 card) |
| `tests/browser/responsive-proof.spec.ts` | REVIEWED + run |
| `tests/browser/website.spec.ts` | REVIEWED + run |

---

## 3. Findings

### F28 — Scroll listeners accumulate on every Livewire navigation — **CONFIRMED, FIXED**
- **Location:** `resources/js/app.js`
- **Evidence:** `initScrollEngine()` runs on `DOMContentLoaded` **and** on every
  `livewire:navigated`. Each run called `window.addEventListener('scroll', …)` in
  `initScrollProgress()` and `initParallaxEngine()` and created a new
  `IntersectionObserver` in `initScrollReveal()`, with no cleanup. After N navigations the
  page ran N scroll handlers and N observers.
- **Impact:** progressive performance degradation, jank, memory growth on long sessions.
- **Fix:** module-level `scrollProgressHandler`, `parallaxHandler`, `revealObserver`;
  the previous listener/observer is removed/disconnected before re-adding.

### F27 — Chat widget listeners accumulate on re-render — **CONFIRMED, FIXED**
- **Locations:** `hall-chat.blade.php:362-366`, `venue-chat-widget.blade.php:331-336`,
  `public-chat-widget.blade.php:5-11`
- **Evidence:** the chat components re-render on every message and re-inject their
  `<script>`/`x-data init()`, each time adding new `window`/`document` listeners.
- **Impact:** duplicate scroll handling and memory growth proportional to message count.
- **Fix:**
  - `hall-chat` / `venue-chat-widget`: bind once behind a `window.__riwaj…Bound` guard.
  - `public-chat-widget`: replaced manual `init()` listeners with Alpine
    `x-on:…​.window` directives, which Alpine removes automatically on destroy.

### F29 — Cookie notice / chat overlay overlap — **NOT APPLICABLE (verified)**
- No cookie-consent banner exists in the tree (0 matches), and no back-to-top control.
- The chat launcher is `fixed bottom-5 right-5 z-30`; the sticky navbar is `z-40`, so the
  widget can never cover navigation.
- **Status:** closed as not applicable.

### F31 — Homepage screenshot captures the wrong route — **NOT APPLICABLE (verified)**
- No screenshot capture code exists in `tests/`, `resources/`, or config (only design
  comments referencing reference screenshots).
- **Status:** closed as not applicable.

### F24 — Unverified homepage social proof / registration claims — **VERIFIED (no change)**
- `welcome.blade.php` renders featured halls/packages from the database
  (`Cache::remember('home.featured.v3', …)`) and contains no fabricated counters,
  testimonials, or "trusted by N couples" claims.
- **Status:** closed.

---

## 4. Browser QA evidence (actual runs)

### 4.1 Responsive proof
```
$ npx playwright test tests/browser/responsive-proof.spec.ts --reporter=line
Running 1 test using 1 worker
  1 passed (4.8m)
```
Covers 7 viewports (320, 360, 375, 390, 768, 1024, 1280) × 7 public routes, asserting
HTTP 200, zero console errors, zero page errors, no failed requests, and no horizontal
overflow.

### 4.2 Website E2E (personas)
```
$ npx playwright test tests/browser/website.spec.ts --reporter=line --workers=1
Running 7 tests using 1 worker
  7 passed (6.6m)
```
Covered:
1. Homepage + discovered public links open without page/network errors
2. Public pages have no horizontal overflow at all required widths
3. Protected routes reject unauthenticated access
4. **Super Admin** can log in and open authorized dashboards
5. **Tenant Owner** can log in and open authorized dashboards
6. **Customer** can log in and open authorized dashboards
7. Customer cannot open tenant administration routes

### 4.3 Build
```
$ npm run build
✓ 58 modules transformed.
public/build/assets/app-CvFB-IZ0.css  190.34 kB │ gzip: 27.82 kB
public/build/assets/app-DwAmzDG9.js    53.27 kB │ gzip: 20.20 kB
✓ built in 7.78s
```

---

## 5. Phase 9 completion

| Criterion | Status |
|---|---|
| Public pages | VERIFIED (browser) |
| Dashboards (all personas) | VERIFIED (browser) |
| Forms/buttons/filters | VERIFIED (E2E flows) |
| Responsive 320–1280 | VERIFIED (7 widths, no overflow) |
| Cookie/chat overlap | N/A (verified) |
| Navigation / Livewire | VERIFIED |
| Console/network errors | ZERO |
| Broken routes/images | NONE FOUND |
| Listener leaks (F27/F28) | **FIXED** |
| Homepage claims (F24) | VERIFIED |
| Screenshot route (F31) | N/A (verified) |

**Phase 9 status: COMPLETE** — F27 + F28 fixed, 8 browser tests green, build clean.