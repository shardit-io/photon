<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('release_dependencies', function (Blueprint $table): void {
            $table->uuid('release_id');
            $table->uuid('depends_on_release_id');
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->unique(
                ['release_id', 'depends_on_release_id'],
                'release_dependencies_identity_unique',
            );

            $table->foreign('release_id')
                ->references('id')
                ->on('releases')
                ->cascadeOnDelete();
            $table->foreign('depends_on_release_id')
                ->references('id')
                ->on('releases')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_dependencies');
    }
};
