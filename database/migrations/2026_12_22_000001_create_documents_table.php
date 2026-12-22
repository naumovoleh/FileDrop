<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('owner_id');
            $table->string('disk', 64);
            $table->string('extension', 4);
            $table->string('original_name');
            $table->string('display_name');
            $table->unsignedInteger('size_bytes');
            $table->dateTime('uploaded_at');
            $table->dateTime('expires_at');
            $table->string('deletion_reason', 8)->nullable();
            $table->index(['owner_id', 'deletion_reason', 'uploaded_at', 'id'], 'documents_list');
            $table->index(['deletion_reason', 'expires_at', 'id'], 'documents_cleanup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
