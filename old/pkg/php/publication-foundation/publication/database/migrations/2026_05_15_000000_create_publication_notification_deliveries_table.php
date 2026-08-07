<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_notification_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('publication_id');
            $table->string('template');
            $table->uuid('operation_id')->nullable()->index();
            $table->string('actor')->nullable();
            $table->string('correlation_id')->nullable()->index();
            $table->timestamps();

            $table->index(['publication_id', 'template']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_notification_deliveries');
    }
};
