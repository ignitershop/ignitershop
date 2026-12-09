/*
 * Print pages of the admin (packing slips, pick list): the print button.
 * The page is opened in its own tab, without htmx or Alpine.
 */
document.querySelectorAll('[data-print]').forEach((button) => {
    button.addEventListener('click', () => window.print());
});
