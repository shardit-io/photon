<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('publication_id')
                ->constrained('publications')
                ->cascadeOnDelete();
            $table->string('locale', 8)->index();
            $table->string('title');
            $table->text('excerpt')->nullable();
            $table->json('content')->nullable();
            $table->timestamps();

            $table->unique(['publication_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_translations');
    }
};
