<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_pii_erasure_marker_dedupes', function (Blueprint $table): void {
            $table->string('aggregate_type');
            $table->uuid('aggregate_id');
            $table->uuid('corrects_event_id');
            $table->string('erased_subject');
            $table->string('erased_fields_signature');
            $table->uuid('marker_event_id');
            $table->timestampTz('erased_at', 6);
            $table->timestamps();

            $table->unique(
                [
                    'aggregate_type',
                    'aggregate_id',
                    'corrects_event_id',
                    'erased_subject',
                    'erased_fields_signature',
                ],
                'photon_pii_erasure_marker_dedupes_unique',
            );

            $table->index([
                'aggregate_type',
                'aggregate_id',
            ], 'photon_pii_erasure_marker_dedupes_aggregate_idx');
            $table->index([
                'corrects_event_id',
                'erased_subject',
            ], 'photon_pii_erasure_marker_dedupes_corrections_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_pii_erasure_marker_dedupes');
    }
};
