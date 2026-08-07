<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vector_index_states', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('index_key', 120)->index();
            $table->string('subject_id', 191);
            $table->timestamp('source_updated_at')->nullable()->index();
            $table->timestamp('synced_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['index_key', 'subject_id'], 'vector_index_states_subject_unique');
        });

        Schema::create('vector_index_syncs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('index_key', 120)->index();
            $table->string('subject_id', 191);
            $table->string('operation', 16)->index();
            $table->string('status', 16)->default('pending')->index();
            $table->uuid('reservation_token')->nullable()->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('reserved_at')->nullable()->index();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['index_key', 'subject_id'], 'vector_index_syncs_subject_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vector_index_syncs');
        Schema::dropIfExists('vector_index_states');
    }
};
