<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pii_keys', function (Blueprint $table): void {
            $table->string('subject')->primary();
            $table->text('key_material')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('destroyed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pii_keys');
    }
};
