@extends('layout')
@section('title', 'Upload')
@section('content')
    <section class="upload mx-auto text-center">
        <h1>Upload a document</h1>
        <p id="retention">Files are automatically deleted after <strong>24 hours</strong>.</p>
        <form id="upload" action="/documents" method="post" enctype="multipart/form-data">
            @csrf
            <div class="drop" id="drop">
                <img src="/folder.svg" width="148" height="116" alt="">
                <div id="instructions">
                    <h2 class="d-none d-sm-block">Drag and drop your file here</h2>
                    <h2 class="d-sm-none">PDF or DOCX</h2>
                    <p id="limits">
                        <span class="d-none d-sm-inline">PDF or DOCX <span aria-hidden="true">·</span></span>
                        <span class="d-sm-none">One <span class="visually-hidden">PDF or DOCX</span> file</span> up to 10 MB
                    </p>
                </div>
                <div role="status">
                    <h2 id="selection" dir="auto"></h2>
                    <p id="selected-size"></p>
                </div>
                <div class="d-flex justify-content-center flex-wrap gap-2">
                    <input class="visually-hidden" type="file" id="file" name="file" data-max-bytes="{{ \App\Rules\DocumentFile::MAX_BYTES }}" accept=".pdf,.docx"
                           aria-describedby="limits retention feedback">
                    <label class="btn btn-primary" for="file"><x-icon name="browse"/> <span>Choose file</span></label>
                    <button class="btn btn-primary" type="submit" hidden><x-icon name="upload"/> Upload file</button>
                </div>
                <progress aria-label="Upload progress" max="100" value="0" hidden></progress>
                <p id="feedback" role="status"></p>
            </div>
        </form>
    </section>
@endsection
