/*
 * Storefront chrome (Alpine CSP build: logic lives here, the markup only
 * names properties and methods).
 *
 * siteHeader: the mobile menu of the header (IgniterShop\Shop\Views\Shop\_header).
 * The header's data-menu attribute says whether it is open; the CSS shows
 * the category and account navigation below the large breakpoint only
 * then. Escape closes it and returns focus to the button.
 *
 * Loading state: while any htmx request runs, <html> carries data-loading,
 * which shows a thin progress bar (resources/css/shop.css). <html> is not
 * swapped by a boosted navigation, so the flag survives it.
 */
// A request link in the product page's buy box (data-personalize-link, from
// a cell in the slot shop.product.buy) carries the chosen variant to the
// request form (one listener on the document, so it survives boosted page
// swaps; without JavaScript the form asks for the variant).
document.addEventListener('change', (event) => {
    const input = event.target;

    if (!(input instanceof HTMLInputElement) || input.name !== 'variant_id') {
        return;
    }

    const link = input.form?.querySelector('[data-personalize-link]');

    if (link) {
        link.href = `${link.dataset.base}?variant=${encodeURIComponent(input.value)}`;
    }
});

document.addEventListener('alpine:init', () => {
    // copyValue: copy buttons next to the payment details of the order page
    // (data-copy holds the plain value). The buttons sit in [data-copy-action]
    // wrappers that are hidden until Alpine runs, as without JavaScript there
    // is nothing to copy with; the details stay plain text. The root carries
    // the confirmation text (data-copied), announced in its status region.
    window.Alpine.data('copyValue', () => ({
        message: '',
        timer: null,
        delay: null,

        init() {
            this.$root.querySelectorAll('[data-copy-action]').forEach((element) => {
                element.hidden = false;
            });
            this.$root.querySelectorAll('[data-copy-status]').forEach((element) => {
                element.hidden = false;
            });
        },

        // Shows a message in the live region; cleared first, so the same text
        // is announced again on a second copy
        say(text) {
            this.message = '';
            window.clearTimeout(this.timer);
            window.clearTimeout(this.delay);
            this.delay = window.setTimeout(() => {
                this.message = text;
            }, 50);
            this.timer = window.setTimeout(() => {
                this.message = '';
            }, 3000);
        },

        copy(event) {
            const value = event.currentTarget.dataset.copy ?? '';
            const done = () => this.say(this.$root.dataset.copied ?? '');
            const fallback = () => {
                if (this.copyBySelection(value)) {
                    done();
                } else {
                    this.say(this.$root.dataset.failed ?? '');
                }
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(value).then(done, fallback);

                return;
            }

            fallback();
        },

        // The old way: select a temporary field and execCommand('copy'). The
        // focus goes back to where it was, also when the copy throws.
        copyBySelection(value) {
            const active = document.activeElement;
            const field = document.createElement('textarea');

            field.value = value;
            field.setAttribute('readonly', '');
            field.className = 'sr-only';
            document.body.appendChild(field);

            try {
                field.select();
                field.setSelectionRange(0, value.length);

                return document.execCommand('copy');
            } catch (error) {
                return false;
            } finally {
                field.remove();

                if (active instanceof HTMLElement) {
                    active.focus();
                }
            }
        },
    }));

    // qtyStepper: − and + around a number input (the product page). The
    // buttons are hidden until Alpine runs; the input works without them.
    // A change is dispatched like typing, so x-model and listeners follow.
    window.Alpine.data('qtyStepper', () => ({
        ready: false,

        init() {
            this.ready = true;
        },

        step(delta) {
            const input = this.$refs.input;
            const min = Number(input.min || 1);
            const max = Number(input.max || Infinity);
            const next = Math.min(max, Math.max(min, (Number(input.value) || min) + delta));

            input.value = String(next);
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        },

        dec() {
            this.step(-1);
        },

        inc() {
            this.step(1);
        },
    }));

    // rail: a row of cards that scrolls sideways (.rail, the home page).
    // The arrows move it by one screen of cards; they show only with
    // JavaScript and are disabled at either end.
    window.Alpine.data('rail', () => ({
        ready: false,
        atStart: true,
        atEnd: false,

        init() {
            this.ready = true;
            this.$nextTick(() => this.update());
        },

        update() {
            const track = this.$refs.track;

            if (!track) {
                return;
            }

            this.atStart = track.scrollLeft <= 4;
            this.atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
        },

        move(direction) {
            const track = this.$refs.track;
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            track.scrollBy({ left: direction * track.clientWidth * 0.8, behavior: reduce ? 'auto' : 'smooth' });
        },

        prev() {
            this.move(-1);
        },

        next() {
            this.move(1);
        },
    }));

    // The running band of the home page: the track is as long as the items
    // make it (at least a wide screen), so the duration of one run comes from
    // its measured width to keep the speed constant, whatever the number of
    // items (--marquee-duration, read by shop-marquee in storefront.css).
    window.Alpine.data('marquee', () => ({
        speed: 50,

        init() {
            const track = this.$refs.track;

            if (!track) {
                return;
            }

            const update = () => {
                const width = track.getBoundingClientRect().width;

                if (width > 0) {
                    this.$el.style.setProperty('--marquee-duration', `${(width / this.speed).toFixed(1)}s`);
                }
            };

            // observe() reports the size once at once, and again when the width
            // changes (a breakpoint, or a web font replacing the fallback font),
            // which retimes the running animation a little
            if ('ResizeObserver' in window) {
                new ResizeObserver(update).observe(track);
            } else {
                update();
            }
        },
    }));

    // heroSlides: the slideshow of the home page hero. One slide is shown
    // (data-active, faded by CSS). The active dot fills over data-interval
    // ms (a CSS animation) and its end moves to the next slide, so pausing
    // (pointer or focus inside, a touch) simply pauses the animation. No
    // automatic change for reduced motion or an interval of 0; arrows,
    // dots and a swipe always work. Only the first photo loads with the
    // page: the others wait in data-src / data-srcset (without JavaScript
    // only the first slide shows anyway) and load, together with the
    // next slide, once the page has loaded (a slide that is jumped to loads at once).
    window.Alpine.data('heroSlides', () => ({
        ready: false,
        current: 0,
        count: 0,
        paused: false,
        startX: null,

        init() {
            this.count = this.$root.querySelectorAll('[data-slide]').length;
            this.ready = this.count > 1;
            const interval = Number(this.$root.dataset.interval || 0);
            const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            if (this.ready && interval > 0 && !still) {
                // CSSOM, not a style attribute: allowed by the CSP
                this.$root.style.setProperty('--slide-ms', `${interval}ms`);
                this.$root.dataset.auto = 'true';
            }

            // No pre-loading on a saving data connection or without automatic change
            const saving = navigator.connection?.saveData === true;

            if (this.ready && !saving && this.$root.dataset.auto === 'true') {
                if (document.readyState === 'complete') {
                    this.warm();
                } else {
                    window.addEventListener('load', () => this.warm(), { once: true });
                }
            }
        },

        // Starts loading the photo of a slide
        load(index) {
            const slide = this.$root.querySelector(`[data-slide="${(index + this.count) % this.count}"]`);

            if (slide === null) {
                return;
            }

            slide.querySelectorAll('[data-srcset], [data-src]').forEach((element) => {
                if (element.tagName === 'IMG') {
                    element.setAttribute('loading', 'eager');
                }

                if (element.hasAttribute('data-srcset')) {
                    element.setAttribute('srcset', element.getAttribute('data-srcset'));
                    element.removeAttribute('data-srcset');
                }

                if (element.hasAttribute('data-src')) {
                    element.setAttribute('src', element.getAttribute('data-src'));
                    element.removeAttribute('data-src');
                }
            });
        },

        // The slide on show and the one that follows it
        warm() {
            this.load(this.current);
            this.load(this.current + 1);
        },

        get pausedState() {
            return this.paused ? 'true' : 'false';
        },

        isActive(index) {
            return this.current === index ? 'true' : 'false';
        },

        hiddenState(index) {
            return this.current === index ? 'false' : 'true';
        },

        tabState(index) {
            return this.current === index ? '0' : '-1';
        },

        currentState(index) {
            return this.current === index ? 'true' : 'false';
        },

        go(index) {
            this.current = (index + this.count) % this.count;
            this.warm();
        },

        next() {
            this.go(this.current + 1);
        },

        prev() {
            this.go(this.current - 1);
        },

        pause() {
            this.paused = true;
        },

        resume() {
            this.paused = false;
        },

        touchStart(event) {
            this.startX = event.changedTouches[0].clientX;
            this.paused = true;
        },

        touchEnd(event) {
            if (this.startX === null) {
                return;
            }

            const distance = event.changedTouches[0].clientX - this.startX;
            this.startX = null;
            this.paused = false;

            if (Math.abs(distance) > 40) {
                if (distance < 0) {
                    this.next();
                } else {
                    this.prev();
                }
            }
        },
    }));

    // couponToggle: opening "Have a coupon code?" (or getting it open after a
    // failed code) moves the focus into the code field.
    window.Alpine.data('couponToggle', () => ({
        focusCode() {
            if (this.$root.open && this.$refs.code) {
                this.$refs.code.focus();
            }
        },
    }));

    // checkoutForm: checks each field as the customer leaves it, with the
    // plain messages from data-msg-required / data-msg-invalid (the same as
    // the server's), and keeps the form from sending while something is
    // missing: the messages show, the summary at the top lists them and the
    // first field gets the focus. Fields hidden by the company switch or by
    // "deliver to this address" are skipped. The server checks again.
    window.Alpine.data('checkoutForm', () => ({
        zipPatterns: {},
        businessIds: {},

        init() {
            try {
                this.zipPatterns = JSON.parse(this.$root.dataset.zipPatterns || '{}');
            } catch {
                this.zipPatterns = {};
            }

            try {
                this.businessIds = JSON.parse(this.$root.dataset.businessIds || '{}');
            } catch {
                this.businessIds = {};
            }
        },

        // The company, tax and VAT id take the form of the billing country:
        // pattern, placeholder and message, '' being every other country
        businessIdFormat(country) {
            const formats = this.businessIds[country] || this.businessIds[''] || {};

            Object.keys(formats).forEach((name) => {
                const input = this.$root.querySelector(`[name="${name}"]`);
                const format = formats[name];

                if (!input) {
                    return;
                }

                if (typeof format.pattern === 'string') {
                    input.setAttribute('pattern', format.pattern);
                } else {
                    input.removeAttribute('pattern');
                }

                input.setAttribute('placeholder', format.example || '');
                input.dataset.msgInvalid = format.message || '';

                if ('touched' in input.dataset) {
                    this.check(input);
                }
            });
        },

        fields() {
            return [...this.$root.querySelectorAll('[data-check]')];
        },

        visible(el) {
            return el.getClientRects().length > 0 || el.closest('.check-row') !== null;
        },

        message(el) {
            if (!this.visible(el) || el.disabled) {
                return '';
            }

            if (el.type === 'checkbox') {
                return el.required && !el.checked ? (el.dataset.msgRequired || '') : '';
            }

            const value = el.value.trim();

            if (value === '') {
                return el.required ? (el.dataset.msgRequired || '') : '';
            }

            const pattern = el.getAttribute('pattern');
            const badPattern = pattern !== null && !new RegExp(`^(?:${pattern})$`).test(value);
            const badEmail = el.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value);

            return badPattern || badEmail ? (el.dataset.msgInvalid || el.dataset.msgRequired || '') : '';
        },

        show(el, text) {
            const box = document.getElementById(`${el.id}-error`);

            if (box) {
                box.textContent = text;
                box.hidden = text === '';
            }

            el.setAttribute('aria-invalid', text === '' ? 'false' : 'true');

            if (text === '' && el.type !== 'checkbox' && el.value.trim() !== '') {
                el.dataset.valid = 'true';
            } else {
                delete el.dataset.valid;
            }
        },

        check(el) {
            const text = this.message(el);
            this.show(el, text);

            return text;
        },

        // A field is checked when the customer leaves it, then live
        leave(event) {
            const el = event.target;

            if (el instanceof HTMLElement && el.hasAttribute('data-check') && (el.value || '').trim() !== '') {
                el.dataset.touched = '';
                this.check(el);
            }
        },

        type(event) {
            const el = event.target;

            if (el instanceof HTMLElement && el.hasAttribute('data-check') && 'touched' in el.dataset) {
                this.check(el);
            }
        },

        change(event) {
            const el = event.target;

            if (!(el instanceof HTMLElement)) {
                return;
            }

            // A new country: its flag, its postal code format and, for the
            // billing country, the format of the business ids
            if (el.hasAttribute('data-country')) {
                const flag = el.parentElement?.querySelector('[data-flag]');

                if (flag) {
                    flag.hidden = el.value === '';

                    if (el.value !== '') {
                        flag.src = `${flag.dataset.flag}${el.value.toLowerCase()}.svg`;
                    }
                }

                if (el.name === 'billing_country_code') {
                    this.businessIdFormat(el.value);
                }

                const zip = this.$root.querySelector(`[name="${el.name.replace('country_code', 'zip')}"]`);

                if (zip) {
                    zip.setAttribute('pattern', (this.zipPatterns[el.value] || this.zipPatterns[''] || '.*').replace(/^\^|\$$/g, ''));

                    if ('touched' in zip.dataset) {
                        this.check(zip);
                    }
                }
            }

            if (el.hasAttribute('data-check')) {
                el.dataset.touched = '';
                this.check(el);
            }
        },

        submit(event) {
            const problems = [];

            this.fields().forEach((el) => {
                el.dataset.touched = '';
                const text = this.check(el);

                if (text !== '') {
                    problems.push({ el, text });
                }
            });

            const summary = document.getElementById('checkout-summary-errors');

            if (problems.length === 0) {
                if (summary) {
                    summary.hidden = true;
                }

                return;
            }

            event.preventDefault();

            if (summary) {
                const list = summary.querySelector('[data-error-list]');
                const title = summary.querySelector('[data-error-count-text]');
                list.replaceChildren(...problems.map(({ el, text }) => {
                    const item = document.createElement('li');
                    const link = document.createElement('a');
                    link.href = `#${el.id}`;
                    link.className = 'underline underline-offset-2';
                    link.textContent = text;
                    item.append(link);

                    return item;
                }));

                if (title) {
                    // The server renders the sentence for 1, 2 and 5; the
                    // language's plural rules pick the form, the count goes in
                    const n = problems.length;
                    const form = new Intl.PluralRules(document.documentElement.lang || undefined).select(n);
                    const data = this.$root.dataset;
                    const text = { one: data.summaryOne, few: data.summaryFew, many: data.summaryMany }[form] || data.summaryOther || '';
                    title.textContent = text.replace(/\d+/, String(n));
                }

                summary.hidden = false;
            }

            const first = problems[0].el;
            first.focus({ preventScroll: true });
            first.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
        },
    }));

    window.Alpine.data('siteHeader', () => ({
        open: false,
        // The search row under the header, opened by the magnifier
        searchOpen: false,

        get searchState() {
            return this.searchOpen ? 'open' : 'closed';
        },

        get searchExpanded() {
            return this.searchOpen ? 'true' : 'false';
        },

        // A click outside the search row closes it (not the magnifier,
        // which toggles it itself)
        closeSearch(event) {
            if (this.searchOpen && !event.target.closest('[data-search-toggle]')) {
                this.searchOpen = false;
            }
        },

        toggleSearch() {
            this.searchOpen = !this.searchOpen;

            if (this.searchOpen) {
                this.$nextTick(() => this.$refs.search?.focus());
            }
        },
        // The header sticks to the top; once the page scrolls it gets
        // compact and casts a shadow (data-scrolled). The compact header is
        // shorter, which moves the scroll position (scroll anchoring) by up
        // to its difference in height, so the two thresholds lie further
        // apart than that: one threshold would flip the state on every frame
        // for a page resting near it. The compact header must stay less than
        // 56 px (64 - 8) shorter than the full one, or the loop is back
        scrolled: false,
        onScroll: null,
        // The menu button is out of view (scrolling down); never while the menu is open
        buttonHidden: false,
        lastY: 0,
        ticking: false,

        showButton() {
            this.buttonHidden = false;
        },

        get menuButtonState() {
            return this.buttonHidden && !this.open ? 'hidden' : 'shown';
        },

        init() {
            // A boosted page load replaces the header; the page scrolls again
            document.documentElement.removeAttribute('data-menu-open');
            this.$watch('open', (open) => document.documentElement.toggleAttribute('data-menu-open', open));
            const update = () => {
                this.ticking = false;

                const y = Math.max(0, window.scrollY);
                const atEnd = window.innerHeight + y >= document.documentElement.scrollHeight - 2;

                if (y > 64) {
                    this.scrolled = true;
                } else if (y < 8) {
                    this.scrolled = false;
                }

                // The floating menu button slides away while the page scrolls
                // down (past a threshold) and comes back on any scroll up, at
                // the top and at the end of the page. It never hides while it
                // is focused (tap, script, screen reader), so a focused control
                // is not moved away
                if (y <= 80 || atEnd || y < this.lastY - 4) {
                    this.buttonHidden = false;
                } else if (y > this.lastY + 4 && !this.$refs.menuButton?.matches(':focus')) {
                    this.buttonHidden = true;
                }

                this.lastY = y;
            };

            // At most one update per frame
            this.onScroll = () => {
                if (!this.ticking) {
                    this.ticking = true;
                    window.requestAnimationFrame(update);
                }
            };
            window.addEventListener('scroll', this.onScroll, { passive: true });
            this.lastY = Math.max(0, window.scrollY);
            this.onScroll();
        },

        destroy() {
            document.documentElement.removeAttribute('data-menu-open');
            window.removeEventListener('scroll', this.onScroll);
        },

        get scrollState() {
            return this.scrolled ? 'true' : 'false';
        },

        get menuState() {
            return this.open ? 'open' : 'closed';
        },

        get expanded() {
            return this.open ? 'true' : 'false';
        },

        toggle() {
            this.open = !this.open;
            this.buttonHidden = false;
        },

        close(event) {
            if (this.searchOpen) {
                this.searchOpen = false;
                // The first toggle that is shown (the other is hidden on this screen size or in the checkout)
                [...this.$root.querySelectorAll('[data-search-toggle]')].find((el) => el.offsetParent !== null)?.focus();

                return;
            }

            if (!this.open) {
                return;
            }

            this.open = false;

            if (event && event.key === 'Escape' && this.$refs.menuButton) {
                this.$refs.menuButton.focus();
            }
        },
    }));

    // navItem: a top category of the header menu with its subcategories.
    // On large screens they open in a panel: by the arrow button, or while
    // the pointer is over the item; Escape or a click elsewhere closes it.
    // In the mobile menu they are always listed below their parent (CSS).
    window.Alpine.data('navItem', () => ({
        open: false,
        // Opened by the pointer: a click on the arrow then keeps it open
        byHover: false,

        get openState() {
            return this.open ? 'true' : 'false';
        },

        get expanded() {
            return this.open ? 'true' : 'false';
        },

        toggle() {
            this.open = this.byHover ? true : !this.open;
            this.byHover = false;
        },

        hover(inside) {
            // Pointer only: touch screens open it with the button
            if (window.matchMedia('(hover: hover)').matches) {
                this.byHover = inside && !this.open;
                this.open = inside;
            }
        },

        close(refocus) {
            if (!this.open) {
                return;
            }

            this.open = false;

            if (refocus === true && this.$refs.toggle) {
                this.$refs.toggle.focus();
            }
        },
    }));
});

(() => {
    // Requests from inside [data-loading-quiet] (the live search) show no bar.
    const running = new Set();
    const root = document.documentElement;

    const update = () => {
        if (running.size > 0) {
            root.setAttribute('data-loading', '');
        } else {
            root.removeAttribute('data-loading');
        }
    };

    document.addEventListener('htmx:beforeRequest', (event) => {
        const { elt, xhr } = event.detail ?? {};

        if (!xhr || (elt instanceof Element && elt.closest('[data-loading-quiet]'))) {
            return;
        }

        running.add(xhr);
        update();
    });

    document.addEventListener('htmx:afterRequest', (event) => {
        running.delete(event.detail?.xhr);
        update();
    });
})();

(() => {
    // <details data-dropdown> (sort, price filter): a click elsewhere or
    // Escape closes it, and opening one closes the others.
    const closeAll = (except) => {
        document.querySelectorAll('details[data-dropdown][open]').forEach((details) => {
            if (details !== except && !details.contains(except)) {
                details.open = false;
            }
        });
    };

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target.closest('details[data-dropdown]') : null;
        closeAll(target);
    });

    // A dropdown open when htmx re-renders its part of the page (a filter
    // ticked inside it) opens again, so several values can be ticked in a row
    let reopen = [];

    document.addEventListener('htmx:beforeSwap', () => {
        reopen = [...document.querySelectorAll('details[data-dropdown-key][open]')].map((details) => details.dataset.dropdownKey);
    });

    document.addEventListener('htmx:afterSettle', () => {
        reopen.forEach((key) => {
            const details = document.querySelector(`details[data-dropdown-key="${CSS.escape(key)}"]`);

            if (details) {
                details.open = true;
            }
        });
        reopen = [];
    });

    // After the cart swaps itself, htmx puts the focus back on the control with
    // the same id. When that control is gone or disabled (a removed line, a
    // stepper button at its limit), move the focus to the line's quantity
    // field, or to the cart heading, so it does not fall to <body>
    let cartFocusId = '';

    document.addEventListener('htmx:beforeSwap', (event) => {
        const active = document.activeElement;

        cartFocusId = event.detail.target?.id === 'cart' && active instanceof HTMLElement && active.closest('#cart') ? active.id : '';
    });

    document.addEventListener('htmx:afterSettle', (event) => {
        if (event.detail.target?.id !== 'cart' || cartFocusId === '') {
            return;
        }

        const id = cartFocusId;

        cartFocusId = '';

        if (document.activeElement !== document.body) {
            return;
        }

        const line = /^qty-(?:dec|inc|remove)-(\d+)$/.exec(id);
        const target = (line ? document.getElementById(`qty-${line[1]}`) : null) ?? document.getElementById('cart-items');

        target?.focus({ preventScroll: true });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        const open = document.querySelector('details[data-dropdown][open]');

        if (open) {
            open.open = false;
            open.querySelector('summary')?.focus();
        }
    });
})();
