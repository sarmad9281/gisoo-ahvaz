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
            if (window.matchMedia('(min-width: 900px)').matches) return;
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

    // Floating top toast notifications (auto-dismiss after 3 seconds).
    const toastRegion = $('[data-toast-region]');
    const TOAST_DURATION_MS = 3000;
    const dismissToast = (toast) => {
        if (!toast || toast.dataset.dismissed === '1') return;
        toast.dataset.dismissed = '1';
        if (toast._dismissTimer) {
            window.clearTimeout(toast._dismissTimer);
            toast._dismissTimer = 0;
        }
        if (prefersReducedMotion) {
            toast.remove();
            return;
        }
        toast.classList.add('is-leaving');
        window.setTimeout(() => toast.remove(), 240);
    };
    const bindToast = (toast) => {
        $('[data-flash-close]', toast)?.addEventListener('click', () => dismissToast(toast));
        toast._dismissTimer = window.setTimeout(() => dismissToast(toast), TOAST_DURATION_MS);
    };
    const buildToastIcon = (isError) => {
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('class', 'flash__icon');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        if (isError) {
            const c = document.createElementNS(ns, 'circle');
            c.setAttribute('cx', '12'); c.setAttribute('cy', '12'); c.setAttribute('r', '10');
            const l1 = document.createElementNS(ns, 'line');
            l1.setAttribute('x1', '12'); l1.setAttribute('y1', '8'); l1.setAttribute('x2', '12'); l1.setAttribute('y2', '12');
            const l2 = document.createElementNS(ns, 'line');
            l2.setAttribute('x1', '12'); l2.setAttribute('y1', '16'); l2.setAttribute('x2', '12.01'); l2.setAttribute('y2', '16');
            svg.append(c, l1, l2);
        } else {
            const p = document.createElementNS(ns, 'path');
            p.setAttribute('d', 'M22 11.08V12a10 10 0 1 1-5.93-9.14');
            const pl = document.createElementNS(ns, 'polyline');
            pl.setAttribute('points', '22 4 12 14.01 9 11.01');
            svg.append(p, pl);
        }
        return svg;
    };
    const showToast = (message, type = 'success', replace = false) => {
        if (!toastRegion || !message) return;
        const safeType = type === 'error' ? 'error' : 'success';
        const maxKeep = replace ? 0 : 1;
        while (toastRegion.children.length > maxKeep) {
            dismissToast(toastRegion.firstElementChild);
            if (toastRegion.children.length > maxKeep) toastRegion.firstElementChild?.remove();
        }
        const toast = document.createElement('div');
        toast.className = `flash flash--${safeType}`;
        toast.setAttribute('role', safeType === 'error' ? 'alert' : 'status');
        toast.dataset.flashToast = '';
        const text = document.createElement('span');
        text.className = 'flash__text';
        text.textContent = String(message);
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'flash__close';
        close.dataset.flashClose = '';
        close.setAttribute('aria-label', 'بستن پیام');
        close.textContent = '×';
        toast.append(buildToastIcon(safeType === 'error'), text, close);
        toastRegion.append(toast);
        bindToast(toast);
    };
    if (toastRegion) {
        $$('[data-flash-toast]', toastRegion).forEach(bindToast);
    }

    // Progressive AJAX add-to-cart (keeps scroll position, updates badge, shows toast).
    const updateCartBadges = (count) => {
        const total = Math.max(0, Number.parseInt(String(count), 10) || 0);
        $$('[data-cart-badge-wrap]').forEach((wrap) => {
            let badge = $('[data-cart-badge]', wrap);
            if (total > 0) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = wrap.dataset.badgeClass || 'bottom-nav__badge';
                    badge.dataset.cartBadge = '';
                    wrap.append(badge);
                }
                badge.textContent = persianDigits(total);
                badge.classList.remove('is-bumped');
                void badge.offsetWidth;
                badge.classList.add('is-bumped');
            } else if (badge) {
                badge.remove();
            }
        });
    };
    const getProductControls = (productId, variantId = '0') => $$('[data-cart-control]').filter((el) => el.dataset.productId === String(productId) && String(el.dataset.variantId || '0') === String(variantId || '0'));
    const setProductControlsBusy = (productId, busy, variantId = '0') => {
        getProductControls(productId, variantId).forEach((control) => {
            control.classList.toggle('is-busy', busy);
            if (busy) control.dataset.busy = '1';
            else delete control.dataset.busy;
            const qty = Math.max(0, Number.parseInt(control.dataset.currentQty || '0', 10) || 0);
            const maxQty = Math.max(1, Math.min(99, Number.parseInt(control.dataset.stock || '1', 10) || 1));
            $$('button[type="submit"]', control).forEach((btn) => {
                btn.disabled = busy ? true : (btn.hasAttribute('data-cart-inc') && qty >= maxQty);
            });
        });
    };
    const syncProductCartControls = (productId, quantity, stock, variantId = '0', explicitStock = false) => {
        const qty = Math.max(0, Number.parseInt(String(quantity), 10) || 0);
        const parsedStock = Number.parseInt(String(stock), 10);
        $$('[data-variant-picker]').forEach((picker) => {
            const control = $('[data-cart-control]', picker.closest('.product-info') || picker.parentElement);
            if (control?.dataset.productId !== String(productId)) return;
            $$('.variant-chip', picker).filter((chip) => String(chip.dataset.variantId || '0') === String(variantId || '0')).forEach((chip) => { chip.dataset.cartQty = String(qty); });
        });
        getProductControls(productId, variantId).forEach((control) => {
            if (Number.isFinite(parsedStock) && (parsedStock > 0 || explicitStock)) {
                control.dataset.stock = String(Math.min(99, parsedStock));
            }
            const maxQty = Math.max(1, Math.min(99, Number.parseInt(control.dataset.stock || '1', 10) || 1));
            control.dataset.currentQty = String(qty);
            const effectiveStock = Math.max(0, Number.parseInt(control.dataset.stock || '0', 10) || 0);
            const outOfStock = String(variantId || '0') !== '0' && effectiveStock <= 0;
            const outButton = $('[data-variant-out]', control);
            if (outButton) outButton.hidden = !outOfStock;
            const addForm = $('[data-cart-add-form]', control);
            const stepper = $('[data-cart-stepper]', control);
            if (addForm) {
                addForm.hidden = qty > 0 || outOfStock;
                if (qty === 0) {
                    const qtyInput = $('input[type="number"][name="quantity"]', addForm);
                    if (qtyInput) {
                        qtyInput.max = String(maxQty);
                        qtyInput.value = '1';
                    }
                }
            }
            if (stepper) stepper.hidden = qty <= 0 || outOfStock;
            const valueEl = $('[data-cart-qty]', control);
            if (valueEl) {
                const nextText = persianDigits(qty);
                const changed = valueEl.textContent !== nextText;
                valueEl.textContent = nextText;
                if (changed && qty > 0) {
                    valueEl.classList.remove('is-bumped');
                    void valueEl.offsetWidth;
                    valueEl.classList.add('is-bumped');
                }
            }
            const incInput = $('form[data-cart-step-form="inc"] input[name="quantity"]', control);
            if (incInput) incInput.value = String(Math.min(maxQty, qty + 1));
            const decInput = $('form[data-cart-step-form="dec"] input[name="quantity"]', control);
            if (decInput) decInput.value = String(Math.max(0, qty - 1));
            const incBtn = $('[data-cart-inc]', control);
            if (incBtn) incBtn.disabled = qty >= maxQty;
            const decBtn = $('[data-cart-dec]', control);
            if (decBtn) {
                const isRemove = qty <= 1;
                decBtn.classList.toggle('is-remove', isRemove);
                decBtn.setAttribute('aria-label', isRemove ? 'حذف از سبد خرید' : 'کاهش تعداد');
            }
        });
    };

    // A chip updates only its product's control; simple products have no picker.
    $$('[data-variant-picker]').forEach((picker) => picker.addEventListener('click', (event) => {
        const chip = event.target instanceof Element ? event.target.closest('.variant-chip') : null;
        if (!chip || !picker.contains(chip)) return;
        const info = picker.closest('.product-info');
        const control = info && $('[data-cart-control]', info);
        if (!info || !control || control.dataset.busy === '1') return;
        $$('.variant-chip', picker).forEach((item) => {
            const active = item === chip;
            item.classList.toggle('is-active', active);
            item.setAttribute('aria-pressed', String(active));
        });
        const setText = (selector, text) => { const node = $(selector, info); if (node) node.textContent = text; };
        const stock = Math.max(0, Number.parseInt(chip.dataset.stock || '0', 10) || 0);
        const price = Math.max(0, Number(chip.dataset.price) || 0);
        const original = Math.max(0, Number(chip.dataset.origPrice) || 0);
        const discount = Math.max(0, Number.parseInt(chip.dataset.discount || '0', 10) || 0);
        const formatPrice = (value) => `${value.toLocaleString('fa-IR')} تومان`;
        setText('[data-variant-selected-label]', chip.dataset.label || '');
        setText('[data-variant-selected-option]', chip.dataset.optionName || '');
        setText('[data-product-price-now]', formatPrice(price));
        const oldPrice = $('[data-product-price-old]', info);
        if (oldPrice) { oldPrice.textContent = formatPrice(original); oldPrice.hidden = discount <= 0; }
        const discountBadge = $('[data-product-discount]', info);
        if (discountBadge) { discountBadge.textContent = `${persianDigits(discount)}٪ تخفیف`; discountBadge.hidden = discount <= 0; }
        setText('[data-product-sku]', chip.dataset.sku || '—');
        const stockNode = $('[data-product-stock]', info);
        if (stockNode) {
            stockNode.classList.toggle('stock--in', stock > 0);
            stockNode.classList.toggle('stock--out', stock <= 0);
            const stockText = $('[data-product-stock-text]', stockNode);
            if (stockText) stockText.textContent = stock <= 0 ? 'ناموجود' : (stock <= 3 ? `فقط ${persianDigits(stock)} عدد موجود` : 'موجود در انبار');
            const stockIcon = $('svg', stockNode);
            if (stockIcon) { stockIcon.hidden = stock <= 0; stockIcon.toggleAttribute('hidden', stock <= 0); }
        }
        const variantId = String(chip.dataset.variantId || '0');
        control.dataset.variantId = variantId;
        $$('input[name="variant_id"]', control).forEach((input) => { input.value = variantId; });
        syncProductCartControls(control.dataset.productId, chip.dataset.cartQty || '0', stock, variantId, true);
    }));

    document.addEventListener('submit', async (event) => {
        const form = event.target instanceof HTMLFormElement ? event.target : null;
        if (!form) return;

        if (form.matches('form[data-ajax-cart]')) {
            const control = form.closest('[data-cart-control]');
            const productId = String(control?.dataset.productId || form.elements.product_id?.value || '');
            const variantId = String(control?.dataset.variantId || form.elements.variant_id?.value || '0');
            if (form.dataset.submitting === '1' || control?.dataset.busy === '1') {
                event.preventDefault();
                return;
            }
            event.preventDefault();
            form.dataset.submitting = '1';
            const submitBtn = $('button[type="submit"]', form);
            if (productId && control) setProductControlsBusy(productId, true, variantId);
            else if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.classList.add('is-busy');
            }
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const contentType = response.headers.get('content-type') || '';
                if (!contentType.includes('application/json')) {
                    window.location.reload();
                    return;
                }
                const data = await response.json();
                if (typeof data.count === 'number') updateCartBadges(data.count);
                if (data.ok && typeof data.quantity === 'number' && (data.product_id || productId)) {
                    syncProductCartControls(data.product_id || productId, data.quantity, data.stock, String(data.variant_id ?? variantId));
                }
                showToast(
                    data.message || (data.ok ? 'محصول به سبد خرید اضافه شد.' : 'سبد خرید به‌روزرسانی نشد.'),
                    data.type || (data.ok ? 'success' : 'error'),
                    true
                );
            } catch (_) {
                showToast('ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.', 'error', true);
            } finally {
                delete form.dataset.submitting;
                if (productId && control) setProductControlsBusy(productId, false, variantId);
                else if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('is-busy');
                }
            }
            return;
        }

        if (form.matches('form[data-cart-step-form]')) {
            const control = form.closest('[data-cart-control]');
            const productId = String(control?.dataset.productId || form.elements.product_id?.value || '');
            const variantId = String(control?.dataset.variantId || form.elements.variant_id?.value || '0');
            if (!productId || form.dataset.submitting === '1' || control?.dataset.busy === '1') {
                event.preventDefault();
                return;
            }
            event.preventDefault();
            const direction = form.dataset.cartStepForm;
            const currentQty = Math.max(0, Number.parseInt(control?.dataset.currentQty || '0', 10) || 0);
            const maxQty = Math.max(1, Math.min(99, Number.parseInt(control?.dataset.stock || '1', 10) || 1));
            const targetQty = direction === 'inc' ? Math.min(maxQty, currentQty + 1) : Math.max(0, currentQty - 1);
            if (direction === 'inc' && targetQty === currentQty) {
                showToast(`حداکثر ${persianDigits(maxQty)} عدد از این محصول موجود است.`, 'error', true);
                return;
            }
            form.dataset.submitting = '1';
            setProductControlsBusy(productId, true, variantId);
            try {
                const body = new FormData(form);
                body.set('quantity', String(targetQty));
                const response = await fetch(form.action, {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const contentType = response.headers.get('content-type') || '';
                if (!contentType.includes('application/json')) {
                    window.location.reload();
                    return;
                }
                const data = await response.json();
                if (typeof data.count === 'number') updateCartBadges(data.count);
                if (typeof data.quantity === 'number') {
                    syncProductCartControls(data.product_id || productId, data.quantity, data.stock, String(data.variant_id ?? variantId));
                }
                showToast(
                    data.message || (data.ok ? 'تعداد کالا به‌روزرسانی شد.' : 'به‌روزرسانی تعداد انجام نشد.'),
                    data.type || (data.ok ? 'success' : 'error'),
                    true
                );
            } catch (_) {
                showToast('ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.', 'error', true);
            } finally {
                delete form.dataset.submitting;
                setProductControlsBusy(productId, false, variantId);
            }
            return;
        }

        if (form.matches('form.wishlist-toggle-form') && !/\/wishlist\/?$/.test(window.location.pathname)) {
            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }
            event.preventDefault();
            form.dataset.submitting = '1';
            const submitBtn = $('button[type="submit"]', form);
            if (submitBtn) submitBtn.disabled = true;
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const contentType = response.headers.get('content-type') || '';
                if (!contentType.includes('application/json')) {
                    window.location.reload();
                    return;
                }
                const data = await response.json();
                if (data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }
                if (data.ok && typeof data.saved === 'boolean') {
                    const pid = String(data.product_id || form.elements.product_id?.value || '');
                    const label = data.saved ? 'حذف از علاقه‌مندی‌ها' : 'افزودن به علاقه‌مندی‌ها';
                    $$('form.wishlist-toggle-form').forEach((otherForm) => {
                        if (String(otherForm.elements.product_id?.value || '') !== pid) return;
                        const btn = $('button.wishlist-toggle', otherForm);
                        if (!btn) return;
                        btn.classList.toggle('is-saved', data.saved);
                        btn.setAttribute('aria-pressed', String(data.saved));
                        btn.setAttribute('aria-label', label);
                        btn.setAttribute('title', label);
                    });
                }
                showToast(data.message || 'تغییرات ذخیره نشد.', data.type || (data.ok ? 'success' : 'error'));
            } catch (_) {
                showToast('ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.', 'error');
            } finally {
                delete form.dataset.submitting;
                if (submitBtn) submitBtn.disabled = false;
            }
        }
    });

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

    const filterDrawer = $('#catalogFilterDrawer');
    const filterOverlay = $('#catalogFilterOverlay');
    const filterOpenBtn = $('[data-filter-open]');
    const filterCloseBtn = $('[data-filter-close]', filterDrawer || document);
    const filterDesktop = window.matchMedia('(min-width: 900px)');
    const closeFilterDrawer = (restoreFocus = false) => {
        const wasOpen = !!filterDrawer?.classList.contains('is-open');
        filterDrawer?.classList.remove('is-open');
        filterDrawer?.removeAttribute('role'); filterDrawer?.removeAttribute('aria-modal');
        if (filterOverlay) filterOverlay.hidden = true;
        document.body.classList.remove('filter-open');
        filterOpenBtn?.setAttribute('aria-expanded', 'false');
        if (restoreFocus && wasOpen) filterOpenBtn?.focus();
    };
    const openFilterDrawer = () => {
        if (!filterDrawer || !filterOverlay || filterDesktop.matches) return;
        filterDrawer.classList.add('is-open'); filterDrawer.setAttribute('role', 'dialog'); filterDrawer.setAttribute('aria-modal', 'true');
        filterOverlay.hidden = false; document.body.classList.add('filter-open'); filterOpenBtn?.setAttribute('aria-expanded', 'true'); filterCloseBtn?.focus();
    };
    filterOpenBtn?.addEventListener('click', openFilterDrawer);
    filterCloseBtn?.addEventListener('click', () => closeFilterDrawer(true));
    filterOverlay?.addEventListener('click', () => closeFilterDrawer(true));
    filterDesktop.addEventListener('change', () => { if (filterDesktop.matches) closeFilterDrawer(); });
    const filterForm = $('[data-catalog-filter-form]');
    const priceFields = filterForm ? $$('input[name="min_price"], input[name="max_price"]', filterForm) : [];
    const enablePriceFields = () => priceFields.forEach((input) => { input.disabled = false; });
    filterForm?.addEventListener('submit', () => {
        priceFields.forEach((input) => { if (input.value.trim() === '') input.disabled = true; });
        window.setTimeout(enablePriceFields, 0);
    });
    window.addEventListener('pageshow', enablePriceFields);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeMenu(); closeSearch(); closeStory(); closeLoginModal(); closeFilterDrawer(true);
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
