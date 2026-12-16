/* Gisoo Beauty homepage interactions. Vanilla JS only; no build/runtime dependencies. */
(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    document.documentElement.classList.add('has-js');

    // Sticky header affordance
    const header = $('#siteHeader');
    const updateHeader = () => header?.classList.toggle('is-scrolled', window.scrollY > 8);
    updateHeader();
    window.addEventListener('scroll', updateHeader, { passive: true });

    // Category drawer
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

    // Search is hidden behind a magnifier until requested.
    const searchToggle = $('#searchToggle');
    const searchForm = $('#headerSearch');
    const searchInput = $('#headerSearchInput');
    const closeSearch = () => {
        if (!searchForm || !searchToggle) return;
        searchForm.hidden = true;
        searchToggle.setAttribute('aria-expanded', 'false');
    };
    searchToggle?.addEventListener('click', () => {
        if (!searchForm) return;
        const willOpen = searchForm.hidden;
        searchForm.hidden = !willOpen;
        searchToggle.setAttribute('aria-expanded', String(willOpen));
        if (willOpen) searchInput?.focus();
    });
    document.addEventListener('click', (event) => {
        if (!searchForm || searchForm.hidden) return;
        if (searchForm.contains(event.target) || searchToggle?.contains(event.target)) return;
        closeSearch();
    });

    // Shared, frame-throttled depth effect for homepage horizontal product/category rails.
    const depthRailConfigs = [
        { rail: $('#categoryRail'), selector: '[data-depth-card]', centerScale: 1.045, edgeScale: 0.94, centerZ: 12, edgeZ: -20, edgeOpacity: 0.88 },
        { rail: $('.deal-rail'), selector: '.home-product-card', centerScale: 1.045, edgeScale: 0.94, centerZ: 12, edgeZ: -20, edgeOpacity: 0.86 },
        { rail: $('.newest-rail'), selector: '.home-product-card', centerScale: 1.045, edgeScale: 0.94, centerZ: 12, edgeZ: -20, edgeOpacity: 0.86 },
    ].filter((config) => config.rail).map((config) => ({
        ...config,
        cards: $$(config.selector, config.rail),
    }));
    const prefersReducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false;
    const announcementBar = $('.announcement-bar');
    if (announcementBar && !prefersReducedMotion) {
        const announcementHalf = $('.announcement-bar__half', announcementBar);
        if (announcementHalf) {
            const updateAnnouncementDuration = () => {
                const halfWidth = announcementHalf.getBoundingClientRect().width;
                if (halfWidth > 0) announcementBar.style.setProperty('--announcement-duration', `${halfWidth / 90}s`);
            };
            updateAnnouncementDuration();
            window.addEventListener('resize', updateAnnouncementDuration, { passive: true });
            document.fonts?.ready?.then(updateAnnouncementDuration);
        }
    }
    if (depthRailConfigs.length && !prefersReducedMotion) {
        let depthFrame = 0;
        const updateRailDepth = () => {
            depthFrame = 0;
            const updates = [];

            // Read all geometry first, then write styles, avoiding layout read/write thrashing.
            depthRailConfigs.forEach((config) => {
                const railRect = config.rail.getBoundingClientRect();
                if (railRect.width <= 0) return;
                const railCenter = railRect.left + railRect.width / 2;
                const radius = Math.max(railRect.width / 2, 1);

                config.cards.forEach((card) => {
                    const rect = card.getBoundingClientRect();
                    const rawOffset = (rect.left + rect.width / 2 - railCenter) / radius;
                    const offset = Math.max(-1, Math.min(1, rawOffset));
                    const distance = Math.abs(offset);
                    updates.push({
                        card,
                        scale: (config.centerScale - distance * (config.centerScale - config.edgeScale)).toFixed(3),
                        z: (config.centerZ - distance * (config.centerZ - config.edgeZ)).toFixed(1),
                        opacity: (1 - distance * (1 - config.edgeOpacity)).toFixed(3),
                    });
                });
            });

            updates.forEach(({ card, scale, z, opacity }) => {
                card.style.setProperty('--depth-scale', scale);
                card.style.setProperty('--depth-z', `${z}px`);
                card.style.setProperty('--depth-opacity', opacity);
            });
        };
        const scheduleRailDepth = () => {
            if (!depthFrame) depthFrame = window.requestAnimationFrame(updateRailDepth);
        };

        depthRailConfigs.forEach(({ rail }) => rail.addEventListener('scroll', scheduleRailDepth, { passive: true }));
        window.addEventListener('resize', scheduleRailDepth, { passive: true });
        scheduleRailDepth();
    }

    // Weekend deal countdowns use server-generated Unix timestamps.
    const persianDigits = (value) => String(value).replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)]);
    const countdowns = $$('[data-countdown]');
    const updateCountdowns = () => {
        const now = Math.floor(Date.now() / 1000);
        countdowns.forEach((countdown) => {
            const end = Number(countdown.dataset.ends || 0);
            const output = $('[data-countdown-output]', countdown);
            const remaining = end - now;
            if (remaining <= 0) {
                if (output) output.textContent = 'پایان';
                const card = countdown.closest('.home-product-card');
                const button = $('.home-add-button', card || document);
                if (button) { button.disabled = true; button.textContent = 'تخفیف پایان یافت'; }
                return;
            }
            const hours = Math.floor(remaining / 3600);
            const minutes = Math.floor((remaining % 3600) / 60);
            const seconds = remaining % 60;
            const clock = [hours, minutes, seconds].map((part) => String(part).padStart(2, '0')).join(':');
            if (output) output.textContent = persianDigits(clock);
        });
    };
    if (countdowns.length) {
        updateCountdowns();
        window.setInterval(updateCountdowns, 1000);
    }

    // Image-only story viewer with progress, keyboard, swipe, next/previous, and close.
    const storyViewer = $('#storyViewer');
    const storyImage = $('#storyViewerImage');
    const progress = $('#storyProgress');
    const storyDataNode = $('#storyData');
    let storyGroups = [];
    try { storyGroups = storyDataNode ? JSON.parse(storyDataNode.textContent || '[]') : []; } catch (_) { storyGroups = []; }
    let activeGroup = 0;
    let activeSlide = 0;
    let storyTimer = 0;
    let storyTrigger = null;
    let touchStartX = null;

    const stopStoryTimer = () => {
        if (storyTimer) window.clearTimeout(storyTimer);
        storyTimer = 0;
    };
    const renderStory = () => {
        if (!storyViewer || !storyImage || !progress || !storyGroups[activeGroup]) return;
        stopStoryTimer();
        const slides = storyGroups[activeGroup].stories || [];
        const slide = slides[activeSlide];
        if (!slide) return;
        storyImage.src = slide.image;
        storyImage.alt = slide.alt || '';
        progress.replaceChildren();
        slides.forEach((_, index) => {
            const segment = document.createElement('span');
            segment.className = `story-progress-segment${index < activeSlide ? ' is-done' : ''}${index === activeSlide ? ' is-current' : ''}`;
            segment.setAttribute('aria-hidden', 'true');
            const fill = document.createElement('span');
            segment.append(fill);
            progress.append(segment);
        });
        storyTimer = window.setTimeout(nextStory, 5000);
    };
    const closeStory = () => {
        if (!storyViewer || storyViewer.hidden) return;
        stopStoryTimer();
        storyViewer.hidden = true;
        storyViewer.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('viewer-open');
        storyTrigger?.focus();
    };
    const openStory = (index, trigger) => {
        if (!storyViewer || storyGroups.length === 0) return;
        activeGroup = Math.max(0, Math.min(storyGroups.length - 1, index));
        activeSlide = 0;
        storyTrigger = trigger;
        storyViewer.hidden = false;
        storyViewer.setAttribute('aria-hidden', 'false');
        document.body.classList.add('viewer-open');
        renderStory();
        $('[data-story-next]', storyViewer)?.focus();
    };
    function nextStory() {
        if (!storyGroups.length) return;
        const slides = storyGroups[activeGroup].stories || [];
        if (activeSlide + 1 < slides.length) activeSlide += 1;
        else { activeGroup = (activeGroup + 1) % storyGroups.length; activeSlide = 0; }
        renderStory();
    }
    function previousStory() {
        if (!storyGroups.length) return;
        if (activeSlide > 0) activeSlide -= 1;
        else {
            activeGroup = (activeGroup - 1 + storyGroups.length) % storyGroups.length;
            activeSlide = Math.max(0, (storyGroups[activeGroup].stories || []).length - 1);
        }
        renderStory();
    }
    $$('[data-story-index]').forEach((button) => button.addEventListener('click', () => openStory(Number(button.dataset.storyIndex || 0), button)));
    $$('[data-close-story]').forEach((button) => button.addEventListener('click', closeStory));
    $('[data-story-next]')?.addEventListener('click', nextStory);
    $('[data-story-prev]')?.addEventListener('click', previousStory);
    storyViewer?.addEventListener('touchstart', (event) => { touchStartX = event.changedTouches[0]?.clientX ?? null; }, { passive: true });
    storyViewer?.addEventListener('touchend', (event) => {
        if (touchStartX === null) return;
        const distance = (event.changedTouches[0]?.clientX ?? touchStartX) - touchStartX;
        if (Math.abs(distance) > 48) distance > 0 ? previousStory() : nextStory();
        touchStartX = null;
    }, { passive: true });

    // Wishlist login-required prompt (guest add-to-cart stays available).
    const loginModal = $('#loginRequiredModal');
    const productNameLabel = $('[data-login-product-name]', loginModal || document);
    const loginTitleLabel = $('[data-login-modal-title]', loginModal || document);
    const loginMessageLabel = $('[data-login-modal-message]', loginModal || document);
    let loginTrigger = null;
    const closeLoginModal = () => {
        if (!loginModal || loginModal.hidden) return;
        loginModal.hidden = true;
        document.body.classList.remove('viewer-open');
        loginTrigger?.focus();
    };
    $$('[data-login-required]').forEach((button) => button.addEventListener('click', () => {
        if (!loginModal) return;
        loginTrigger = button;
        const productName = button.dataset.productName || '';
        if (productNameLabel) {
            productNameLabel.textContent = productName;
            productNameLabel.hidden = productName === '';
        }
        if (loginTitleLabel) loginTitleLabel.textContent = button.dataset.loginTitle || 'ورود به حساب گیسو';
        if (loginMessageLabel) loginMessageLabel.textContent = button.dataset.loginMessage || 'برای ادامه وارد حساب کاربری شو.';
        loginModal.hidden = false;
        document.body.classList.add('viewer-open');
        $('[data-close-login]', loginModal)?.focus();
    }));
    $$('[data-close-login]').forEach((button) => button.addEventListener('click', closeLoginModal));
    loginModal?.addEventListener('click', (event) => { if (event.target === loginModal) closeLoginModal(); });

    // Support floating action menu; the markup stays safely closed until JavaScript opens it.
    const supportFab = $('[data-support-fab]');
    const supportToggle = $('.support-fab__toggle', supportFab || document);
    const supportMenu = $('.support-fab__menu', supportFab || document);
    let supportCloseTimer = 0;
    if (supportFab && supportToggle && supportMenu) {
        const isSupportOpen = () => supportFab.classList.contains('is-open');
        const openSupport = () => {
            if (supportCloseTimer) window.clearTimeout(supportCloseTimer);
            supportCloseTimer = 0;
            supportMenu.hidden = false;
            void supportMenu.offsetHeight;
            supportFab.classList.add('is-open');
            supportToggle.setAttribute('aria-expanded', 'true');
        };
        const closeSupport = (restoreFocus = false) => {
            if (!isSupportOpen()) return;
            supportFab.classList.remove('is-open');
            supportToggle.setAttribute('aria-expanded', 'false');
            if (restoreFocus) supportToggle.focus();
            const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false;
            if (reduced) {
                supportMenu.hidden = true;
                return;
            }
            supportCloseTimer = window.setTimeout(() => {
                if (!isSupportOpen()) supportMenu.hidden = true;
                supportCloseTimer = 0;
            }, 520);
        };
        supportToggle.addEventListener('click', () => {
            if (isSupportOpen()) closeSupport();
            else openSupport();
        });
        supportMenu.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => closeSupport()));
        document.addEventListener('click', (event) => {
            if (isSupportOpen() && !supportFab.contains(event.target)) closeSupport();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && isSupportOpen()) closeSupport(true);
        });
    }

    // Existing product-detail quantity and gallery interactions.
    $$('[data-qty]').forEach((button) => button.addEventListener('click', () => {
        const input = button.parentElement?.querySelector('input[type="number"]');
        if (!input) return;
        const min = Number(input.min || 1);
        const max = Number(input.max || 999);
        const step = Number(input.step || 1);
        const delta = Number(button.dataset.qty || 0);
        const current = Number(input.value || min);
        input.value = String(Math.min(max, Math.max(min, current + delta * step)));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }));
    $$('input[type="number"][name="quantity"]').forEach((input) => input.addEventListener('change', () => {
        const min = Number(input.min || 1);
        const max = Number(input.max || 999);
        const parsed = Number.parseInt(input.value, 10);
        input.value = String(Math.min(max, Math.max(min, Number.isFinite(parsed) ? parsed : min)));
    }));
    $$('.product-gallery__thumb[data-full]').forEach((thumb) => thumb.addEventListener('click', () => {
        const mainImage = $('.product-gallery__main > img');
        if (!mainImage) return;
        mainImage.src = thumb.dataset.full;
        $$('.product-gallery__thumb').forEach((item) => item.classList.remove('is-active'));
        thumb.classList.add('is-active');
    }));

    // Reveal animations are progressive enhancement; content stays visible without JS.
    const revealItems = $$('.reveal');
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries, currentObserver) => entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('is-visible');
            currentObserver.unobserve(entry.target);
        }), { threshold: 0.08, rootMargin: '0px 0px -24px 0px' });
        revealItems.forEach((item) => observer.observe(item));
    } else revealItems.forEach((item) => item.classList.add('is-visible'));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeMenu(); closeSearch(); closeStory(); closeLoginModal();
        } else if (!storyViewer?.hidden && event.key === 'ArrowRight') nextStory();
        else if (!storyViewer?.hidden && event.key === 'ArrowLeft') previousStory();
    });
})();

// Legacy order receipt uploads share the same hard limit as checkout.
document.querySelectorAll('[data-receipt-max-bytes]').forEach(input => input.addEventListener('change', () => {
  const error = input.closest('form')?.querySelector('[data-receipt-error]');
  const tooLarge = input.files[0] && input.files[0].size > Number(input.dataset.receiptMaxBytes);
  if (tooLarge) input.value = '';
  if (error) { error.hidden = !tooLarge; error.textContent = tooLarge ? 'حجم این تصویر بیشتر از ۱.۵ مگابایت است. لطفاً تصویر کم‌حجم‌تری (یا اسکرین‌شات) انتخاب کنید.' : ''; }
}));
