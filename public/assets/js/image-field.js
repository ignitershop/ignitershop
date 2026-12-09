/*
 * imageField: a picture field of an admin form
 * (IgniterShop\Shop\Views\Admin\_image_field).
 *
 * The path input (under "Advanced") is what the server stores. Choosing a
 * file shows it at once (a blob: preview) and the server stores it on save;
 * picking an uploaded picture from the list (loaded by htmx into
 * x-ref="library") writes its path; "Remove" empties both.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('imageField', () => ({
        isEmpty: true,
        blobUrl: '',

        init() {
            this.isEmpty = this.$refs.path.value.trim() === '';
        },

        destroy() {
            this.revoke();
        },

        chosen() {
            const file = this.$refs.file.files && this.$refs.file.files[0];

            if (!file) {
                return;
            }

            this.revoke();
            this.blobUrl = URL.createObjectURL(file);
            this.show(this.blobUrl);
            this.isEmpty = false;
        },

        pick(event) {
            const button = event.currentTarget;

            this.$refs.path.value = button.dataset.path || '';
            this.$refs.file.value = '';
            this.revoke();
            this.show(button.dataset.url || '');
            this.isEmpty = this.$refs.path.value === '';
            this.$refs.library.innerHTML = '';
        },

        clear() {
            this.$refs.path.value = '';
            this.$refs.file.value = '';
            this.revoke();
            this.show('');
            this.isEmpty = true;
        },

        typed() {
            this.isEmpty = this.$refs.path.value.trim() === '' && !(this.$refs.file.files && this.$refs.file.files.length > 0);
        },

        show(url) {
            const preview = this.$refs.preview;

            if (url === '') {
                preview.removeAttribute('src');
                preview.hidden = true;
                this.$refs.empty.hidden = false;

                return;
            }

            preview.src = url;
            preview.hidden = false;
            this.$refs.empty.hidden = true;
        },

        revoke() {
            if (this.blobUrl !== '') {
                URL.revokeObjectURL(this.blobUrl);
                this.blobUrl = '';
            }
        },
    }));
});
