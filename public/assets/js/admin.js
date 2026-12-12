// Admin layout behaviour. Plain listeners on document, so they keep working
// after a boosted navigation swaps the <body>; no inline code (CSP).
//
// tabler-theme.min.js (in <head>) applies the saved colour mode and folded
// sidebar from localStorage before the first paint; this file saves them.

(() => {
    const root = document.documentElement;

    const store = (key, value) => {
        try {
            localStorage.setItem(key, value);
        } catch {
            // Private mode: the choice lasts for this page only
        }
    };

    // Light / dark switch in the top bar
    document.addEventListener('click', (event) => {
        const toggle = event.target instanceof Element ? event.target.closest('[data-admin-theme]') : null;

        if (toggle === null) {
            return;
        }

        const theme = toggle.getAttribute('data-admin-theme') === 'dark' ? 'dark' : 'light';

        if (theme === 'dark') {
            root.setAttribute('data-bs-theme', 'dark');
        } else {
            root.removeAttribute('data-bs-theme');
        }

        store('tabler-theme', theme);
    });

    // The look of the dialog: danger (the default, for destructive actions) or
    // primary, and the label of the accept button.
    const dress = (dialog, options) => {
        const primary = options.tone === 'primary';
        const accept = dialog.querySelector('[data-confirm-accept]');

        dialog.querySelector('[data-confirm-status]').classList.toggle('bg-primary', primary);
        dialog.querySelector('[data-confirm-status]').classList.toggle('bg-danger', !primary);
        dialog.querySelectorAll('[data-confirm-icon]').forEach((icon) => {
            const shown = icon.getAttribute('data-confirm-icon') === (primary ? 'primary' : 'danger');

            icon.classList.toggle('d-none', !shown);
            icon.classList.toggle('d-inline-block', shown);
        });
        accept.classList.toggle('btn-primary', primary);
        accept.classList.toggle('btn-danger', !primary);
        accept.textContent = options.label || accept.getAttribute('data-default-label');
    };

    // Confirmation in the admin's own dialog (Admin/Views/Layouts/_confirm), not
    // the browser's box. Resolves true when the user accepts. Options:
    // { tone: 'danger' | 'primary', label: 'text of the accept button' }.
    const confirmDialog = (message, options = {}) => new Promise((resolve) => {
        const dialog = document.getElementById('admin-confirm');

        if (dialog === null || !window.tabler || !window.tabler.Modal) {
            resolve(window.confirm(message));

            return;
        }

        const accept = dialog.querySelector('[data-confirm-accept]');
        const modal = window.tabler.Modal.getOrCreateInstance(dialog);
        let accepted = false;

        const onAccept = () => {
            accepted = true;
            modal.hide();
        };

        dialog.querySelector('[data-confirm-message]').textContent = message;
        dress(dialog, options);
        // Focus must leave the dialog before it is hidden from assistive technology
        dialog.addEventListener('hide.bs.modal', () => {
            if (dialog.contains(document.activeElement)) {
                document.activeElement.blur();
            }
        }, { once: true });
        accept.addEventListener('click', onAccept);
        dialog.addEventListener('shown.bs.modal', () => accept.focus(), { once: true });
        dialog.addEventListener('hidden.bs.modal', () => {
            accept.removeEventListener('click', onAccept);
            resolve(accepted);
        }, { once: true });

        modal.show();
    });

    window.adminConfirm = confirmDialog;

    // Every hx-confirm, boosted forms included
    document.addEventListener('htmx:confirm', (event) => {
        if (!event.detail.question) {
            return;
        }

        // The element carrying hx-confirm may set the tone and the button label
        const elt = event.detail.elt instanceof Element ? event.detail.elt : null;
        const source = elt === null ? null : (elt.closest('[hx-confirm]') || elt);
        const options = source === null ? {} : {
            tone: source.getAttribute('data-confirm-tone') || 'danger',
            label: source.getAttribute('data-confirm-label') || '',
        };

        event.preventDefault();
        confirmDialog(event.detail.question, options).then((accepted) => {
            if (accepted) {
                event.detail.issueRequest(true);
            }
        });
    });

    // Tabler folds the sidebar into the hover variant, which overlays the
    // page when hovered; keep it a static rail.
    document.addEventListener('tabler:sidebar-folded', (event) => {
        const folded = Boolean(event.detail && event.detail.folded);

        if (folded) {
            root.setAttribute('data-bs-sidebar', 'folded');
        }

        store('tabler-sidebar', folded ? 'folded' : 'default');
    });

    // Focus on a toast that goes away returns to where it was before, or to
    // the main content, so a keyboard user does not start from the top again.
    let lastOutside = null;

    document.addEventListener('focusin', (event) => {
        if (event.target instanceof Element && !event.target.closest('.toast')) {
            lastOutside = event.target;
        }
    });

    const dismiss = (toast) => {
        const hadFocus = toast.contains(document.activeElement);

        toast.remove();

        if (!hadFocus) {
            return;
        }

        const target = lastOutside !== null && document.contains(lastOutside) ? lastOutside : document.querySelector('main, .page-wrapper');

        if (target instanceof HTMLElement) {
            if (!target.matches('a, button, input, select, textarea, [tabindex]')) {
                target.setAttribute('tabindex', '-1');
            }

            target.focus();
        }
    };

    // The close button hides the toast (Bootstrap); then it goes
    document.addEventListener('hidden.bs.toast', (event) => {
        if (event.target instanceof Element) {
            dismiss(event.target);
        }
    });

    const autohide = (toast) => {
        if (toast.hasAttribute('data-autohide-armed')) {
            return;
        }

        toast.setAttribute('data-autohide-armed', '');

        const delay = Number(toast.getAttribute('data-autohide')) || 5000;
        let timer = null;

        const start = () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => dismiss(toast), delay);
        };
        const pause = () => window.clearTimeout(timer);
        const resume = () => {
            if (!toast.matches(':hover') && !toast.contains(document.activeElement)) {
                start();
            }
        };

        toast.addEventListener('mouseenter', pause);
        toast.addEventListener('focusin', pause);
        toast.addEventListener('mouseleave', resume);
        toast.addEventListener('focusout', () => window.setTimeout(resume, 0));
        start();
    };

    const enhance = (element) => {
        // Names of the menu entries while the folded sidebar shows only icons
        if (window.tabler && window.tabler.Tooltip) {
            element.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((target) => {
                window.tabler.Tooltip.getOrCreateInstance(target);
            });
        }

        // Flash messages: a success or an info hides itself, an error stays
        // until closed. The timer waits while the pointer or the focus is on
        // the toast. An htmx answer adds the toast itself (_htmx_feedback), so
        // the element may be the toast.
        //
        // A live region announces what is added to it, not what it already
        // holds when the page appears, so the "Saved." the server rendered
        // after a redirect would stay silent. When the page brings its own
        // #admin-toasts, the success and info toasts in it are taken out and
        // put back after a short tick, which the screen readers announce.
        // Without JavaScript they simply stay as visible content. An error is
        // role="alert" and is announced on its own, so it stays where it is
        // and is not announced twice.
        const container = element.id === 'admin-toasts' ? element : element.querySelector('#admin-toasts');
        const held = container === null ? [] : Array.from(container.querySelectorAll(':scope > .toast[data-autohide]:not([role="alert"])'));

        held.forEach((toast) => toast.remove());

        if (held.length > 0) {
            window.requestAnimationFrame(() => window.setTimeout(() => {
                container.prepend(...held);
                held.forEach(autohide);
            }, 100));
        }

        const toasts = element.matches('.toast[data-autohide]') ? [element] : element.querySelectorAll('.toast[data-autohide]');

        toasts.forEach(autohide);
    };

    if (window.htmx) {
        // Runs for the first page and for every swapped fragment
        window.htmx.onLoad(enhance);
    } else {
        document.addEventListener('DOMContentLoaded', () => enhance(document.body));
    }

    // A boosted navigation leaves a tooltip of the old page behind
    document.addEventListener('htmx:beforeSwap', () => {
        document.querySelectorAll('.tooltip').forEach((tooltip) => tooltip.remove());
    });
})();
