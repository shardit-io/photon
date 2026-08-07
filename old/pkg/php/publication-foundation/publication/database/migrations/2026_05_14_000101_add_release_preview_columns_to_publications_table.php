<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', function (Blueprint $table): void {
            $table->jsonb('release_payload')->nullable()->after('draft_payload');
            $table->unsignedBigInteger('release_aggregate_version')->nullable()->after('draft_aggregate_version');
        });
    }

    public function down(): void
    {
        Schema::table('publications', function (Blueprint $table): void {
            $table->dropColumn(['release_payload', 'release_aggregate_version']);
        });
    }
};
