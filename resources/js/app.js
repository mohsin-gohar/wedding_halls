import '../css/app.css';
import './bootstrap';
import venueImageFallback from '../images/venue-image-unavailable.svg?url';

/**
 * Riwaj Grand Luxury Interactive Engine
 * Note: Livewire 4 bundles and initializes Alpine.js automatically via @livewireScripts.
 * Do NOT import or start a second Alpine instance here, as it breaks wire:submit / wire:click.
 */

function useVenueImageFallback(image) {
    if (!(image instanceof HTMLImageElement) || image.dataset.venueImageFallback) return;

    const source = image.currentSrc || image.getAttribute('src');
    if (!source || (!image.hasAttribute('data-use-venue-image-fallback')
        && !source.startsWith('https://images.unsplash.com/'))) return;
    // A missing local placeholder must not start a second error loop.
    if (source === venueImageFallback || source === new URL(venueImageFallback, document.baseURI).href) return;

    image.dataset.venueImageFallback = 'applied';
    image.removeAttribute('srcset');
    if (image.alt) image.alt = 'Photo unavailable';
    image.src = venueImageFallback;
}

// Capture image errors even though the native error event does not bubble.
document.addEventListener('error', event => useVenueImageFallback(event.target), true);

function initPage() {
    initScrollEngine();
    // Handle cached failures that occurred before the bundled JS loaded.
    for (const image of document.images) {
        if (image.complete && image.naturalWidth === 0) useVenueImageFallback(image);
    }
}

document.addEventListener('DOMContentLoaded', initPage);
document.addEventListener('livewire:navigated', initPage);

// Livewire re-runs initScrollEngine() on every navigation. Keep the handler
// references so the previous listeners/observer are removed first; otherwise
// each navigation would add another scroll listener (F28).
let scrollProgressHandler = null;
let parallaxHandler = null;
let revealObserver = null;

function initScrollEngine() {
    // Auth pages (login, register) are compact forms and do not require heavy scroll/parallax listeners
    if (document.querySelector('.auth-page-content')) {
        return;
    }
    initScrollProgress();
    initScrollReveal();
    initParallaxEngine();
}

/**
 * 1. Top Reading Scroll Progress Bar
 */
function initScrollProgress() {
    let progressBar = document.querySelector('.scroll-progress-bar');
    if (!progressBar) {
        progressBar = document.createElement('div');
        progressBar.className = 'scroll-progress-bar';
        document.body.prepend(progressBar);
    }

    const updateProgress = () => {
        const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
        const scrollHeight = document.documentElement.scrollHeight - document.documentElement.clientHeight;
        const progress = scrollHeight > 0 ? (scrollTop / scrollHeight) * 100 : 0;
        progressBar.style.width = `${progress}%`;
    };

    if (scrollProgressHandler) {
        window.removeEventListener('scroll', scrollProgressHandler);
    }

    scrollProgressHandler = updateProgress;
    window.addEventListener('scroll', scrollProgressHandler, { passive: true });
    updateProgress();
}

/**
 * 2. High-Performance IntersectionObserver for Scroll Reveals
 */
function initScrollReveal() {
    const revealElements = document.querySelectorAll(
        '.reveal-on-scroll, .reveal-slide-left, .reveal-slide-right, .reveal-zoom'
    );

    if (!('IntersectionObserver' in window)) {
        // Fallback for older browsers
        revealElements.forEach(el => el.classList.add('is-revealed'));
        return;
    }

    const observer = new IntersectionObserver((entries, obs) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-revealed');
                // Optional: unobserve after reveal so it stays visible
                obs.unobserve(entry.target);
            }
        });
    }, {
        threshold: 0.12,
        rootMargin: '0px 0px -40px 0px'
    });

    // Drop the previous observer so detached nodes are not retained.
    if (revealObserver) {
        revealObserver.disconnect();
    }

    revealObserver = observer;

    revealElements.forEach(el => observer.observe(el));
}

/**
 * 3. GPU-Accelerated 60fps Parallax Background Scrolling Engine
 */
function initParallaxEngine() {
    const parallaxElements = document.querySelectorAll('[data-parallax], .parallax-bg');
    if (parallaxElements.length === 0) return;

    let ticking = false;

    const onScroll = () => {
        if (!ticking) {
            window.requestAnimationFrame(() => {
                updateParallax(parallaxElements);
                ticking = false;
            });
            ticking = true;
        }
    };

    if (parallaxHandler) {
        window.removeEventListener('scroll', parallaxHandler);
    }

    parallaxHandler = onScroll;
    window.addEventListener('scroll', parallaxHandler, { passive: true });
    updateParallax(parallaxElements);
}

function updateParallax(elements) {
    const windowHeight = window.innerHeight;

    elements.forEach(el => {
        const parent = el.closest('.parallax-window') || el.parentElement;
        if (!parent) return;

        const rect = parent.getBoundingClientRect();

        // Only compute if within or near viewport
        if (rect.top <= windowHeight && rect.bottom >= 0) {
            const speed = parseFloat(el.getAttribute('data-parallax')) || 0.25;
            // Center-relative offset
            const offsetFromCenter = (rect.top + rect.height / 2) - (windowHeight / 2);
            const translateY = offsetFromCenter * speed;

            el.style.transform = `translate3d(0, ${translateY.toFixed(2)}px, 0)`;
        }
    });
}
