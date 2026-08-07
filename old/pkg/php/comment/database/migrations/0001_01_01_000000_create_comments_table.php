<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('subject_type');
            $table->string('subject_id');
            $table->uuid('parent_id')->nullable()->index();
            $table->string('actor_type')->nullable();
            $table->string('actor_id')->nullable();
            $table->string('author_name')->nullable();
            $table->string('author_email')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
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
        Schema::dropIfExists('comments');
    }
};
