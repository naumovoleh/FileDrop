<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UploadDocumentRequest;
use App\Models\Document;
use App\Services\DocumentUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class DocumentController extends Controller
{
    public function index(Request $request): View
    {
        $now = now()->startOfSecond();
        $visible = Document::visibleTo($request->session()->get('owner_id'), $now);
        $totals = (clone $visible)->selectRaw('COUNT(*) AS files, COALESCE(SUM(size_bytes), 0) AS bytes')->first();
        $documents = $visible->latest('uploaded_at')->orderByDesc('id')
            ->paginate(20, ['id', 'display_name', 'extension', 'size_bytes', 'expires_at'], total: (int) $totals->files);

        return view('documents', compact('documents', 'totals', 'now'));
    }

    public function store(UploadDocumentRequest $request, DocumentUploadService $uploads): JsonResponse
    {
        $document = $uploads->store($request->file('file'), $request->session()->get('owner_id'));

        return response()->json(['id' => $document->id], 201);
    }
}
