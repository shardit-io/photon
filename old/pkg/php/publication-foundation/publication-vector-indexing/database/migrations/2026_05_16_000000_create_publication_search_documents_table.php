<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_search_documents', function (Blueprint $table): void {
            $table->uuid('publication_id')->primary();
            $table->string('entity_code')->nullable();
            $table->string('slug')->nullable();
            $table->string('status');
            $table->string('last_event_id');
            $table->unsignedInteger('aggregate_version')->default(0);
            $table->text('search_text')->nullable();
            $table->timestamps();
            $table->index(['status', 'slug'], 'publication_search_documents_status_slug_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_search_documents');
    }
};
