/*
 * copyText: a read-only field with a button that copies its value, e.g. a
 * feed URL. The root carries the button texts (data-copy, data-copied);
 * without JavaScript the field can still be selected and copied by hand.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('copyText', () => ({
        copied: false,

        get label() {
            return this.copied ? this.$root.dataset.copied : this.$root.dataset.copy;
        },

        copy() {
            const field = this.$refs.field;
            const done = () => {
                this.copied = true;
                window.setTimeout(() => {
                    this.copied = false;
                }, 2000);
            };

            field.select();

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(field.value).then(done, () => {});

                return;
            }

            if (document.execCommand('copy')) {
                done();
            }
        },
    }));
});
