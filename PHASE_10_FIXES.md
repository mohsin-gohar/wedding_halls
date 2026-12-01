# PHASE 10 — Fixes

No route, layout structure or visual design was changed.

---

## 1. F30 — `public/sw.js`

```js
// before
const CACHE_NAME = 'eventhub-pwa-v1';
const PRECACHE_ASSETS = ['/manifest.webmanifest', '/images/eventhub-logo.png'];

// after
const CACHE_NAME = 'riwaj-grand-pwa-v2';
const PRECACHE_ASSETS = ['/manifest.webmanifest', '/images/riwaj-grand-mark-192.png'];
```

Bumping the cache name makes `activate` delete the old EventHub cache.

---

## 2. P3-16 — Cache invalidation

`app/Models/Hall.php`

```php
static::saved(fn () => Cache::forget('home.featured.v3'));
static::deleted(fn () => Cache::forget('home.featured.v3'));
```

`app/Models/Package.php` — same hooks in a new `booted()`.

---

## 3. P3-17 — Lazy loading

`resources/views/welcome.blade.php` — `loading="lazy"` added to 8 below-the-fold images
(featured cover, 4 city cards, 3 gallery images). The hero LCP image keeps
`fetchpriority="high"`.

---

## 4. P3-18 — Structured data

`resources/views/components/layouts/public.blade.php`

```blade
<script type="application/ld+json">{!! json_encode([
    '@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => 'Organization', '@id' => url('/#organization'), 'name' => 'Riwaj Grand', ...],
        ['@type' => 'WebSite', '@id' => url('/#website'), 'name' => 'Riwaj Grand', ...],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | ...) !!}</script>
```

---

## 5. Files changed

| File | Change |
|---|---|
| `public/sw.js` | F30 |
| `app/Models/Hall.php` | cache invalidation |
| `app/Models/Package.php` | cache invalidation |
| `resources/views/welcome.blade.php` | lazy-load |
| `resources/views/components/layouts/public.blade.php` | JSON-LD |

---

## 6. Deliberately NOT changed

- No Lighthouse score fabricated (not run).
- No visual redesign.
- `public/favicon.ico` (0 bytes, unreferenced) and `eventhub-logo.*` (now unreferenced)
  documented, not deleted.