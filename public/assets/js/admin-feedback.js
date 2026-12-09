// Feedback while an admin htmx request runs and when it fails. Plain
// listeners on document, so they survive boosted swaps; no inline code (CSP).
//
// - The submit button that sent the request is disabled and aria-busy until
//   the answer arrives, so a slow action (a carrier API, an invoice) cannot
//   be sent twice.
// - <html> gets `admin-loading` while any request runs: a thin progress bar
//   at the top (admin-feedback.css).
// - A failed request adds an error toast from the #admin-toast-request-failed
//   template (Admin/Views/Layouts/_toasts). A boosted navigation that gets an
//   error page is left to htmx-boost.js, which loads that page normally.

(() => {
    const root = document.documentElement;
    const busy = new Map();
    let running = 0;

    const submitterOf = (detail) => {
        const elt = detail.elt;

        if (elt instanceof HTMLButtonElement) {
            return elt;
        }

        if (!(elt instanceof HTMLFormElement)) {
            return null;
        }

        const trigger = detail.requestConfig && detail.requestConfig.triggeringEvent;

        if (trigger && trigger.submitter instanceof HTMLButtonElement) {
            return trigger.submitter;
        }

        return elt.querySelector('button[type="submit"], button:not([type])');
    };

    document.addEventListener('htmx:beforeRequest', (event) => {
        running += 1;
        root.classList.add('admin-loading');

        const button = submitterOf(event.detail);

        if (button !== null && !button.disabled) {
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            busy.set(event.detail.elt, button);
        }
    });

    document.addEventListener('htmx:afterRequest', (event) => {
        running = Math.max(0, running - 1);

        if (running === 0) {
            root.classList.remove('admin-loading');
        }

        const button = busy.get(event.detail.elt);

        if (button !== undefined) {
            busy.delete(event.detail.elt);
            button.disabled = false;
            button.removeAttribute('aria-busy');
        }
    });

    const failed = (event) => {
        const template = document.getElementById('admin-toast-request-failed');
        const container = document.getElementById('admin-toasts');

        if (event.type === 'htmx:responseError' && event.detail.boosted) {
            return;
        }

        if (template instanceof HTMLTemplateElement && container !== null) {
            container.append(template.content.cloneNode(true));
        }
    };

    document.addEventListener('htmx:responseError', failed);
    document.addEventListener('htmx:sendError', failed);
})();
