/*
 * selectAll: a header checkbox that checks or unchecks every row checkbox
 * of the table inside the component, e.g. the shipments list
 * (IgniterShop\Orders\Views\Admin\shipments).
 *
 *     <form x-data="selectAll">
 *         <th><input type="checkbox" x-on:change="toggleAll($event)" aria-label="…"></th>
 *         <td><input type="checkbox" name="orders[]" value="…"></td>
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('selectAll', () => ({
        toggleAll(event) {
            const checked = event.target.checked;
            this.$root.querySelectorAll('tbody input[type=checkbox]').forEach((box) => {
                box.checked = checked;
            });
        },
    }));
});
