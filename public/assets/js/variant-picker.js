/*
 * variantPicker: the compact variant picker on the product page
 * (IgniterShop\Shop\Views\Shop\_variant_picker). The radio inputs do the
 * choosing; this names the chosen value in the legend and shows the
 * chosen variant's stock and price.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('variantPicker', () => ({
        chosen: 0,

        init() {
            const checked = this.$root.querySelector('input[name="variant_id"]:checked');
            this.chosen = checked ? Number(checked.value) : 0;

            this.$root.addEventListener('change', (event) => {
                const input = event.target;

                if (!(input instanceof HTMLInputElement) || input.name !== 'variant_id') {
                    return;
                }

                this.chosen = Number(input.value);
                const legend = this.$root.querySelector('[data-picker-chosen]');

                if (legend) {
                    legend.textContent = input.dataset.value || '';
                }
            });
        },

        isChosen(id) {
            return this.chosen === id;
        },
    }));
});
