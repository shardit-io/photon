<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('subject_type');
            $table->string('subject_id');
            $table->string('actor_type');
            $table->string('actor_id');
            $table->string('value', 16);
            $table->timestamps();

            $table->unique(
                ['subject_type', 'subject_id', 'actor_type', 'actor_id'],
                'reactions_subject_actor_unique'
            );
            $table->index(['subject_type', 'subject_id', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reactions');
    }
};
