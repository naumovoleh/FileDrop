'use strict';

const feedback = $('#feedback');

function errorMessage(xhr) {
    const messages = {
        404: 'File unavailable. Refresh My Files to see what’s still accessible.',
        413: 'Choose a smaller document. The limit is 10 MiB.',
        419: 'Your session ended. Reload the page to start a new one.',
        429: 'Too many requests. Wait a minute and try again.',
        503: 'Storage is unavailable. Check My Files before trying again.',
    };
    return messages[xhr.status] || xhr.responseJSON?.message || 'Request failed. Check your connection and try again.';
}

function uploadForm(form) {
    const picker = $('#file');
    const drop = $('#drop');
    const progress = $('progress');
    const submit = $(form).find('button');
    let file;
    let busy = false;

    function select(files) {
        if (busy || !files.length) return;
        const candidate = files[0];
        let error = '';
        if (files.length > 1) error = 'Upload one document at a time.';
        else if (!/\.(pdf|docx)$/i.test(candidate.name)) error = 'Choose a PDF or DOCX file.';
        else if (!candidate.size || candidate.size > 10485760) error = 'Choose a non-empty document up to 10 MiB.';

        file = error ? null : candidate;
        picker.val('');
        $('#selection').text(file ? file.name : 'Drop a document here');
        $('label[for=file]').text(file ? 'Change file' : 'Choose file').toggleClass('btn-light', !!file).toggleClass('btn-primary', !file);
        submit.prop('hidden', !file);
        feedback.toggleClass('error', !!error).text(error);
    }

    picker.on('change', event => select(event.target.files));
    $(document).on('dragover drop', event => event.preventDefault());
    drop.on('dragover', () => drop.addClass('dragging'))
        .on('dragleave drop', () => drop.removeClass('dragging'))
        .on('drop', event => select(event.originalEvent.dataTransfer.files));

    $(form).on('submit', event => {
        event.preventDefault();
        if (busy || !file) return;
        busy = true;
        const data = new FormData(form);
        data.set('file', file);
        picker.add(submit).prop('disabled', true);
        progress.val(0).prop('hidden', false);
        feedback.removeClass('error').text('Uploading…');

        $.ajax({
            url: form.action,
            method: 'POST',
            data,
            contentType: false,
            processData: false,
            dataType: 'json',
            xhr() {
                const xhr = $.ajaxSettings.xhr();
                xhr.upload.onprogress = event => {
                    if (!event.lengthComputable) return;
                    const percent = Math.floor(event.loaded / event.total * 100);
                    progress.val(percent);
                    feedback.text('Uploading ' + percent + '%');
                };
                xhr.upload.onload = () => {
                    progress.removeAttr('value');
                    feedback.text('Checking your document…');
                };
                return xhr;
            },
        }).done(() => location.assign('/my-files'))
            .fail(xhr => {
                feedback.addClass('error').text(errorMessage(xhr));
                progress.prop('hidden', true);
                picker.add(submit).prop('disabled', false);
                busy = false;
            });
    });
}

function documentList(list) {
    const started = Date.now();
    const times = list.querySelectorAll('time');
    const dialog = document.querySelector('dialog');
    const input = $('#display-name');
    const buttons = $('#action button');
    let url;
    let rename;
    let busy = false;

    function tick() {
        const now = Number(list.dataset.now) + Math.floor((Date.now() - started) / 1000);
        if (now >= Number(list.dataset.next)) {
            clearInterval(timer);
            location.reload();
            return;
        }
        for (const time of times) {
            const left = Math.max(0, time.dataset.expires - now);
            time.textContent = Math.floor(left / 3600) + 'h ' + Math.floor(left / 60) % 60 + 'm ' + left % 60 + 's';
        }
    }

    const timer = setInterval(tick, 1000);
    tick();

    $('.actions button').on('click', function () {
        const row = this.closest('article');
        url = row.dataset.url;
        rename = this.classList.contains('rename');
        $('#dialog-title').text(rename ? 'Rename file' : 'Delete file?');
        $('#rename-fields').prop('hidden', !rename);
        input.prop('disabled', !rename).val(this.dataset.name || '');
        $('.input-group-text').text('.' + this.dataset.ext);
        $('#delete-notice').prop('hidden', rename).text('Permanently delete “' + row.querySelector('h2').textContent + '”?');
        buttons.filter('[type=submit]').text(rename ? 'Save name' : 'Delete file')
            .toggleClass('btn-primary', rename).toggleClass('btn-danger', !rename);
        $('#action-error').empty();
        dialog.showModal();
        if (rename) input[0].select();
        else buttons[0].focus();
    });

    buttons.filter('[type=button]').on('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    $('#action').on('submit', event => {
        event.preventDefault();
        if (busy) return;
        busy = true;
        buttons.prop('disabled', true);
        $.ajax({
            url,
            method: rename ? 'PATCH' : 'DELETE',
            headers: { 'X-CSRF-TOKEN': $('meta[name=csrf-token]').attr('content'), Accept: 'application/json' },
            data: rename ? {display_name: input.val()} : {},
        }).done(() => location.reload()).fail(xhr => {
            $('#action-error').text(errorMessage(xhr));
            buttons.prop('disabled', false);
            busy = false;
        });
    });
}

window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
$('#upload').each((index, form) => uploadForm(form));
$('.files').each((index, list) => documentList(list));
