/*
 * productDocuments: the documents of a product in the admin
 * (IgniterShop\Catalog\Views\Admin\products\edit, documents tab).
 *
 * Adding: files are dropped on the upload area or picked, then sent one
 * after another with a progress bar (every verified POST regenerates the
 * CSRF token, which comes back in X-CSRF-TOKEN). The server checks each
 * file by its content and answers with the document's row (201), which
 * joins the list, or the reason (422).
 *
 * Arranging: the list is an x-sort list; a drop posts the order (htmx, no
 * swap, a toast back). Title and the public switch save themselves.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('productDocuments', () => ({
        queue: [],
        over: false,
        busy: false,
        counter: 0,
        publicByDefault: true,
        sortOptions: { animation: 150, ghostClass: 'document-row-ghost' },

        dragOver() {
            this.over = true;
        },

        dragLeave() {
            this.over = false;
        },

        drop(event) {
            this.over = false;
            this.add(event.dataTransfer ? event.dataTransfer.files : []);
        },

        pick(event) {
            this.add(event.target.files || []);
            event.target.value = '';
        },

        add(files) {
            Array.from(files).forEach((file) => {
                this.counter += 1;
                this.queue.push({
                    key: this.counter,
                    file,
                    name: file.name || 'file',
                    progress: 0,
                    error: '',
                    done: false,
                });
            });

            this.process();
        },

        retry(item) {
            item.error = '';
            item.progress = 0;
            this.process();
        },

        dismiss(item) {
            this.queue = this.queue.filter((other) => other.key !== item.key);
        },

        async process() {
            if (this.busy) {
                return;
            }

            this.busy = true;

            for (;;) {
                const item = this.queue.find((candidate) => !candidate.done && candidate.error === '' && candidate.progress === 0);

                if (!item) {
                    break;
                }

                await this.upload(item);
            }

            this.busy = false;
        },

        upload(item) {
            item.progress = 1;

            return new Promise((resolve) => {
                const data = new FormData();
                const request = new XMLHttpRequest();

                data.append(this.csrfName(), this.csrfValue());
                data.append('is_public', this.publicByDefault ? '1' : '0');
                data.append('document', item.file, item.name);

                request.open('POST', this.$root.getAttribute('data-upload-url'));
                request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                request.upload.addEventListener('progress', (event) => {
                    if (event.lengthComputable) {
                        item.progress = Math.max(1, Math.round((event.loaded / event.total) * 100));
                    }
                });
                request.addEventListener('load', () => {
                    this.refreshCsrf(request.getResponseHeader('X-CSRF-TOKEN'));

                    if (request.status === 201) {
                        this.addRow(request.responseText);
                        item.done = true;
                        this.dismiss(item);
                    } else {
                        item.error = request.responseText || this.$root.getAttribute('data-failed') || '';
                    }

                    resolve();
                });
                request.addEventListener('error', () => {
                    item.error = this.$root.getAttribute('data-failed') || '';
                    resolve();
                });
                request.send(data);
            });
        },

        // The row from the server: into the list, then htmx wires up its forms
        addRow(html) {
            const template = document.createElement('template');
            template.innerHTML = html.trim();
            const row = template.content.firstElementChild;

            if (!row) {
                return;
            }

            this.$refs.list.appendChild(row);
            this.$refs.empty.hidden = true;

            if (window.htmx) {
                window.htmx.process(row);
            }
        },

        csrfName() {
            return this.$root.getAttribute('data-csrf-name') || '';
        },

        csrfValue() {
            const field = document.querySelector('input[name="' + this.csrfName() + '"]');

            return field ? field.value : '';
        },

        refreshCsrf(token) {
            if (!token) {
                return;
            }

            document.querySelectorAll('input[name="' + this.csrfName() + '"]').forEach((field) => {
                field.value = token;
            });
        },

        saveOrder() {
            const ids = Array.from(this.$refs.list.querySelectorAll('[data-document-id]')).map((row) => row.getAttribute('data-document-id'));

            this.$refs.order.value = ids.join(',');
            this.$refs.orderForm.requestSubmit();
        },
    }));
});
