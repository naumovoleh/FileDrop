<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_outbox', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->uuid('document_id')->unique();
            $table->string('reason', 8);
            $table->string('recipient');
            $table->dateTime('deleted_at');
            $table->index(['deleted_at', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_outbox');
    }
};
