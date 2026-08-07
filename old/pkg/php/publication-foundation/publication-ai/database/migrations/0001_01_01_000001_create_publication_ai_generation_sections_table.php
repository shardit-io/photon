<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_ai_generation_sections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('generation_id')->index();
            $table->string('status', 64)->index();
            $table->unsignedInteger('position');
            $table->string('title');
            $table->text('summary')->nullable();
            $table->text('goal')->nullable();
            $table->unsignedInteger('target_words')->default(240);
            $table->longText('body')->nullable();
            $table->json('usage')->nullable();
            $table->json('costs')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->foreign('generation_id')
                ->references('id')
                ->on('publication_ai_generations')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_ai_generation_sections');
    }
};
