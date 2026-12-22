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
