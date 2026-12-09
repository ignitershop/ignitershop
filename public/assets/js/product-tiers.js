/*
 * productTiers: quantity prices on the product page
 * (IgniterShop\Shop\Views\Shop\product, _tiers). The form carries, per variant,
 * the price per piece and its quantity tiers in cents (data-tiers); as the
 * quantity or the variant changes, a line says what one piece and the
 * whole quantity cost, e.g. "At 120 pcs: 0,70 € each, 84,00 € in total".
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('productTiers', () => ({
        quantity: 1,
        variant: 0,
        data: { net: false, variants: {} },
        template: '',
        money: null,

        init() {
            try {
                this.data = JSON.parse(this.$root.getAttribute('data-tiers') || '{}');
            } catch {
                this.data = { net: false, variants: {} };
            }

            this.template = this.$root.getAttribute('data-summary') || '';
            this.money = new Intl.NumberFormat(this.$root.getAttribute('data-locale') || 'sk', { style: 'currency', currency: 'EUR' });
            this.refresh();
        },

        // The chosen variant: a checked radio, or the only one
        refresh() {
            const checked = this.$root.querySelector('input[name="variant_id"]:checked, input[type="hidden"][name="variant_id"]');
            this.variant = checked ? Number(checked.value) : Number(Object.keys(this.data.variants)[0] || 0);
        },

        isVariant(id) {
            return this.variant === id;
        },

        // The chosen variant has quantity prices (the box hides otherwise)
        hasTiers() {
            const variant = this.data.variants ? this.data.variants[this.variant] : null;

            return Boolean(variant && variant.tiers.length > 0);
        },

        get summary() {
            const variant = this.data.variants[this.variant];
            const quantity = Math.max(1, Math.floor(Number(this.quantity) || 1));

            if (!variant) {
                return '';
            }

            let unit = variant.base;

            variant.tiers.forEach((tier) => {
                if (quantity >= tier.min) {
                    unit = tier.price;
                }
            });

            return this.template
                .replace('{0}', String(quantity))
                .replace('{1}', this.money.format(unit / 100))
                .replace('{2}', this.money.format((unit * quantity) / 100));
        },
    }));
});
