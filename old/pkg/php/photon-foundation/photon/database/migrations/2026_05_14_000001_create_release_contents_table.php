<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('release_contents', function (Blueprint $table): void {
            $table->uuid('release_id');
            $table->string('aggregate_type');
            $table->uuid('aggregate_id');
            $table->jsonb('summary');
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->unique(
                ['release_id', 'aggregate_type', 'aggregate_id'],
                'release_contents_identity_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_contents');
    }
};
