'use strict';

const feedback = $('#feedback');

$('#upload').on('submit', function (event) {
    event.preventDefault();
    const button = $(this).find('button').prop('disabled', true);
    $.ajax({
        url: this.action,
        method: 'POST',
        data: new FormData(this),
        contentType: false,
        processData: false,
        dataType: 'json',
    }).done(() => location.assign('/my-files'))
        .fail(xhr => feedback.text(xhr.responseJSON?.message || 'Upload failed. Try again.'))
        .always(() => button.prop('disabled', false));
});

$('.rename, .delete').on('click', function () {
    const rename = this.classList.contains('rename');
    const name = rename ? prompt('New name without extension', this.dataset.name) : null;
    if (rename ? name === null : !confirm('Permanently delete this file?')) return;

    const row = $(this).closest('article');
    row.find('button').prop('disabled', true);
    $.ajax({
        url: row.data('url'),
        method: rename ? 'PATCH' : 'DELETE',
        headers: { 'X-CSRF-TOKEN': $('meta[name=csrf-token]').attr('content'), Accept: 'application/json' },
        data: rename ? {display_name: name} : {},
    }).done(() => location.reload())
        .fail(xhr => feedback.text(xhr.responseJSON?.message || 'Operation failed. Refresh and retry.'))
        .always(() => row.find('button').prop('disabled', false));
});
