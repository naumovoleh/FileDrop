@extends('layout')
@section('title', 'My Files')
@section('content')
    <p>{{ $totals->files }} files · {{ $totals->bytes }} bytes</p>
    @forelse ($documents as $document)
        <article class="border-top py-3" data-url="/documents/{{ $document->id }}">
            <strong>{{ $document->filename() }}</strong>
            <span>{{ $document->size_bytes }} bytes</span>
            <span>{{ $document->expires_at->timestamp - $now->timestamp }} seconds left</span>
            <a href="/documents/{{ $document->id }}/download">Download</a>
            <button type="button" class="rename" data-name="{{ $document->display_name }}">Rename</button>
            <button type="button" class="delete">Delete</button>
        </article>
    @empty
        <p>No files in this session.</p>
    @endforelse
    {{ $documents->links('pagination::bootstrap-5') }}
@endsection
