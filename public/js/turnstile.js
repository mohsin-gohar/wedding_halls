(() => {
    if (window.__riwajTurnstile) return;
    window.__riwajTurnstile = true;
    let loading;
    const widgets = new Map();
    const load = () => loading ||= new Promise((resolve, reject) => {
        if (window.turnstile) return resolve(window.turnstile);
        window.__riwajTurnstileReady = () => resolve(window.turnstile);
        const script = document.createElement('script');
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=__riwajTurnstileReady';
        script.async = true;
        script.onerror = reject;
        document.head.appendChild(script);
    });
    const setToken = (root, token) => {
        root.querySelector('[data-turnstile-token]').value = token;
        const component = root.closest('[wire\\:id]');
        const wire = component && window.Livewire?.find(component.getAttribute('wire:id'));
        if (wire) wire.$set('turnstileToken', token, false);
    };
    const mount = async () => {
        for (const [root, id] of widgets) {
            if (!root.isConnected) {
                if (id !== null) window.turnstile?.remove(id);
                widgets.delete(root);
            }
        }
        for (const root of document.querySelectorAll('[data-turnstile]')) {
            if (widgets.has(root)) continue;
            widgets.set(root, null);
            try {
                const api = await load();
                if (!root.isConnected) { widgets.delete(root); continue; }
                const id = api.render(root.querySelector('[data-turnstile-widget]'), {
                    sitekey: root.dataset.sitekey,
                    action: root.dataset.action,
                    'response-field': false,
                    callback: token => setToken(root, token),
                    'expired-callback': () => setToken(root, ''),
                    'error-callback': () => setToken(root, ''),
                    'timeout-callback': () => setToken(root, ''),
                });
                widgets.set(root, id);
            } catch {
                root.querySelector('[data-turnstile-widget]').textContent = 'Security check unavailable. Reload this page and try again.';
            }
        }
    };
    // Ensure Livewire sees the native input value even if its runtime loaded
    // after the widget solved, without changing plain POST fallback.
    document.addEventListener('submit', event => {
        const root = event.target.querySelector?.('[data-turnstile]');
        if (root) setToken(root, root.querySelector('[data-turnstile-token]').value);
    }, true);
    window.addEventListener('turnstile-reset', event => {
        for (const [root, id] of widgets) {
            // Reset only the widget in the emitting Livewire component.
            if (event.target instanceof Element && !event.target.contains(root)) continue;
            setToken(root, '');
            if (id !== null) window.turnstile?.reset(id);
        }
    });
    document.addEventListener('livewire:navigated', mount);
    document.addEventListener('livewire:initialized', mount);
    new MutationObserver(mount).observe(document.documentElement, {childList: true, subtree: true});
    mount();
})();
