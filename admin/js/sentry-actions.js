/**
 * Studio Sentry admin screens: small actions set with data attributes in the markup (2.4.10; they were
 * inline onclick/onsubmit/onchange attributes).
 *   data-sentry-confirm="Question?"   on a button or link: asks first; on a form: asks before it is sent
 *   data-sentry-autosubmit            on a select: sends its form when it changes
 *   data-sentry-href="URL"            on any element: opens the address when clicked
 *   data-sentry-nav="URL" data-sentry-nav-arg="name"   on a select: opens URL&name=value (or URL when empty)
 *   data-sentry-move-dir="up|down"    on a button: sets the form's sentry_move_dir field before it is sent
 *   data-sentry-busy-text="Text"      on a submit button: shows the text once clicked
 *   data-sentry-toggle-next           on a select: shows the next element only when "number" is chosen
 *   data-sentry-call="functionName"   on a button: calls window.functionName()
 */
(function () {
    'use strict';

    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-sentry-confirm]:not(form), [data-sentry-href], [data-sentry-move-dir], [data-sentry-busy-text], [data-sentry-call]');
        if (!el) return;
        if (el.hasAttribute('data-sentry-confirm') && el.tagName !== 'FORM') {
            if (!window.confirm(el.getAttribute('data-sentry-confirm'))) { e.preventDefault(); return; }
        }
        if (el.hasAttribute('data-sentry-href')) { window.location = el.getAttribute('data-sentry-href'); return; }
        if (el.hasAttribute('data-sentry-move-dir') && el.form && el.form.sentry_move_dir) {
            el.form.sentry_move_dir.value = el.getAttribute('data-sentry-move-dir');
        }
        if (el.hasAttribute('data-sentry-busy-text')) el.textContent = el.getAttribute('data-sentry-busy-text');
        if (el.hasAttribute('data-sentry-call')) {
            var fn = window[el.getAttribute('data-sentry-call')];
            if (typeof fn === 'function') fn();
        }
    });

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (form.hasAttribute && form.hasAttribute('data-sentry-confirm') && !window.confirm(form.getAttribute('data-sentry-confirm'))) {
            e.preventDefault();
        }
    });

    document.addEventListener('change', function (e) {
        var el = e.target;
        if (!el.hasAttribute) return;
        if (el.hasAttribute('data-sentry-autosubmit') && el.form) el.form.submit();
        if (el.hasAttribute('data-sentry-nav')) {
            var url = el.getAttribute('data-sentry-nav');
            window.location = el.value ? url + '&' + el.getAttribute('data-sentry-nav-arg') + '=' + encodeURIComponent(el.value) : url;
        }
        if (el.hasAttribute('data-sentry-toggle-next') && el.nextElementSibling) {
            el.nextElementSibling.style.display = el.value === 'number' ? '' : 'none';
        }
    });
})();
