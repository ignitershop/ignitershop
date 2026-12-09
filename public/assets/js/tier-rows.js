/*
 * tierRows: the quantity prices of a variant in its admin form
 * (IgniterShop\Catalog\Views\Admin\variants\form). "Add" clones the row
 * template with the next free index; removing a row empties and drops it.
 * Rows left empty are ignored by the server.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('tierRows', () => ({
        next: 0,

        init() {
            this.next = this.$refs.rows.querySelectorAll('.tier-row').length;
        },

        add() {
            const html = this.$refs.template.innerHTML.replaceAll('__INDEX__', String(this.next));
            this.next += 1;
            this.$refs.rows.insertAdjacentHTML('beforeend', html);

            const row = this.$refs.rows.lastElementChild;
            const first = row ? row.querySelector('input') : null;

            if (first) {
                first.focus();
            }
        },

        remove(event) {
            const row = event.currentTarget.closest('.tier-row');

            if (row) {
                row.remove();
            }
        },
    }));
});
