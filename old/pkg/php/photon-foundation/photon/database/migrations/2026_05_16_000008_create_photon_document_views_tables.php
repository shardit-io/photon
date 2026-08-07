<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_document_views', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('page_key')->unique();
            $table->string('route')->unique();
            $table->string('name');
            $table->json('document_payload');
            $table->uuid('body_ref_id')->nullable();
            $table->uuid('body_aggregate_id')->nullable();
            $table->unsignedBigInteger('aggregate_version')->default(0);
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->index(['route', 'page_key'], 'photon_document_views_route_page_key_idx');
        });

        Schema::create('photon_document_body_views', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->json('locale_snapshots');
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_document_body_views');
        Schema::dropIfExists('photon_document_views');
    }
};
