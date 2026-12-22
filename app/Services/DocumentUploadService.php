<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class DocumentUploadService
{
    public function store(UploadedFile $file, string $owner): Document
    {
        $document = new Document;
        $document->id = (string) Str::uuid();
        $document->owner_id = $owner;
        $document->disk = config('filedrop.disk');
        $document->extension = strtolower($file->getClientOriginalExtension());
        $document->original_name = $file->getClientOriginalName();
        $document->display_name = pathinfo($document->original_name, PATHINFO_FILENAME);
        $document->size_bytes = filesize($file->getPathname());

        $inserting = false;
        try {
            $disk = Storage::disk($document->disk);
            if (! $disk->putFileAs('documents', $file, basename($document->path()), 'private')
                || $disk->size($document->path()) !== $document->size_bytes) {
                throw new RuntimeException('Incomplete write.');
            }

            $uploaded = now()->startOfSecond();
            $document->uploaded_at = $uploaded;
            $document->expires_at = $uploaded->copy()->addDay();
            $inserting = true;
            if (! DB::transaction(fn (): bool => $document->save())) {
                throw new RuntimeException('Metadata was not saved.');
            }

            return $document;
        } catch (Throwable $error) {
            Log::error('Document upload failed.', ['id' => $document->id, 'error' => $error::class]);
            $this->compensate($document, $inserting);
            abort(503, 'Upload failed. Check My Files before trying again.');
        }
    }

    private function compensate(Document $document, bool $inserting): void
    {
        try {
            // A lost commit acknowledgement can leave a valid row on the writer.
            if ($inserting && Document::onWriteConnection()->whereKey($document->id)->exists()) {
                return;
            }

            if (Storage::disk($document->disk)->delete($document->path())) {
                return;
            }
        } catch (Throwable) {
            // Keep the object if the database cannot establish its status.
        }

        Log::warning('Upload cleanup unresolved.', ['id' => $document->id]);
    }
}
