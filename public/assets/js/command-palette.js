/*
 * commandPalette: the admin's Ctrl+K / Cmd+K palette in the top bar
 * (IgniterShop\Admin\Views\Admin\search\_palette).
 *
 * Ctrl+K or Cmd+K opens and closes it anywhere, / opens it when the focus
 * is not in a field. The input is a combobox over one listbox: the records
 * found by the server (htmx swaps them into #command-palette-results), then
 * the quick actions, filtered here as the user types. ↑/↓ move the active
 * option (aria-activedescendant), the pointer moves it too, Enter opens it
 * and Esc closes the dialog, giving the focus back to the trigger. Options
 * are links, so opening one is a normal boosted navigation.
 */
document.addEventListener('alpine:init', () => {
    // Case and accents do not matter: "objednavky" finds "Objednávky"
    const normalise = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();

    const isApple = () => {
        const platform = (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || '';

        return /mac|iphone|ipad|ipod/i.test(platform);
    };

    const inField = (target) => target instanceof Element
        && target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])') !== null;

    window.Alpine.data('commandPalette', () => ({
        shortcut: 'Ctrl K',
        query: '',
        active: -1,
        activeId: null,
        count: 0,
        loading: false,

        init() {
            this.shortcut = isApple() ? '⌘K' : 'Ctrl K';
        },

        // "Nothing found" only for a typed query that matched nothing
        get hideEmpty() {
            return this.count > 0 || this.loading || this.query.trim() === '';
        },

        onGlobalKey(event) {
            const key = typeof event.key === 'string' ? event.key.toLowerCase() : '';

            if (key === 'k' && (event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey) {
                event.preventDefault();

                if (this.isOpen()) {
                    this.close();
                } else {
                    this.open();
                }

                return;
            }

            if (key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey
                && !this.isOpen() && !inField(event.target) && document.querySelector('.modal.show') === null) {
                event.preventDefault();
                this.open();
            }
        },

        isOpen() {
            return this.$refs.dialog.open;
        },

        open() {
            if (!this.$refs.dialog.open) {
                this.$refs.dialog.showModal();
            }

            this.$refs.input.focus();
            this.$refs.input.select();
            this.filter();
        },

        close() {
            if (this.$refs.dialog.open) {
                this.$refs.dialog.close();
            }
        },

        // The dialog's close event, also after Esc handled by the browser
        closed() {
            if (this.$refs.trigger.isConnected) {
                this.$refs.trigger.focus();
            }
        },

        // A click on the backdrop lands on the <dialog> itself
        clickOutside(event) {
            if (event.target === this.$refs.dialog) {
                this.close();
            }
        },

        filter() {
            this.query = this.$refs.input.value;
            const words = normalise(this.query).split(/\s+/).filter((word) => word !== '');

            this.$refs.list.querySelectorAll('[data-palette-text]').forEach((item) => {
                const text = normalise(item.getAttribute('data-palette-text') || '');

                item.hidden = !words.every((word) => text.includes(word));
            });
            this.$refs.list.querySelectorAll('[data-palette-group]').forEach((group) => {
                group.hidden = group.querySelector('[role="option"]:not([hidden])') === null;
            });

            this.refresh();
        },

        // After a filter or new results: the first option is active
        refresh() {
            this.select(0);
        },

        options() {
            return Array.from(this.$refs.list.querySelectorAll('[role="option"]'))
                .filter((option) => !option.hidden && option.closest('[hidden]') === null);
        },

        select(index) {
            const options = this.options();

            this.count = options.length;
            this.active = options.length === 0 ? -1 : Math.max(0, Math.min(index, options.length - 1));

            this.$refs.list.querySelectorAll('[role="option"]').forEach((option) => {
                const on = options.indexOf(option) === this.active;

                option.classList.toggle('active', on);
                option.setAttribute('aria-selected', on ? 'true' : 'false');
            });

            const current = options[this.active];

            this.activeId = current ? current.id : null;

            if (current) {
                current.scrollIntoView({ block: 'nearest' });
            }
        },

        move(step) {
            const total = this.options().length;

            if (total > 0) {
                this.select((this.active + step + total) % total);
            }
        },

        onKey(event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                this.move(event.key === 'ArrowDown' ? 1 : -1);
            } else if (event.key === 'Enter' && !event.isComposing) {
                event.preventDefault();
                this.choose();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                this.close();
            }
        },

        // A click on the link: boosted by htmx like any other
        choose() {
            const option = this.options()[this.active];

            if (option) {
                option.click();
            }
        },

        hover(event) {
            const option = event.target instanceof Element ? event.target.closest('[role="option"]') : null;

            if (option === null) {
                return;
            }

            const index = this.options().indexOf(option);

            if (index !== -1 && index !== this.active) {
                this.select(index);
            }
        },

        loadingStarted() {
            this.loading = true;
        },

        loadingFinished() {
            this.loading = false;
        },
    }));
});
