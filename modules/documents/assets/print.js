/* Studio Sentry release forms: the "Print this form" button (2.4.10; was an inline onclick). */
document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('[data-sentry-print]')) window.print();
});
