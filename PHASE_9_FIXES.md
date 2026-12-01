# PHASE 9 — Fixes

No layout, route or component was removed. Only event-listener lifecycle was corrected.

---

## 1. F28 — `resources/js/app.js`

```js
// module scope
let scrollProgressHandler = null;
let parallaxHandler = null;
let revealObserver = null;

// initScrollProgress()
if (scrollProgressHandler) {
    window.removeEventListener('scroll', scrollProgressHandler);
}
scrollProgressHandler = updateProgress;
window.addEventListener('scroll', scrollProgressHandler, { passive: true });

// initScrollReveal()
if (revealObserver) {
    revealObserver.disconnect();
}
revealObserver = observer;

// initParallaxEngine()
if (parallaxHandler) {
    window.removeEventListener('scroll', parallaxHandler);
}
parallaxHandler = onScroll;
window.addEventListener('scroll', parallaxHandler, { passive: true });
```

---

## 2. F27 — `hall-chat.blade.php`

```js
if (!window.__riwajHallChatBound) {
    window.__riwajHallChatBound = true;
    document.addEventListener('DOMContentLoaded', scrollChatToBottom);
    window.addEventListener('livewire-navigated', scrollChatToBottom);
    window.addEventListener('messageSent', () => setTimeout(scrollChatToBottom, 80));
}
```

---

## 3. F27 — `venue-chat-widget.blade.php`

```js
if (!window.__riwajVenueChatBound) {
    window.__riwajVenueChatBound = true;
    window.addEventListener('chatOpened', () => setTimeout(scrollVenueChat, 100));
    window.addEventListener('messageSent', () => setTimeout(scrollVenueChat, 80));
    document.addEventListener('livewire:navigated', () => setTimeout(scrollVenueChat, 150));
}
```

---

## 4. F27 — `public-chat-widget.blade.php`

Replaced the Alpine `init()` block that registered global listeners with declarative
directives that Alpine tears down with the component:

```blade
x-on:publicChatOpened.window="open = true; setTimeout(scrollPublicChat, 100)"
x-on:publicChatUpdated.window="setTimeout(scrollPublicChat, 80)"
```

---

## 5. Files changed

| File | Change |
|---|---|
| `resources/js/app.js` | F28 |
| `resources/views/livewire/hall-chat.blade.php` | F27 |
| `resources/views/livewire/venue-chat-widget.blade.php` | F27 |
| `resources/views/livewire/public-chat-widget.blade.php` | F27 |

No PHP, route, migration or test file was modified in this phase.

---

## 6. Deliberately NOT changed

- No layout/visual redesign (out of scope; would risk regressions).
- No cookie banner added (none exists; nothing to overlap).
- No homepage copy change (verified accurate).