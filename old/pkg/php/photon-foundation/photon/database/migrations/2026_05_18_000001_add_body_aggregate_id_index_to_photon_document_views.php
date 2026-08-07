<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX_NAME = 'photon_document_views_body_aggregate_id_idx';

    public function up(): void
    {
        Schema::table('photon_document_views', function (Blueprint $table): void {
            $table->index('body_aggregate_id', self::INDEX_NAME);
        });
    }

    public function down(): void
    {
        Schema::table('photon_document_views', function (Blueprint $table): void {
            $table->dropIndex(self::INDEX_NAME);
        });
    }
};
