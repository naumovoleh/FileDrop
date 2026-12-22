@extends('layout')
@section('title', 'My Files')
@section('content')
    <p>{{ $totals->files }} files · {{ $totals->bytes }} bytes</p>
    @forelse ($documents as $document)
        <article class="border-top py-3">
            <strong>{{ $document->filename() }}</strong>
            <span>{{ $document->size_bytes }} bytes</span>
            <span>{{ $document->expires_at->timestamp - $now->timestamp }} seconds left</span>
        </article>
    @empty
        <p>No files in this session.</p>
    @endforelse
    {{ $documents->links('pagination::bootstrap-5') }}
@endsection
