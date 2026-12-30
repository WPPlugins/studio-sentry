/* Studio Sentry › Pages › Footer (1.9.0) */
jQuery(function ($) {
    var $form = $('#sentry-ft-form'), $cols = $('#sentry-ft-cols'), MAX_LINKS = 12;

    function showFields($col) {
        var type = $col.find('.sentry-ft-type').val();
        $col.attr('data-type', type);
        $col.find('.sentry-ft-f').each(function () {
            var on = (' ' + $(this).data('for') + ' ').indexOf(' ' + type + ' ') !== -1;
            $(this).toggle(on);
        });
        var menu = $col.find('.sentry-ft-source:checked').val() === 'menu';
        $col.find('.sentry-ft-menu').toggle(menu);
        $col.find('.sentry-ft-manual').toggle(!menu);
        var mode = $col.find('[data-k="logo_mode"]:checked').val();
        $col.find('.sentry-ft-logo-pick').toggle(mode !== 'none');
        $col.find('.sentry-ft-logo-choose').toggle(mode === 'custom');
        var $prev = $col.find('.sentry-ft-logo-prev'), src = mode === 'custom' ? $col.find('.sentry-ft-logo-url').val() : (mode === 'header' ? $prev.data('header') : '');
        $prev.html(src ? '<img src="' + String(src).replace(/"/g, '&quot;') + '" alt="">' : (mode === 'header' ? '<em>No header logo is set yet.</em>' : ''));
    }

    function showCount() {
        var n = parseInt($('#sentry-ft-columns').val(), 10) || 1;
        $cols.children('.sentry-ft-col').each(function (i) {
            $(this).toggle(i < n).find('.sentry-ft-num').text(i + 1);
        });
    }

    $cols.children('.sentry-ft-col').each(function () { showFields($(this)); });
    showCount();
    $('#sentry-ft-columns').on('change', showCount);
    $cols.on('change', '.sentry-ft-type, .sentry-ft-source, [data-k="logo_mode"]', function () { showFields($(this).closest('.sentry-ft-col')); });

    // Column order
    $cols.sortable({ handle: '.sentry-ft-col-head', items: '> .sentry-ft-col', update: showCount });
    $cols.find('.sentry-ft-links tbody').sortable({ handle: '.sentry-ft-grip', axis: 'y' });

    // Links
    $cols.on('click', '.sentry-ft-add', function () {
        var $tb = $(this).closest('.sentry-ft-manual').find('tbody');
        if ($tb.children().length >= MAX_LINKS) { alert('A column can hold up to ' + MAX_LINKS + ' links.'); return; }
        $tb.append('<tr><td class="sentry-ft-grip"><span class="dashicons dashicons-menu"></span></td>'
            + '<td><input type="text" data-l="label"></td><td><input type="text" data-l="url" placeholder="/page-name/"></td>'
            + '<td><input type="checkbox" data-l="new_tab" value="1"></td>'
            + '<td><button type="button" class="button-link sentry-ft-del" aria-label="Remove this link">&times;</button></td></tr>');
        $tb.children().last().find('input').first().trigger('focus');
    });
    $cols.on('click', '.sentry-ft-del', function () { $(this).closest('tr').remove(); });

    // Image
    var frame, $target;
    $cols.on('click', '.sentry-ft-logo-choose', function (e) {
        e.preventDefault();
        $target = $(this).closest('.sentry-ft-col');
        if (!frame) {
            frame = wp.media({ title: 'Choose the footer image', button: { text: 'Use this image' }, multiple: false, library: { type: 'image' } });
            frame.on('select', function () {
                var a = frame.state().get('selection').first().toJSON();
                $target.find('.sentry-ft-logo-url').val(a.url);
                showFields($target);
                var h = parseInt($target.find('[data-k="logo_h"]').val(), 10) || 90;
                $target.find('.sentry-ft-logo-dims').remove();
                if (a.width && a.height) {
                    $target.find('.sentry-ft-logo-prev').after('<span class="sentry-ft-logo-dims">This image: ' + a.width + ' &times; ' + a.height + ' pixels'
                        + (a.height < 2 * h ? '. <strong>Smaller than ' + (2 * h) + ' pixels tall</strong>, so it may look soft.' : ' &#10003;') + '</span>');
                }
            });
        }
        frame.open();
    });

    $('.sentry-ft-color').wpColorPicker();

    // Give every field its column number (columns and links may have been reordered).
    $form.on('submit', function () {
        $cols.children('.sentry-ft-col').each(function (i) {
            var base = 'sentry_footer[cols][' + i + ']';
            $(this).find('[data-k]').each(function () { $(this).attr('name', base + '[' + $(this).data('k') + ']'); });
            $(this).find('.sentry-ft-links tbody tr').each(function (j) {
                $(this).find('[data-l]').each(function () { $(this).attr('name', base + '[links][' + j + '][' + $(this).data('l') + ']'); });
            });
        });
    });
});
