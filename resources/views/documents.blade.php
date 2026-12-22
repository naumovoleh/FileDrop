@extends('layout')
@section('title', 'My Files')
@section('content')
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div>
            <h1>My Files</h1>
            <p id="totals" class="mb-0">{{ $totals->files }} {{ $totals->files === 1 ? 'file' : 'files' }} · <x-size :bytes="$totals->bytes"/> used</p>
        </div>
        @if ($totals->files)
            <a class="btn btn-primary" href="/"><x-icon name="plus"/> Upload file</a>
        @endif
    </div>
    <p id="feedback" role="status">{{ session('notice') }}</p>
    @if ($totals->files)
        <section class="files" aria-label="Documents" data-now="{{ $now->timestamp }}" data-next="{{ strtotime($totals->next_expiry) }}">
            <div class="headings" aria-hidden="true">
                <span>File name</span>
                <span>Size</span>
                <span>Time left</span>
                <span class="text-center">Actions</span>
            </div>
            @foreach ($documents as $document)
                <article data-url="/documents/{{ $document->id }}">
                    <span class="format {{ $document->extension }}" aria-hidden="true">
                        <x-icon name="document"/>{{ strtoupper($document->extension) }}
                    </span>
                    <h2 dir="auto">{{ $document->filename() }}</h2>
                    <div class="size"><x-size :bytes="$document->size_bytes"/></div>
                    <div class="remaining">
                        <x-icon name="clock"/>
                        <time datetime="{{ $document->expires_at->toIso8601ZuluString() }}" data-expires="{{ $document->expires_at->timestamp }}">
                            {{ $document->expires_at->timestamp - $now->timestamp }}s
                        </time>
                        <span>left</span>
                    </div>
                    <div class="actions">
                        <a href="/documents/{{ $document->id }}/download" title="Download" aria-label="Download {{ $document->filename() }}">
                            <x-icon name="download"/>
                        </a>
                        <button type="button" class="rename" title="Rename" aria-label="Rename {{ $document->filename() }}"
                                data-name="{{ $document->display_name }}" data-ext="{{ $document->extension }}">
                            <x-icon name="rename"/>
                        </button>
                        <button type="button" class="delete" title="Delete" aria-label="Delete {{ $document->filename() }}">
                            <x-icon name="delete"/>
                        </button>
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
                <p id="delete-notice">“<bdi></bdi>” will be permanently deleted. This can’t be undone.</p>
                <div id="rename-fields">
                    <label class="form-label" for="display-name">File name</label>
                    <div class="input-group">
                        <input id="display-name" name="display_name" class="form-control" maxlength="150" required
                               aria-describedby="extension action-error">
                        <span id="extension" class="input-group-text"></span>
                    </div>
                </div>
                <p id="action-error" role="alert"></p>
                <div class="d-flex justify-content-end flex-wrap gap-2 mt-4">
                    <button class="btn btn-light" type="button">Cancel</button>
                    <button class="btn" type="submit"></button>
                </div>
            </form>
        </dialog>
    @else
        <section class="empty text-center">
            <x-icon name="folder"/>
            <h2>No files yet</h2>
            <p>Upload a PDF or DOCX to keep it here for 24 hours.</p>
            <a class="btn btn-primary" href="/"><x-icon name="plus"/> Upload file</a>
        </section>
    @endif
@endsection
