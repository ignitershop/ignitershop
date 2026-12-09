/*
 * discountForm: the discount form (IgniterShop\Discounts\Views\Admin\form).
 *
 * Shows only the fields the chosen type and scope use: the percentage or
 * the amount, and the category or product picker. The hidden ones are
 * still submitted; the server ignores what the type and scope do not use.
 * Without JavaScript every field is shown.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('discountForm', () => ({
        type: '',
        scope: '',

        init() {
            const type = this.$root.querySelector('[name=type]');
            const scope = this.$root.querySelector('[name=scope]:checked');

            this.type = type ? type.value : '';
            this.scope = scope ? scope.value : 'order';
        },

        setType(event) {
            this.type = event.target.value;
        },

        setScope(event) {
            this.scope = event.target.value;
        },

        isType(value) {
            return this.type === value;
        },

        isScope(value) {
            return this.scope === value;
        },
    }));
});
