@extends('layout')
@section('title', 'Upload')
@section('content')
    <section class="upload mx-auto">
        <h1>Upload a document</h1>
        <p>Keep a file here for 24 hours, then it’s automatically deleted.</p>
        <form id="upload" action="/documents" method="post" enctype="multipart/form-data">
            @csrf
            <div class="drop text-center" id="drop">
                <svg class="upload-icon" viewBox="0 0 64 64" aria-hidden="true">
                    <path fill="#d5efe6" d="M10 21V12h18l6 6h20v32H10z"/>
                    <path fill="#fff" d="M5 24h54l-5 29H10z"/>
                    <path d="M32 46V31m-6 6 6-6 6 6"/>
                </svg>
                <h2 id="selection">Drop a document here</h2>
                <p id="limits">One PDF or DOCX, up to 10 MiB</p>
                <input class="visually-hidden" type="file" id="file" name="file" accept=".pdf,.docx" aria-describedby="limits">
                <label class="btn btn-primary" for="file">Choose file</label>
                <button class="btn btn-primary" type="submit" hidden>Upload file</button>
                <progress aria-label="Upload progress" max="100" value="0" hidden></progress>
            </div>
            <p id="feedback" role="status"></p>
        </form>
    </section>
@endsection
