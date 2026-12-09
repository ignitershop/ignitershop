// An error response that carries a message for the page (for example the
// 429 of the cart's rate limit) says so with `X-Swap-Error: true`; swap it
// like a normal response instead of dropping it.
document.addEventListener('htmx:beforeSwap', (event) => {
    const xhr = event.detail && event.detail.xhr;

    if (xhr && xhr.status >= 400 && xhr.getResponseHeader('X-Swap-Error') === 'true') {
        event.detail.shouldSwap = true;
        event.detail.isError = false;
    }
});

// Boosted navigation (hx-boost) swaps only the <body>. Error pages (404,
// 500) come from CodeIgniter's exception handler, which skips the
// BoostBoundary filter, and htmx does not swap error responses, so the
// click would seem to do nothing. Load the page normally instead.
document.addEventListener('htmx:responseError', (event) => {
    const detail = event.detail;

    if (detail && detail.boosted && detail.pathInfo && detail.pathInfo.requestPath) {
        window.location.assign(detail.pathInfo.requestPath);
    }
});
