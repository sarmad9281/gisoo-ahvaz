/* Gisoo Beauty — vanilla interactions, no runtime/build dependencies. */
(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    document.documentElement.classList.add('has-js');

    // Sticky header shadow
    const header = $('#siteHeader');
    const updateHeader = () => {
        if (header) header.classList.toggle('is-scrolled', window.scrollY > 12);
    };
    updateHeader();
    window.addEventListener('scroll', updateHeader, { passive: true });

    // Mobile drawer and overlay
    const menu = $('#mobileMenu');
    const menuBtn = $('#menuBtn');
    const closeBtn = $('#menuCloseBtn');
    const overlay = $('#menuOverlay');

    const closeMenu = () => {
        if (!menu || !overlay) return;
        menu.hidden = true;
        overlay.hidden = true;
        document.body.classList.remove('menu-open');
        menuBtn?.setAttribute('aria-expanded', 'false');
    };
    const openMenu = () => {
        if (!menu || !overlay) return;
        menu.hidden = false;
        overlay.hidden = false;
        document.body.classList.add('menu-open');
        menuBtn?.setAttribute('aria-expanded', 'true');
        closeBtn?.focus();
    };

    menuBtn?.addEventListener('click', openMenu);
    closeBtn?.addEventListener('click', closeMenu);
    overlay?.addEventListener('click', closeMenu);
    $$('.mobile-menu__nav a').forEach((link) => link.addEventListener('click', closeMenu));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeMenu();
    });

    // Product quantity controls, constrained by the input's min/max.
    $$('[data-qty]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = button.parentElement?.querySelector('input[type="number"]');
            if (!input) return;
            const min = Number(input.min || 1);
            const max = Number(input.max || 999);
            const step = Number(input.step || 1);
            const delta = Number(button.dataset.qty || 0);
            const current = Number(input.value || min);
            input.value = String(Math.min(max, Math.max(min, current + delta * step)));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });

    $$('input[type="number"][name="quantity"]').forEach((input) => {
        input.addEventListener('change', () => {
            const min = Number(input.min || 1);
            const max = Number(input.max || 999);
            const value = Number.parseInt(input.value, 10);
            input.value = String(Math.min(max, Math.max(min, Number.isFinite(value) ? value : min)));
        });
    });

    // Product gallery thumbnail selection
    $$('.product-gallery__thumb[data-full]').forEach((thumb) => {
        thumb.addEventListener('click', () => {
            const mainImage = $('.product-gallery__main > img');
            if (!mainImage) return;
            mainImage.src = thumb.dataset.full;
            $$('.product-gallery__thumb').forEach((item) => item.classList.remove('is-active'));
            thumb.classList.add('is-active');
        });
    });

    // Reveal sections as they enter the viewport (graceful fallback included).
    const revealItems = $$('.reveal');
    if ('IntersectionObserver' in window) {
        const revealObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            });
        }, { threshold: 0.08, rootMargin: '0px 0px -24px 0px' });
        revealItems.forEach((item) => revealObserver.observe(item));
    } else {
        revealItems.forEach((item) => item.classList.add('is-visible'));
    }
})();
