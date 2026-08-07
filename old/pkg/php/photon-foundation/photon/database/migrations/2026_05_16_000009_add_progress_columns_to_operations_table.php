<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations', function (Blueprint $table): void {
            $table->jsonb('progress')->nullable()->after('parameters');
            $table->jsonb('progress_detail')->nullable()->after('progress');
            $table->text('failure_message')->nullable()->after('completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('operations', function (Blueprint $table): void {
            $table->dropColumn([
                'progress',
                'progress_detail',
                'failure_message',
            ]);
        });
    }
};
