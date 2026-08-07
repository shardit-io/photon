<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings_views', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->jsonb('payload');
            $table->unsignedInteger('current_aggregate_version')->default(0);
            $table->unsignedInteger('schema_version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings_views');
    }
};
