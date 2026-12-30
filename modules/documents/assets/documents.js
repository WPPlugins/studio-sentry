/* [sentry_document] online release forms: send to the REST API and show the answer. */
(function () {
    'use strict';
    // 1.16.0: Cloudflare Turnstile when the studio has switched it on (turnstile.js may load after this file)
    function needCaptcha() { return !!(window.SentryTurnstile && window.SentryTurnstile.enabled); }

    document.querySelectorAll('.sentry-doc-form').forEach(function (form) {
        var msg = form.querySelector('.sentry-doc-msg');
        var btn = form.querySelector('button[type=submit]');
        var captcha = null;
        function mountCaptcha() {
            if (captcha || !needCaptcha()) return;
            captcha = window.SentryTurnstile.mount(form.querySelector('.sentry-doc-captcha'));
        }
        if (document.readyState === 'complete') mountCaptcha(); else window.addEventListener('load', mountCaptcha);

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var data = { doc: form.getAttribute('data-doc') };
            ['student_name', 'parent_name', 'email', 'phone', 'signature_name', 'website'].forEach(function (n) { data[n] = (form.elements[n] || {}).value || ''; });
            data.agree = form.elements.agree && form.elements.agree.checked ? 1 : 0;
            if (!data.student_name || !data.parent_name || !data.email || !data.signature_name || !data.agree) {
                msg.className = 'sentry-doc-msg err';
                msg.textContent = 'Please fill in every box marked * and tick the box to agree.';
                return;
            }
            mountCaptcha();
            if (needCaptcha() && !(captcha && captcha.token())) {
                msg.className = 'sentry-doc-msg err';
                msg.textContent = 'Please complete the security check above the button.';
                return;
            }
            data.turnstile_token = captcha ? captcha.token() : '';
            btn.disabled = true;
            msg.className = 'sentry-doc-msg';
            msg.textContent = 'Sending…';
            fetch(form.getAttribute('data-api'), { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
                .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                .then(function (res) {
                    if (res.ok && res.j.ok) {
                        msg.className = 'sentry-doc-msg ok';
                        msg.textContent = res.j.message;
                        form.querySelectorAll('input, button').forEach(function (el) { el.disabled = true; });
                        if (captcha) captcha.remove();
                    } else {
                        msg.className = 'sentry-doc-msg err';
                        msg.textContent = (res.j && res.j.message) || 'Something went wrong. Please try again.';
                        if (captcha) captcha.reset();   // a token works once
                        btn.disabled = false;
                    }
                })
                .catch(function () { msg.className = 'sentry-doc-msg err'; msg.textContent = 'Could not connect. Please try again.'; if (captcha) captcha.reset(); btn.disabled = false; });
        });
    });
})();
