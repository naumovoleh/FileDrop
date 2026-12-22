<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class DocumentDeletionService
{
    public function manual(string $id, ?string $owner): bool
    {
        $document = DB::transaction(function () use ($id, $owner): Document {
            $document = Document::findVisible($id, $owner, lock: true);
            $document->deletion_reason = 'manual';
            $document->save();

            return $document;
        });

        return $this->finish($document);
    }

    public function cleanup(string $id): bool
    {
        $document = DB::transaction(function () use ($id): ?Document {
            $document = Document::lockForUpdate()->find($id);
            if (! $document || $document->deletion_reason !== null) {
                return $document;
            }
            if ($document->expires_at->isAfter(now())) {
                return null;
            }

            $document->deletion_reason = 'expired';
            $document->save();

            return $document;
        });

        return ! $document || $this->finish($document);
    }

    private function finish(Document $document): bool
    {
        try {
            $this->removeFile($document);
            DB::transaction(function () use ($document): void {
                $pending = Document::whereNotNull('deletion_reason')->lockForUpdate()->find($document->id);
                if (! $pending) {
                    return;
                }

                $recipient = config('filedrop.recipient');
                if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Invalid notification recipient.');
                }
                DB::table('notification_outbox')->insert([
                    'event_id' => (string) Str::uuid(),
                    'document_id' => $pending->id,
                    'reason' => $pending->deletion_reason,
                    'recipient' => $recipient,
                    'deleted_at' => now(),
                ]);
                $pending->delete();
            }, attempts: 3);

            return true;
        } catch (Throwable $error) {
            Log::warning('Document deletion pending.', ['id' => $document->id, 'error' => $error::class]);

            return false;
        }
    }

    private function removeFile(Document $document): void
    {
        $disk = Storage::disk($document->disk);
        $path = $document->path();

        // Local file_exists() also returns false when the directory is inaccessible.
        if (config("filesystems.disks.{$document->disk}.driver") === 'local') {
            $folder = $disk->path(dirname($path));
            clearstatcache();
            if (! is_dir($folder) || ! is_readable($folder) || ! is_executable($folder)) {
                throw new RuntimeException('Private directory unavailable.');
            }
        }

        if (! $disk->delete($path) || $disk->exists($path)) {
            throw new RuntimeException('Unable to verify removal.');
        }
    }
}
