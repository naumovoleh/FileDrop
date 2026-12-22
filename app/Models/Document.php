<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Table(keyType: 'string', incrementing: false, timestamps: false)]
final class Document extends Model
{
    public const string PDF = 'application/pdf';

    public const string DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    #[Scope]
    protected function visibleTo(Builder $query, ?string $owner, DateTimeInterface $at): void
    {
        $query->where('owner_id', $owner)->whereNull('deletion_reason')->where('expires_at', '>', $at);
    }

    public function path(): string
    {
        return "documents/{$this->id}.{$this->extension}";
    }

    public function filename(): string
    {
        return "{$this->display_name}.{$this->extension}";
    }
}
