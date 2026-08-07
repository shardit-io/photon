<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('views', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('subject_type');
            $table->string('subject_id');
            $table->string('actor_type');
            $table->string('actor_id');
            $table->unsignedInteger('visits_count')->default(1);
            $table->timestamp('first_viewed_at')->nullable()->index();
            $table->timestamp('last_viewed_at')->nullable()->index();
            $table->timestamps();

            $table->unique(
                ['subject_type', 'subject_id', 'actor_type', 'actor_id'],
                'views_subject_actor_unique'
            );
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('views');
    }
};
