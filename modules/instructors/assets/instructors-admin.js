/* Studio Sentry › Instructors: photo picker (Media Library). */
(function ($) {
    'use strict';
    var frame;
    $('#sentry-instr-photo-pick').on('click', function (e) {
        e.preventDefault();
        if (!frame) {
            frame = wp.media({ title: 'Choose the instructor\'s photo', button: { text: 'Use this photo' }, library: { type: 'image' }, multiple: false });
            frame.on('select', function () {
                var a = frame.state().get('selection').first().toJSON();
                var url = (a.sizes && (a.sizes.thumbnail || a.sizes.medium) || a).url;
                $('#sentry-instr-photo-id').val(a.id);
                $('#sentry-instr-photo').attr('src', url).show();
                $('#sentry-instr-photo-pick').text('Change photo');
                $('#sentry-instr-photo-clear').show();
            });
        }
        frame.open();
    });
    $('#sentry-instr-photo-clear').on('click', function (e) {
        e.preventDefault();
        $('#sentry-instr-photo-id').val('0');
        $('#sentry-instr-photo').attr('src', '').hide();
        $('#sentry-instr-photo-pick').text('Choose photo');
        $(this).hide();
    });
})(jQuery);
