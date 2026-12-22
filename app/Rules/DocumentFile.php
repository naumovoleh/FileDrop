<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Document;
use App\Services\DocxInspector;
use Closure;
use finfo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class DocumentFile implements ValidationRule
{
    public const int MAX_BYTES = 10 * 1024 * 1024;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('The upload failed. Choose the file again.');

            return;
        }

        $path = $value->getPathname();
        $size = filesize($path);
        if (! $size || $size > self::MAX_BYTES) {
            $fail('Choose a non-empty document up to 10 MiB.');

            return;
        }

        $name = $value->getClientOriginalName();
        if ($name !== $value->getClientOriginalPath() || mb_strlen($name) > 255
            || ! preg_match('~^[^\p{C}/\\\\:]+\\.(pdf|docx)$~iuD', $name)
            || ! preg_match('/[^.\p{Z}]/u', pathinfo($name, PATHINFO_FILENAME))) {
            $fail('Use a valid PDF or DOCX filename without path characters.');

            return;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $header = file_get_contents($path, false, null, 0, 5);
        $valid = match (strtolower($value->getClientOriginalExtension())) {
            'pdf' => $mime === Document::PDF && $header === '%PDF-',
            'docx' => in_array($mime, [Document::DOCX, 'application/zip'], true)
                && str_starts_with($header, "PK\x03\x04") && (new DocxInspector)->accepts($path),
            default => false,
        };

        if (! $valid) {
            $fail('The contents do not match a supported PDF or DOCX document.');
        }
    }
}
