<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Document;
use Illuminate\Foundation\Http\FormRequest;

final class RenameDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Hide foreign and expired IDs even when the submitted name is invalid.
        abort_unless(Document::visibleTo($this->session()->get('owner_id'), now())
            ->whereKey($this->route('id'))->exists(), 404);

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('display_name'))) {
            $this->merge(['display_name' => preg_replace('/^\p{Z}+|\p{Z}+$/uD', '', $this->input('display_name'))]);
        }
    }

    public function rules(): array
    {
        return [
            'display_name' => [
                'bail', 'required', 'string', 'max:150',
                'regex:~^[^\p{C}/\\\\:]+$~uD',
                'not_regex:~(?:\.|\.[a-z][a-z0-9]*)$~iD',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'display_name.regex' => 'Remove path separators and control characters.',
            'display_name.not_regex' => 'Enter the name without an extension or trailing dot.',
        ];
    }
}
