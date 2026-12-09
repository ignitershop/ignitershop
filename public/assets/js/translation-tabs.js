/*
 * translationTabs: the language tabs of a catalog form
 * (IgniterShop\Catalog\Views\Admin\partials\translations).
 *
 * The root carries the state the server worked out: every locale
 * (data-locales, default first), the ones with a translation or an error
 * (data-added) and the tab to open (data-active). A locale that is not
 * added keeps its fieldset disabled, so nothing is submitted for it;
 * removing one enables its translations_removed[] field instead.
 *
 * useSuggestion() copies a suggestion of the search result preview into
 * its field and fires `input`, so the preview refreshes.
 */
document.addEventListener('alpine:init', () => {
    const parse = (value, fallback) => {
        try {
            const parsed = JSON.parse(value || '');

            return Array.isArray(parsed) ? parsed : fallback;
        } catch {
            return fallback;
        }
    };

    window.Alpine.data('translationTabs', () => ({
        locales: [],
        added: [],
        active: '',
        removeConfirm: '',

        init() {
            const data = this.$el.dataset;

            this.locales = parse(data.locales, []);
            this.added = parse(data.added, this.locales.slice(0, 1));
            this.active = data.active || this.locales[0] || '';
            this.removeConfirm = data.removeConfirm || '';

            // A refreshed search preview: its suggestions are what an empty
            // field will become, so show them as the placeholders
            this.$el.addEventListener('htmx:afterSwap', (event) => {
                const found = event.target.querySelector('[data-seo-suggestions]');

                if (found === null) {
                    return;
                }

                const locale = found.getAttribute('data-locale');

                [['meta_title', 'data-title'], ['meta_description', 'data-description'], ['slug', 'data-slug']].forEach(([field, attribute]) => {
                    const input = document.getElementById('translations-' + locale + '-' + field);
                    const value = found.getAttribute(attribute) || '';

                    if (input && value !== '') {
                        input.placeholder = value;
                    }
                });
            });
        },

        get canAdd() {
            return this.locales.some((locale) => !this.added.includes(locale));
        },

        isAdded(locale) {
            return this.added.includes(locale);
        },

        isActive(locale) {
            return this.active === locale;
        },

        show(locale) {
            if (this.isAdded(locale)) {
                this.active = locale;
            }
        },

        add(locale) {
            if (!this.isAdded(locale)) {
                this.added = [...this.added, locale];
            }

            this.active = locale;

            // The first field of the new tab, once it is enabled and shown
            this.$nextTick(() => {
                const field = this.$root.querySelector('#translation-' + locale + ' input:not([type=hidden]), #translation-' + locale + ' textarea');

                if (field) {
                    field.focus();
                }
            });
        },

        async remove(locale) {
            if (locale === this.locales[0]) {
                return;
            }

            const ask = window.adminConfirm || ((message) => Promise.resolve(window.confirm(message)));

            if (this.removeConfirm !== '' && !(await ask(this.removeConfirm))) {
                return;
            }

            this.$root.querySelectorAll('#translation-' + locale + ' input:not([type=hidden]), #translation-' + locale + ' textarea').forEach((field) => {
                field.value = '';
            });
            this.added = this.added.filter((item) => item !== locale);
            this.active = this.locales[0];
        },

        useSuggestion(event) {
            const button = event.currentTarget;
            const field = document.getElementById(button.getAttribute('data-field') || '');

            if (field) {
                field.value = button.getAttribute('data-value') || '';
                field.dispatchEvent(new Event('input', { bubbles: true }));
                field.focus();
            }
        },
    }));
});
