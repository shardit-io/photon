<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photon_saga_starts', function (Blueprint $table): void {
            if (! Schema::hasColumn('photon_saga_starts', 'retry_count')) {
                $table->unsignedInteger('retry_count')->default(0)->after('status');
            }

            if (! Schema::hasColumn('photon_saga_starts', 'terminal_at')) {
                $table->timestamp('terminal_at', 6)->nullable()->after('started_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('photon_saga_starts', function (Blueprint $table): void {
            if (Schema::hasColumn('photon_saga_starts', 'terminal_at')) {
                $table->dropColumn('terminal_at');
            }

            if (Schema::hasColumn('photon_saga_starts', 'retry_count')) {
                $table->dropColumn('retry_count');
            }
        });
    }
};
