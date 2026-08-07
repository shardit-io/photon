<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_projector_processed_events', function (Blueprint $table): void {
            $table->string('projector');
            $table->uuid('event_id');
            $table->timestamp('processed_at')->useCurrent();
            $table->primary(['projector', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_projector_processed_events');
    }
};
