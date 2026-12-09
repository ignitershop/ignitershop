/*
 * productImages: the images of a product in the admin
 * (IgniterShop\Catalog\Views\Admin\products\edit, images tab).
 *
 * Adding: files are dropped on the upload area, picked, pasted (Ctrl+V)
 * or photographed on a phone. Each one shows a preview at once, is made
 * smaller in the browser when it is large (a phone photo of 4000 px and
 * 10 MB becomes 2560 px and about 1 MB, turned upright by its EXIF data),
 * and is sent with a progress bar. Files go one after another: every
 * verified POST regenerates the CSRF token, which comes back in
 * X-CSRF-TOKEN. The server answers with the image's card, which joins the
 * grid. It still checks and re-encodes every file itself.
 *
 * Arranging: the grid is an x-sort list; the first image is the main one.
 * A drop, or "make main", posts the order (htmx, no swap, a toast back).
 */
document.addEventListener('alpine:init', () => {
    const SENDABLE = ['image/jpeg', 'image/png', 'image/webp'];
    // Below this a file in a sendable format goes as it is
    const SMALL_ENOUGH = 3 * 1024 * 1024;

    window.Alpine.data('productImages', () => ({
        queue: [],
        over: false,
        busy: false,
        counter: 0,
        sortOptions: { animation: 150, ghostClass: 'image-card-ghost' },

        init() {
            this.onPaste = (event) => this.paste(event);
            document.addEventListener('paste', this.onPaste);
        },

        destroy() {
            document.removeEventListener('paste', this.onPaste);
            this.queue.forEach((item) => URL.revokeObjectURL(item.preview));
        },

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

        // Only while the images are on screen (their tab is open)
        paste(event) {
            if (this.$root.offsetParent === null || !event.clipboardData) {
                return;
            }

            const files = Array.from(event.clipboardData.files).filter((file) => file.type.startsWith('image/'));

            if (files.length > 0) {
                event.preventDefault();
                this.add(files);
            }
        },

        add(files) {
            Array.from(files).forEach((file) => {
                this.counter += 1;
                this.queue.push({
                    key: this.counter,
                    file,
                    name: file.name || 'image',
                    preview: URL.createObjectURL(file),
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
            URL.revokeObjectURL(item.preview);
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

        async upload(item) {
            item.progress = 1;
            let blob;

            try {
                blob = await this.prepare(item.file);
            } catch {
                item.error = this.$root.getAttribute('data-unsupported') || '';

                return;
            }

            await new Promise((resolve) => {
                const data = new FormData();
                const request = new XMLHttpRequest();

                data.append(this.csrfName(), this.csrfValue());
                data.append('image', blob, this.fileName(item.name, blob.type));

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
                        this.addCard(request.responseText);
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

        // A file larger than the longest side, or not JPEG, PNG or WebP, or
        // heavy, is redrawn (smaller) as JPEG; PNG keeps its transparency.
        // A JPEG, PNG or WebP that already fits goes as it is.
        async prepare(file) {
            const maxSide = Number(this.$root.getAttribute('data-max-side')) || 2560;
            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const longest = Math.max(bitmap.width, bitmap.height);

            if (SENDABLE.includes(file.type) && longest <= maxSide && file.size <= SMALL_ENOUGH) {
                bitmap.close();

                return file;
            }

            const scale = Math.min(1, maxSide / longest);
            const canvas = document.createElement('canvas');

            canvas.width = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);
            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            bitmap.close();

            const type = file.type === 'image/png' ? 'image/png' : 'image/jpeg';

            return new Promise((resolve, reject) => {
                canvas.toBlob((result) => (result ? resolve(result) : reject(new Error('encode'))), type, 0.9);
            });
        },

        fileName(name, type) {
            const base = name.replace(/\.[^.]+$/, '') || 'image';

            return base + (type === 'image/png' ? '.png' : type === 'image/webp' ? '.webp' : '.jpg');
        },

        // The card from the server: into the grid, then htmx and Alpine
        // wire up its forms and buttons.
        addCard(html) {
            const template = document.createElement('template');
            template.innerHTML = html.trim();
            const card = template.content.firstElementChild;

            if (!card) {
                return;
            }

            this.$refs.grid.appendChild(card);
            this.$refs.empty.hidden = true;

            if (window.htmx) {
                window.htmx.process(card);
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

        makeMain(event) {
            const card = event.currentTarget.closest('.image-card');

            if (card) {
                this.$refs.grid.prepend(card);
                this.saveOrder();
            }
        },

        saveOrder() {
            const ids = Array.from(this.$refs.grid.querySelectorAll('[data-image-id]')).map((card) => card.getAttribute('data-image-id'));

            this.$refs.order.value = ids.join(',');
            this.$refs.orderForm.requestSubmit();
        },
    }));
});
