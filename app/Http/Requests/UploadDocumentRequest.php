<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\DocumentFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class UploadDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless($this->session()->has('owner_id'), 419);

        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['bail', 'required', 'file', new DocumentFile],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff(array_keys($this->allFiles()), ['file'])) {
                $validator->errors()->add('file', 'Upload one document at a time.');
            }
        });
    }
}
