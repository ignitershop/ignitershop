/*
 * pageTabs: tabs of a long admin page, e.g. the product edit page, whose
 * sections are marked data-tab-panel. Without JavaScript they all show,
 * one below the other.
 *
 * The tab comes from the URL's #fragment, else from data-active (the server
 * remembers it after a redirect, which drops the fragment), else the
 * first one; switching updates the fragment without a history entry.
 *
 * Keyboard (WAI-ARIA tabs): only the active tab is in the tab order;
 * ←/→ move to the previous/next tab, Home/End to the first/last one, and
 * the tab opens as it gets the focus.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('pageTabs', () => ({
        active: '',

        init() {
            const ids = Array.from(this.$root.querySelectorAll('[data-tab-panel]')).map((panel) => panel.id);
            const fromHash = window.location.hash.slice(1);
            const fromServer = this.$root.getAttribute('data-active') || '';

            this.active = ids.includes(fromHash) ? fromHash : (ids.includes(fromServer) ? fromServer : (ids[0] || ''));
        },

        isActive(id) {
            return this.active === id;
        },

        tabIndex(id) {
            return this.active === id ? 0 : -1;
        },

        navigate(event) {
            const tabs = Array.from(this.$root.querySelectorAll('[role="tab"]'));
            const current = tabs.indexOf(event.target.closest('[role="tab"]'));

            if (current === -1) {
                return;
            }

            const targets = {
                ArrowLeft: (current - 1 + tabs.length) % tabs.length,
                ArrowRight: (current + 1) % tabs.length,
                Home: 0,
                End: tabs.length - 1,
            };

            if (!(event.key in targets)) {
                return;
            }

            event.preventDefault();
            const tab = tabs[targets[event.key]];
            this.show(tab.getAttribute('aria-controls'));
            tab.focus();
        },

        show(id) {
            this.active = id;
            window.history.replaceState(window.history.state, '', '#' + id);
        },
    }));
});
