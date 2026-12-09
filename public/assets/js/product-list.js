/*
 * productBulk: the bulk actions of the admin product list
 * (IgniterShop\Catalog\Views\Admin\products\index).
 *
 * The row checkboxes belong to the bulk form (form="product-bulk"), which
 * shows once something is checked. The list is swapped by htmx when it is
 * filtered, paged or changed by a bulk action, so the count is taken
 * again after every swap.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('productBulk', () => ({
        selected: 0,
        label: '',

        init() {
            const form = this.$root.querySelector('#product-bulk');
            this.label = form ? form.getAttribute('data-label') || '' : '';

            this.$root.addEventListener('htmx:afterSwap', () => this.count());
        },

        get none() {
            return this.selected === 0;
        },

        get selectedLabel() {
            return this.label.replace('{0}', String(this.selected));
        },

        boxes() {
            return Array.from(this.$root.querySelectorAll('input[name="product_ids[]"]'));
        },

        count() {
            this.selected = this.boxes().filter((box) => box.checked).length;
        },

        toggleAll(event) {
            const checked = event.target.checked;
            this.boxes().forEach((box) => {
                box.checked = checked;
            });
            this.count();
        },

        clear() {
            this.boxes().forEach((box) => {
                box.checked = false;
            });
            this.$root.querySelectorAll('thead input[type=checkbox]').forEach((box) => {
                box.checked = false;
            });
            this.count();
        },
    }));

    // quickEdit: the small form in a cell of the list (products/_quick_edit).
    // Enter submits it as any form; Esc or the cross loads the row again,
    // which closes the form without saving.
    window.Alpine.data('quickEdit', () => ({
        cancel() {
            const url = this.$root.getAttribute('data-cancel-url');
            const row = this.$root.closest('tr');

            if (url && row && window.htmx) {
                window.htmx.ajax('GET', url, { target: row, swap: 'outerHTML' });
            }
        },

        save() {
            this.$root.requestSubmit();
        },
    }));
});
