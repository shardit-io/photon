<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_profile_audits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('profile_id')
                ->nullable()
                ->constrained('photon_profiles')
                ->nullOnDelete();
            $table->string('event');
            $table->json('actor')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['profile_id', 'event'], 'photon_profile_audits_profile_event_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_profile_audits');
    }
};

