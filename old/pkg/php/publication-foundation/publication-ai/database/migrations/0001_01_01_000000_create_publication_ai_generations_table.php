<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_ai_generations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('publication_id')->nullable()->index();
            $table->string('status', 64)->index();
            $table->string('outline_target')->nullable();
            $table->string('section_target')->nullable();
            $table->json('parameters')->nullable();
            $table->json('source_snapshot')->nullable();
            $table->json('outline')->nullable();
            $table->json('usage')->nullable();
            $table->json('costs')->nullable();
            $table->json('rich_content')->nullable();
            $table->longText('compiled_content')->nullable();
            $table->string('batch_id')->nullable()->index();
            $table->text('error')->nullable();
            $table->timestamp('outline_generated_at')->nullable();
            $table->timestamp('outline_approved_at')->nullable();
            $table->timestamp('generation_started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_ai_generations');
    }
};
