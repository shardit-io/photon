<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('releases', function (Blueprint $table): void {
            $table->unsignedBigInteger('aggregate_version')->default(0)->after('status');
            $table->jsonb('published_manifest')->nullable()->after('published_at');
        });
    }

    public function down(): void
    {
        Schema::table('releases', function (Blueprint $table): void {
            $table->dropColumn(['aggregate_version', 'published_manifest']);
        });
    }
};
