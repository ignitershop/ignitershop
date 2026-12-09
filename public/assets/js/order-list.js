/*
 * orderBulk: the bulk bar of the admin order list
 * (IgniterShop\Orders\Views\Admin\index).
 *
 * The row checkboxes (order_ids[]) belong to the print form, which opens
 * packing slips or the pick list in a new tab; the status form takes them
 * with hx-include. The bar shows once something is checked. A bulk status
 * change swaps the table, so the count is taken again after every swap.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('orderBulk', () => ({
        selected: 0,
        label: '',

        init() {
            const bar = this.$root.querySelector('#order-bulk');
            this.label = bar ? bar.getAttribute('data-label') || '' : '';

            this.$root.addEventListener('htmx:afterSwap', () => this.count());
        },

        get none() {
            return this.selected === 0;
        },

        get selectedLabel() {
            return this.label.replace('{0}', String(this.selected));
        },

        boxes() {
            return Array.from(this.$root.querySelectorAll('input[name="order_ids[]"]'));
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
});
