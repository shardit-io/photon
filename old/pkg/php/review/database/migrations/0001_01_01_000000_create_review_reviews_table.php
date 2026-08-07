<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('subject_type');
            $table->uuid('subject_id');
            $table->string('author_name');
            $table->string('author_email')->nullable();
            $table->string('title')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->text('content');
            $table->json('meta')->nullable();
            $table->string('status')->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_reviews');
    }
};
