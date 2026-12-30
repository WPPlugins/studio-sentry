/*
 * Cloudflare Turnstile for the Studio Sentry public forms (1.16.0).
 * Loaded only when Settings › Spam Protection has both keys. Cloudflare's api.js loads after this
 * file and calls sentryTurnstileLoaded() when it is ready.
 *
 *   var box = SentryTurnstile.mount(element, function (token) { ... });
 *   box.token()   the current token, '' until the check passes or after it expires
 *   box.reset()   ask for a new token (each token can be used once)
 *   box.remove()  take the widget off the page
 */
(function () {
    'use strict';
    var key = (window.sentryTurnstile && window.sentryTurnstile.siteKey) || '';
    var waiting = [];

    function ready() { return window.turnstile && typeof window.turnstile.render === 'function'; }
    function whenReady(fn) { if (ready()) fn(); else waiting.push(fn); }

    window.sentryTurnstileLoaded = function () {
        var list = waiting.splice(0);
        for (var i = 0; i < list.length; i++) list[i]();
    };

    var none = { token: function () { return ''; }, reset: function () {}, remove: function () {} };

    window.SentryTurnstile = {
        enabled: !!key,
        mount: function (el, onChange) {
            if (!key || !el) return none;
            var st = { token: '', id: null, gone: false };
            function set(t) { st.token = t || ''; if (onChange) onChange(st.token); }
            whenReady(function () {
                if (st.gone) return;
                st.id = window.turnstile.render(el, {
                    sitekey: key,
                    callback: set,
                    'expired-callback': function () { set(''); },
                    'error-callback': function () { set(''); },
                    'timeout-callback': function () { set(''); }
                });
            });
            return {
                token: function () { return st.token; },
                reset: function () { set(''); if (st.id !== null && ready()) window.turnstile.reset(st.id); },
                remove: function () { st.gone = true; if (st.id !== null && ready()) window.turnstile.remove(st.id); st.id = null; }
            };
        }
    };
})();
