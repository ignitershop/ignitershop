/*
 * Full-screen viewer for images and documents, in the shop and the admin.
 *
 * Any link with data-lightbox="<group>" opens it; links of the same group
 * are browsed with the arrows, the arrow keys or a swipe. The link's href
 * is what is shown (and what opens without JavaScript); data-caption is
 * an optional caption and data-note an optional notice shown over the
 * content (e.g. that an image is a rendering or edited with AI). A cancelable lightbox:open event on the link lets
 * a component keep it closed. Esc, the close button or a click beside the
 * content closes it, and focus goes back to the link.
 *
 * data-lightbox-type says how the href is shown (default image):
 * - image: the picture; a click zooms in at that point, a second one out;
 * - pdf: the browser's PDF viewer in a frame (the file must allow being
 *   framed by the shop, see IgniterShop\Media\Libraries\FileServer);
 * - video, audio: the native player;
 * - file: no preview, just its icon, name (data-name), size (data-size)
 *   and a download button.
 * data-download is the address that downloads it (a button in the bar);
 * an element marked data-lightbox-icon inside the link gives the icon the
 * file panel shows.
 *
 * The markup is the #lightbox-template in both layouts (translated labels);
 * clicks are caught on the document before htmx sees them, so links
 * swapped in by htmx work as well. Give the links hx-boost="false" anyway:
 * without this script they must stay plain links to the file.
 */
(() => {
    const TYPES = ['image', 'pdf', 'video', 'audio', 'file'];
    let state = null;

    function items(group) {
        return Array.from(document.querySelectorAll('[data-lightbox]')).filter((link) => link.dataset.lightbox === group);
    }

    function typeOf(link) {
        const type = link.dataset.lightboxType || 'image';

        return TYPES.includes(type) ? type : 'file';
    }

    function build() {
        const template = document.getElementById('lightbox-template');

        if (!template) {
            return null;
        }

        const dialog = template.content.firstElementChild.cloneNode(true);
        document.body.appendChild(dialog);

        const part = (name) => dialog.querySelector('[data-lightbox-' + name + ']');
        const view = {
            dialog,
            image: part('image'),
            frame: part('frame'),
            video: part('video'),
            audio: part('audio'),
            file: part('file'),
            fileIcon: part('file-icon'),
            fileName: part('file-name'),
            fileSize: part('file-size'),
            fileDownload: part('file-download'),
            stage: part('stage'),
            counter: part('counter'),
            caption: part('caption'),
            note: part('note'),
            open: part('open'),
            download: part('download'),
            prev: part('prev'),
            next: part('next'),
        };
        view.defaultIcon = view.fileIcon.firstElementChild ? view.fileIcon.firstElementChild.cloneNode(true) : null;

        part('close').addEventListener('click', () => dialog.close());
        view.prev.addEventListener('click', () => move(-1));
        view.next.addEventListener('click', () => move(1));
        view.image.addEventListener('click', zoom);

        // A click beside the content (on the stage or the backdrop) closes it
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog || event.target === view.stage) {
                dialog.close();
            }
        });

        dialog.addEventListener('keydown', (event) => {
            // A player seeks with the arrow keys itself
            if (event.target instanceof HTMLMediaElement) {
                return;
            }

            if (event.key === 'ArrowLeft') {
                event.preventDefault();
                move(-1);
            } else if (event.key === 'ArrowRight') {
                event.preventDefault();
                move(1);
            }
        });

        // Swipe left or right on a touch screen
        let startX = null;
        view.stage.addEventListener('pointerdown', (event) => {
            startX = event.pointerType === 'mouse' ? null : event.clientX;
        });
        view.stage.addEventListener('pointerup', (event) => {
            if (startX !== null && Math.abs(event.clientX - startX) > 50 && !view.image.classList.contains('is-zoomed')) {
                move(event.clientX < startX ? 1 : -1);
            }
            startX = null;
        });

        dialog.addEventListener('close', () => {
            const opener = state ? state.opener : null;
            stop(view);
            dialog.remove();
            state = null;
            document.documentElement.classList.remove('lightbox-open');

            if (opener && document.contains(opener)) {
                opener.focus();
            }
        });

        return view;
    }

    // Stops a playing video or audio and unloads a PDF before the next item
    function stop(view) {
        [view.video, view.audio].forEach((player) => {
            if (player && player.getAttribute('src')) {
                player.pause();
                player.removeAttribute('src');
                player.load();
            }
        });

        if (view.frame && view.frame.getAttribute('src')) {
            view.frame.removeAttribute('src');
        }
    }

    function showFile(view, link) {
        const icon = link.querySelector('[data-lightbox-icon]');

        const shown = icon ? icon.cloneNode(true) : (view.defaultIcon ? view.defaultIcon.cloneNode(true) : null);

        view.fileIcon.replaceChildren(...(shown ? [shown] : []));
        view.fileName.textContent = link.dataset.name || link.dataset.caption || '';
        view.fileSize.textContent = link.dataset.size || '';
        view.fileSize.hidden = !link.dataset.size;
        view.fileDownload.href = link.dataset.download || link.href;
    }

    function show(index) {
        const count = state.links.length;
        state.index = (index + count) % count;

        const link = state.links[state.index];
        const view = state.view;
        const type = typeOf(link);

        stop(view);
        view.image.classList.remove('is-zoomed');
        view.image.hidden = type !== 'image';
        view.frame.hidden = type !== 'pdf';
        view.video.hidden = type !== 'video';
        view.audio.hidden = type !== 'audio';
        view.file.hidden = type !== 'file';
        view.dialog.dataset.type = type;

        if (type === 'image') {
            view.image.src = link.href;
            view.image.alt = link.dataset.caption || link.querySelector('img')?.alt || '';
        } else {
            view.image.removeAttribute('src');
        }

        if (type === 'pdf') {
            view.frame.src = link.href;
            view.frame.title = link.dataset.caption || '';
        } else if (type === 'video') {
            view.video.src = link.href;
        } else if (type === 'audio') {
            view.audio.src = link.href;
        } else if (type === 'file') {
            showFile(view, link);
        }

        view.caption.textContent = link.dataset.caption || '';
        view.note.textContent = link.dataset.note || '';
        view.note.hidden = !link.dataset.note;
        view.open.href = link.href;
        view.open.hidden = type === 'file';
        view.download.hidden = !link.dataset.download;

        if (link.dataset.download) {
            view.download.href = link.dataset.download;
        }

        view.counter.textContent = count > 1 ? view.dialog.dataset.counter.replace('{0}', String(state.index + 1)).replace('{1}', String(count)) : '';
        view.prev.hidden = count < 2;
        view.next.hidden = count < 2;

        // Neighbouring images load in the background, so moving is instant
        [state.index - 1, state.index + 1].forEach((i) => {
            const neighbour = state.links[(i + count) % count];

            if (neighbour && neighbour !== link && typeOf(neighbour) === 'image') {
                new Image().src = neighbour.href;
            }
        });
    }

    function move(step) {
        if (state && state.links.length > 1) {
            show(state.index + step);
        }
    }

    function zoom(event) {
        const image = event.currentTarget;

        if (image.classList.contains('is-zoomed')) {
            image.classList.remove('is-zoomed');

            return;
        }

        const box = image.getBoundingClientRect();
        image.style.transformOrigin = ((event.clientX - box.left) / box.width) * 100 + '% ' + ((event.clientY - box.top) / box.height) * 100 + '%';
        image.classList.add('is-zoomed');
    }

    function open(link) {
        const links = items(link.dataset.lightbox);
        const view = build();

        if (!view) {
            return false;
        }

        state = { links, view, index: 0, opener: link };
        show(Math.max(0, links.indexOf(link)));
        document.documentElement.classList.add('lightbox-open');
        view.dialog.showModal();

        return true;
    }

    document.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('a[data-lightbox]') : null;

        // A new tab or window (Ctrl, Cmd, middle click) stays the browser's
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        // A component may keep it closed (e.g. the click ended a swipe)
        const allowed = link.dispatchEvent(new CustomEvent('lightbox:open', { bubbles: true, cancelable: true }));

        if (!allowed) {
            event.preventDefault();
            event.stopPropagation();

            return;
        }

        if (open(link)) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);
})();
