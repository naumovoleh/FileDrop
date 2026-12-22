<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\DocumentDeletionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

final class CleanupDocuments extends Command
{
    protected $signature = 'documents:cleanup';

    protected $description = 'Remove expired documents and retry pending deletions';

    public function handle(DocumentDeletionService $deletions): int
    {
        $failed = 0;
        $candidates = Document::select('id')->where(function ($query): void {
            $query->whereNotNull('deletion_reason')->orWhere('expires_at', '<=', now());
        });

        foreach ($candidates->lazyById(100) as $document) {
            try {
                if (! $deletions->cleanup($document->id)) {
                    $failed++;
                }
            } catch (Throwable $error) {
                Log::error('Cleanup claim failed.', ['id' => $document->id, 'error' => $error::class]);
                $failed++;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
