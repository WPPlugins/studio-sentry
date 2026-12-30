/* Studio Sentry › Studio Documents: price rows, PDF picker, add-a-document choice. */
jQuery(function ($) {
    // Price rows: add (copy the last row, emptied) and remove; names are renumbered.
    function renumber($table) {
        var name = $table.data('name');
        $table.find('tbody tr').each(function (i) {
            $(this).find('input, select').each(function () {
                this.name = this.name.replace(new RegExp('^' + name + '\\[\\d+\\]'), name + '[' + i + ']');
            });
        });
    }
    $(document).on('click', '.sentry-docs-row-add', function () {
        var $table = $('.sentry-docs-rows[data-name="' + $(this).data('for') + '"]');
        var $row = $table.find('tbody tr').last().clone();
        $row.find('input').val('');
        $row.find('select').val('month');
        $table.find('tbody').append($row);
        renumber($table);
        $row.find('input').first().trigger('focus');
    });
    $(document).on('click', '.sentry-docs-row-del', function () {
        var $table = $(this).closest('table');
        if ($table.find('tbody tr').length > 1) $(this).closest('tr').remove();
        else $(this).closest('tr').find('input').val('');
        renumber($table);
    });

    // PDF for a release form
    var frame;
    $(document).on('click', '.sentry-docs-pdf-pick', function (e) {
        e.preventDefault();
        if (!frame) {
            frame = wp.media({ title: 'Choose the PDF families print', button: { text: 'Use this PDF' }, library: { type: 'application/pdf' }, multiple: false });
            frame.on('select', function () {
                var a = frame.state().get('selection').first().toJSON();
                $('#sd-pdf').val(a.id);
                $('#sd-pdf-name').text(a.filename || a.title);
                $('.sentry-docs-pdf-clear').prop('hidden', false);
            });
        }
        frame.open();
    });
    $(document).on('click', '.sentry-docs-pdf-clear', function () {
        $('#sd-pdf').val('0');
        $('#sd-pdf-name').text('No PDF: families print the page itself.');
        $(this).prop('hidden', true);
    });

    // Add a document: the type follows the chosen option
    $('#sd-choice').on('change', function () { $('#sd-type').val($(this).find(':selected').data('type')); });
});
