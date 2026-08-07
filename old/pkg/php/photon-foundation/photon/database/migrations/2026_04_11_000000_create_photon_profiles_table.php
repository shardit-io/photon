<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key')->nullable()->unique();
            $table->string('name');
            $table->string('status')->default('draft')->index();
            $table->string('active_branch')->default('main');
            $table->boolean('main_branch_locked')->default(false);
            $table->json('source')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_profiles');
    }
};

