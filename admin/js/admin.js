/**
 * CS Class Scheduler — Admin JS
 */
(function($) {
    'use strict';

    var api = {
        base: sentryAdmin.restUrl,
        nonce: sentryAdmin.nonce,

        request: function(method, endpoint, data) {
            return $.ajax({
                url: this.base + endpoint,
                method: method,
                data: method === 'GET' ? data : JSON.stringify(data),
                contentType: method === 'GET' ? undefined : 'application/json',
                beforeSend: function(xhr) {
                    xhr.setRequestHeader('X-WP-Nonce', api.nonce);
                }
            });
        },

        get: function(endpoint, data) { return this.request('GET', endpoint, data); },
        post: function(endpoint, data) { return this.request('POST', endpoint, data); },
        put: function(endpoint, data) { return this.request('PUT', endpoint, data); }
    };

    // ─── Registration status change ─────────────────────────────
    $(document).on('change', '.sentry-status-select', function() {
        var $select = $(this);
        var regId = $select.data('id');
        var newStatus = $select.val();
        var $row = $select.closest('tr');

        if (!confirm('Change status to ' + newStatus + '? An email notification will be sent.')) {
            $select.val($select.data('original'));
            return;
        }

        $select.prop('disabled', true);

        api.put('admin/registrations/' + regId, { status: newStatus })
            .done(function(res) {
                $select.data('original', newStatus);
                // Update badge
                var $badge = $row.find('.sentry-status-badge');
                $badge.attr('class', 'sentry-badge sentry-status-badge ' + newStatus.toLowerCase()).text(newStatus);
                showNotice('Status updated to ' + newStatus + '. Email sent.', 'success');
            })
            .fail(function(err) {
                $select.val($select.data('original'));
                showNotice('Failed to update status: ' + (err.responseJSON && err.responseJSON.message || 'Unknown error'), 'error');
            })
            .always(function() {
                $select.prop('disabled', false);
            });
    });

    // ─── Settings save ──────────────────────────────────────────
    $(document).on('submit', '#sentry-settings-form', function(e) {
        e.preventDefault();
        var $form = $(this);
        var $btn = $form.find('[type="submit"]');
        $btn.prop('disabled', true).val('Saving...');

        var data = {};
        $form.find('[name^="sentry_"]').each(function() {
            // 1.16.0: a checkbox counts only when ticked (.val() gives its value either way)
            if (this.type === 'checkbox' || this.type === 'radio') {
                if (!this.checked) { if (this.type === 'checkbox') data[$(this).attr('name').replace('sentry_', '')] = ''; return; }
            }
            data[$(this).attr('name').replace('sentry_', '')] = $(this).val();
        });
        var turnstileChanged = !!(data.turnstile_secret_key || data.turnstile_remove ||
            (data.turnstile_site_key !== undefined && data.turnstile_site_key !== $form.find('[name="sentry_turnstile_site_key"]').prop('defaultValue')));

        // Save via individual settings updates (using admin-ajax as a simple approach)
        $.ajax({
            url: sentryAdmin.ajaxUrl,
            method: 'POST',
            data: {
                action: 'sentry_save_settings',
                nonce: sentryAdmin.settingsNonce,
                settings: data
            }
        })
        .done(function(res) {
            if (res.success) {
                showNotice('Settings saved.', 'success');
                // 1.15.0: fields the server would not take (an invalid date, a window that closes before it opens)
                if (res.data && res.data.warnings && res.data.warnings.length) {
                    showNotice(res.data.warnings.join(' '), 'error');
                }
                // 1.16.0: the secret key box is never refilled; reload so the Turnstile status is current
                $form.find('[name="sentry_turnstile_secret_key"]').val('');
                if (turnstileChanged && !(res.data && res.data.warnings && res.data.warnings.length)) {
                    setTimeout(function () { window.location.reload(); }, 900);
                }
            } else {
                showNotice('Failed to save: ' + (res.data || 'Unknown error'), 'error');
            }
        })
        .fail(function() {
            showNotice('Failed to save settings.', 'error');
        })
        .always(function() {
            $btn.prop('disabled', false).val('Save Settings');
        });
    });

    // ─── Table filtering ────────────────────────────────────────
    $(document).on('change keyup', '.sentry-table-filter', function() {
        var $wrap = $(this).closest('.sentry-table-wrap');
        var filters = {};

        $wrap.find('.sentry-table-filter').each(function() {
            var col = $(this).data('col');
            var val = $(this).val().toLowerCase();
            // data-exact="1": the cell must equal the value (so "active" does not match "inactive") (1.10.1)
            if (val) filters[col] = { v: val, exact: String($(this).data('exact')) === '1' };
        });

        $wrap.find('table.sentry-table tbody tr').each(function() {
            var $row = $(this);
            var show = true;

            $.each(filters, function(col, val) {
                // data-col: the column's number, or a class name where add-ons can put columns before it (2.5.3)
                var $cell = col.charAt(0) === '.' ? $row.find('td' + col) : $row.find('td').eq(parseInt(col, 10));
                var cellText = $.trim($cell.text().toLowerCase());
                if (val.exact ? cellText !== val.v : cellText.indexOf(val.v) === -1) {
                    show = false;
                    return false;
                }
            });

            $row.toggle(show);
        });
    });

    // ─── Email template preview in a window (not a new tab) ─────
    var $modal = $('#sentry-preview-modal');
    function openPreview(src, title) {
        if (!$modal.length) return;
        $modal.find('#sentry-preview-title').text('Preview: ' + title);
        $modal.find('iframe').attr('src', src);
        $modal.prop('hidden', false);
        $('body').addClass('sentry-modal-open');
        $modal.find('.sentry-modal-close').trigger('focus');
    }
    function closePreview() {
        if (!$modal.length || $modal.prop('hidden')) return;
        $modal.prop('hidden', true);
        $modal.find('iframe').attr('src', 'about:blank');
        $('body').removeClass('sentry-modal-open');
    }
    $(document).on('click', '.sentry-preview-open', function(e) {
        e.preventDefault();
        openPreview($(this).data('src'), $(this).data('title') || '');
    });
    $(document).on('click', '#sentry-preview-modal [data-close]', closePreview);
    $(document).on('keydown', function(e) { if (e.key === 'Escape') closePreview(); });

    // ─── Notice helper ──────────────────────────────────────────
    function showNotice(message, type) {
        var $notice = $('<div class="sentry-notice ' + (type || 'info') + '"></div>').text(message);
        $('.sentry-admin-wrap h1').first().after($notice);
        setTimeout(function() { $notice.fadeOut(300, function() { $(this).remove(); }); }, 5000);
    }

    // 2.4.1: the REST helper and notice for other plugins' admin scripts that load after this one
    // (Studio Sentry Pro: CSV import, pre-registration reminders).
    window.SentryAdmin = { api: api, showNotice: showNotice };
})(jQuery);
