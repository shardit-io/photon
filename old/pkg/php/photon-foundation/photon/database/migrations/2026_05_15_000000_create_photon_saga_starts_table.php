<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_saga_starts', function (Blueprint $table): void {
            $table->uuid('event_id');
            $table->string('event_type');
            $table->string('aggregate_type');
            $table->string('aggregate_id');
            $table->integer('aggregate_version');
            $table->string('workflow_class');
            $table->string('status');
            $table->text('failure_message')->nullable();
            $table->timestamp('last_attempted_at', 6)->nullable();
            $table->timestamp('started_at', 6)->nullable();
            $table->string('started_workflow_id')->nullable();
            $table->string('started_run_id')->nullable();
            $table->string('task_queue')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'workflow_class'], 'photon_saga_starts_event_workflow_unique');
            $table->index('status', 'photon_saga_starts_status_idx');
            $table->index('workflow_class', 'photon_saga_starts_workflow_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_saga_starts');
    }
};
