'use strict';

const feedback = $('#feedback');

function errorMessage(xhr) {
    const messages = {
        404: 'File unavailable. Refresh My Files to see what’s still accessible.',
        413: 'Choose a smaller document. The limit is 10 MB.',
        419: 'Your session ended. Reload the page to start a new one.',
        429: 'Too many requests. Wait a minute and try again.',
        503: 'Storage is unavailable. Check My Files before trying again.',
    };
    return messages[xhr.status] || xhr.responseJSON?.message || 'Request failed. Check your connection and try again.';
}

function uploadForm(form) {
    const picker = $('#file');
    const maxBytes = Number(picker[0].dataset.maxBytes);
    const drop = $('#drop');
    const progress = $('progress');
    const submit = $(form).find('button');
    let busy = false;

    function select(files) {
        if (busy || !files.length) return;
        const candidate = files[0];
        let error = '';
        if (files.length > 1) error = 'Upload one document at a time.';
        else if (!/\.(pdf|docx)$/i.test(candidate.name)) error = 'Choose a PDF or DOCX file.';
        else if (!candidate.size) error = 'This file is empty. Choose another document.';
        else if (candidate.size > maxBytes) error = 'This file is too large. Choose a document up to 10 MB.';

        if (error) picker.val('');
        else picker[0].files = files;
        const selected = !error;
        drop.toggleClass('selected', selected);
        $('#instructions').prop('hidden', selected);
        $('#selection').text(selected ? candidate.name : '');
        $('#selected-size').text(selected ? fileSize(candidate.size) : '');
        $('label[for=file]').toggleClass('btn-light', selected).toggleClass('btn-primary', !selected)
            .find('span').text(selected ? 'Change file' : 'Choose file');
        submit.prop('hidden', !selected);
        picker.attr('aria-invalid', String(!!error));
        feedback.toggleClass('error', !!error).text(error);
    }

    function fileSize(bytes) {
        if (bytes >= 1_000_000) return Math.round(bytes / 10_000) / 100 + ' MB';
        if (bytes >= 1_000) return Math.round(bytes / 100) / 10 + ' kB';
        return bytes + ' bytes';
    }

    picker.on('change', event => select(event.target.files));
    $(document).on('dragover drop', event => event.preventDefault());
    drop.on('dragover', () => drop.toggleClass('dragging', !busy))
        .on('dragleave', event => {
            if (!drop[0].contains(event.relatedTarget)) drop.removeClass('dragging');
        })
        .on('drop', event => {
            drop.removeClass('dragging');
            select(event.originalEvent.dataTransfer.files);
        });

    $(form).on('submit', event => {
        event.preventDefault();
        if (busy || !picker[0].files.length) return;
        busy = true;
        const data = new FormData(form);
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
        if (now >= Number(list.dataset.next) && !dialog.open) {
            clearInterval(timer);
            location.reload();
            return;
        }
        for (const time of times) {
            const left = Math.max(0, time.dataset.expires - now);
            const hours = Math.floor(left / 3600);
            const minutes = Math.floor(left / 60) % 60;
            const label = [
                hours && hours + 'h',
                minutes && minutes + 'm',
            ].filter(Boolean).join(' ') || left + 's';
            if (time.textContent !== label) {
                time.textContent = label;
                time.parentElement.classList.toggle('soon', left < 3600);
            }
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
        if (rename) $('#extension').text('.' + this.dataset.ext);
        $('#delete-notice').prop('hidden', rename).find('bdi').text(row.querySelector('h2').textContent);
        if (rename) dialog.removeAttribute('aria-describedby');
        else dialog.setAttribute('aria-describedby', 'delete-notice');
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
        input.prop('readOnly', true);
        $.ajax({
            url,
            method: rename ? 'PATCH' : 'DELETE',
            headers: { 'X-CSRF-TOKEN': $('meta[name=csrf-token]').attr('content'), Accept: 'application/json' },
            data: rename ? {display_name: input.val()} : {},
        }).done(() => location.reload()).fail(xhr => {
            $('#action-error').text(errorMessage(xhr));
            buttons.prop('disabled', false);
            input.prop('readOnly', false);
            if (rename) input.trigger('focus');
            busy = false;
        });
    });
}

window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
$('#upload').each((index, form) => uploadForm(form));
$('.files').each((index, list) => documentList(list));
