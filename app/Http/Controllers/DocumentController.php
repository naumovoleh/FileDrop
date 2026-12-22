<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\RenameDocumentRequest;
use App\Http\Requests\UploadDocumentRequest;
use App\Models\Document;
use App\Services\DocumentDeletionService;
use App\Services\DocumentUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DocumentController extends Controller
{
    public function index(Request $request): View
    {
        $now = now()->startOfSecond();
        // Both reads use the same InnoDB repeatable-read snapshot.
        [$totals, $documents] = DB::transaction(function () use ($request, $now): array {
            $visible = Document::visibleTo($request->session()->get('owner_id'), $now);
            $totals = (clone $visible)
                ->selectRaw('COUNT(*) AS files, COALESCE(SUM(size_bytes), 0) AS bytes, MIN(expires_at) AS next_expiry')
                ->first();
            $page = min(max(1, $request->integer('page')), max(1, (int) ceil($totals->files / 20)));
            $documents = $visible->latest('uploaded_at')->orderByDesc('id')
                ->paginate(20, ['id', 'display_name', 'extension', 'size_bytes', 'expires_at'], page: $page, total: (int) $totals->files);

            return [$totals, $documents];
        });

        return view('documents', compact('documents', 'totals', 'now'));
    }

    public function store(UploadDocumentRequest $request, DocumentUploadService $uploads): JsonResponse
    {
        $document = $uploads->store($request->file('file'), $request->session()->get('owner_id'));
        $request->session()->flash('notice', 'File uploaded.');

        return response()->json(['id' => $document->id], 201);
    }

    public function download(Request $request, string $id): StreamedResponse|Response
    {
        $document = Document::findVisible($id, $request->session()->get('owner_id'));
        try {
            $stream = Storage::disk($document->disk)->readStream($document->path());
        } catch (FilesystemException|InvalidArgumentException) {
            $stream = null;
        }
        if (! is_resource($stream)) {
            abort_if($request->expectsJson(), 503, 'File unavailable. Try again later.');

            return response()->view('download-unavailable', [], 503);
        }

        return response()->streamDownload(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $document->filename(), [
            'Content-Type' => $document->extension === 'pdf' ? Document::PDF : Document::DOCX,
            'Content-Length' => $document->size_bytes,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(RenameDocumentRequest $request, string $id): Response
    {
        DB::transaction(function () use ($request, $id): void {
            $document = Document::findVisible($id, $request->session()->get('owner_id'), lock: true);
            $document->display_name = $request->validated('display_name');
            $document->save();
        });

        $request->session()->flash('notice', 'File renamed.');

        return response()->noContent();
    }

    public function destroy(Request $request, string $id, DocumentDeletionService $deletions): Response
    {
        $done = $deletions->manual($id, $request->session()->get('owner_id'));
        $request->session()->flash('notice', $done ? 'File deleted.' : 'File hidden. Removal will retry automatically.');

        return response()->noContent($done ? 204 : 202);
    }
}
