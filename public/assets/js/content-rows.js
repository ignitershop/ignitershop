/*
 * contentRows: the rows of a `lines` field in a content form
 * (IgniterShop\Shop\Views\Admin\_content_rows). "Add" clones the row
 * template with the next free index; rows move up and down in the DOM,
 * and the server reads them in the order they are sent. Removing a row
 * drops it; empty rows are ignored by the server.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('contentRows', () => ({
        next: 0,

        init() {
            this.next = this.$refs.rows.querySelectorAll('[data-content-row]').length;
        },

        add() {
            const html = this.$refs.template.innerHTML.replaceAll('__INDEX__', 'n' + String(this.next));
            this.next += 1;
            this.$refs.rows.insertAdjacentHTML('beforeend', html);

            const row = this.$refs.rows.lastElementChild;
            const first = row ? row.querySelector('input[type="text"]') : null;

            if (first) {
                first.focus();
            }
        },

        remove(event) {
            const row = event.currentTarget.closest('[data-content-row]');

            if (row) {
                row.remove();
            }
        },

        up(event) {
            const row = event.currentTarget.closest('[data-content-row]');
            const previous = row ? row.previousElementSibling : null;

            if (row && previous) {
                row.parentNode.insertBefore(row, previous);
                event.currentTarget.focus();
            }
        },

        down(event) {
            const row = event.currentTarget.closest('[data-content-row]');
            const following = row ? row.nextElementSibling : null;

            if (row && following) {
                row.parentNode.insertBefore(following, row);
                event.currentTarget.focus();
            }
        },
    }));
});
