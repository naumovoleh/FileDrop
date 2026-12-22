@extends('layout')
@section('title', 'My Files')
@section('content')
    <div class="d-flex align-items-center justify-content-between gap-2">
        <div>
            <h1>My Files</h1>
            <p id="totals" class="mb-0">{{ $totals->files }} {{ $totals->files === 1 ? 'file' : 'files' }} · <x-size :bytes="$totals->bytes"/> used</p>
        </div>
        <a class="btn btn-primary" href="/">Upload a file</a>
    </div>
    <p id="feedback" role="status">{{ session('notice') }}</p>
    @if ($totals->files)
        <section class="files" aria-label="Documents" data-now="{{ $now->timestamp }}" data-next="{{ strtotime($totals->next_expiry) }}">
            @foreach ($documents as $document)
                <article data-url="/documents/{{ $document->id }}">
                    <span class="format {{ $document->extension }}">{{ strtoupper($document->extension) }}</span>
                    <div class="details">
                        <h2>{{ $document->filename() }}</h2>
                        <x-size :bytes="$document->size_bytes"/> ·
                        <time datetime="{{ $document->expires_at->toIso8601ZuluString() }}" data-expires="{{ $document->expires_at->timestamp }}">
                            {{ $document->expires_at->timestamp - $now->timestamp }}s
                        </time> left
                    </div>
                    <div class="actions">
                        <a href="/documents/{{ $document->id }}/download">Download</a>
                        <button type="button" class="rename" data-name="{{ $document->display_name }}" data-ext="{{ $document->extension }}">Rename</button>
                        <button type="button" class="delete">Delete</button>
                    </div>
                </article>
            @endforeach
        </section>
        @if ($documents->hasPages())
            <nav class="d-flex align-items-center justify-content-between mt-4" aria-label="Pages">
                @if ($documents->previousPageUrl())<a href="{{ $documents->previousPageUrl() }}">Previous</a>@endif
                <span>Page {{ $documents->currentPage() }} of {{ $documents->lastPage() }}</span>
                @if ($documents->nextPageUrl())<a href="{{ $documents->nextPageUrl() }}">Next</a>@endif
            </nav>
        @endif
        <dialog aria-labelledby="dialog-title">
            <form id="action">
                <h2 id="dialog-title"></h2>
                <p id="delete-notice"></p>
                <div id="rename-fields">
                    <label class="form-label" for="display-name">File name</label>
                    <div class="input-group">
                        <input id="display-name" name="display_name" class="form-control" maxlength="150" required>
                        <span class="input-group-text"></span>
                    </div>
                </div>
                <p id="action-error" role="alert"></p>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <button class="btn btn-light" type="button">Cancel</button>
                    <button class="btn" type="submit"></button>
                </div>
            </form>
        </dialog>
    @else
        <section class="empty text-center">
            <h2>No files in this session.</h2>
            <p class="mb-0">Your uploaded documents will appear here for 24 hours.</p>
        </section>
    @endif
@endsection
