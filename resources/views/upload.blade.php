@extends('layout')
@section('title', 'Upload')
@section('content')
    <p>One PDF or DOCX up to 10 MiB. Files expire after 24 hours.</p>
    <p>Access is tied to this browser session. Losing the session permanently ends access.</p>
    <form id="upload" action="/documents" method="post" enctype="multipart/form-data">
        @csrf
        <input type="file" name="file" accept=".pdf,.docx" required aria-label="Choose a document">
        <button class="btn btn-primary">Upload file</button>
    </form>
@endsection
