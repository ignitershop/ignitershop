/*
 * Product page gallery (Alpine CSP build: logic lives here, the markup only
 * names methods).
 *
 * Without JavaScript every thumbnail is a link to its full-size image.
 * With it, a thumbnail shows its image in the main slot; the arrows on the
 * main image, a swipe, and the arrow keys, Home and End on the thumbnails
 * move between images; choosing a variant shows that variant's image when
 * it has one. A click on the main image opens lightbox.js.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('productGallery', () => ({
        active: 0,
        slides: [],
        thumbs: [],

        init() {
            this.slides = Array.from(this.$root.querySelectorAll('[data-gallery-slide]'));
            this.thumbs = Array.from(this.$root.querySelectorAll('[data-gallery-thumb]'));

            // Hidden slides would load only when shown, so a swipe briefly
            // showed an empty frame: once the page has loaded, fetch them
            // quietly (the browser still picks the size from srcset)
            const preload = () => this.slides.forEach((slide) => {
                slide.querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; });
            });

            if (document.readyState === 'complete') {
                setTimeout(preload, 300);
            } else {
                window.addEventListener('load', preload, { once: true });
            }

            // The page's <main>, not the document: a boosted navigation
            // replaces it, and the listener goes with it.
            const page = this.$root.closest('main') ?? this.$root.parentElement;

            // Swipe on a touch screen
            const stage = this.$root.querySelector('[data-gallery-stage]');
            let startX = null;
            let swiped = false;

            stage?.addEventListener('pointerdown', (event) => {
                startX = event.pointerType === 'mouse' ? null : event.clientX;
            });
            stage?.addEventListener('pointerup', (event) => {
                if (startX !== null && Math.abs(event.clientX - startX) > 50) {
                    this.show((this.active + (event.clientX < startX ? 1 : -1) + this.slides.length) % this.slides.length);
                    swiped = true;
                }
                startX = null;
            });
            // A swipe is no click on the image: the viewer stays closed
            stage?.addEventListener('lightbox:open', (event) => {
                if (swiped) {
                    event.preventDefault();
                }
                swiped = false;
            });

            page.addEventListener('change', (event) => {
                const input = event.target;

                if (!(input instanceof HTMLInputElement) || input.name !== 'variant_id') {
                    return;
                }

                const index = this.slides.findIndex((slide) => slide.dataset.variantId === input.value);

                if (index !== -1) {
                    this.show(index);
                }
            });
        },

        previous() {
            this.show((this.active - 1 + this.slides.length) % this.slides.length);
        },

        next() {
            this.show((this.active + 1) % this.slides.length);
        },

        select(event) {
            event.preventDefault();
            this.show(Number(event.currentTarget.dataset.index));
        },

        navigate(event) {
            const last = this.thumbs.length - 1;
            const moves = {
                ArrowRight: this.active + 1,
                ArrowDown: this.active + 1,
                ArrowLeft: this.active - 1,
                ArrowUp: this.active - 1,
                Home: 0,
                End: last,
            };

            if (!(event.key in moves)) {
                return;
            }

            event.preventDefault();
            const index = Math.min(Math.max(moves[event.key], 0), last);
            this.show(index);
            this.thumbs[index].focus();
        },

        show(index) {
            if (!Number.isInteger(index) || index < 0 || index >= this.slides.length) {
                return;
            }

            this.active = index;
            this.slides.forEach((slide, i) => {
                slide.hidden = i !== index;
            });
            this.thumbs.forEach((thumb, i) => {
                thumb.setAttribute('aria-current', i === index ? 'true' : 'false');
            });
        },
    }));
});
