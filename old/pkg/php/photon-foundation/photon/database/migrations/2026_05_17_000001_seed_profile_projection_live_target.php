<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;

return new class extends Migration
{
    public function up(): void
    {
        // The live target must remain unset until an explicit audit-and-swap.
    }

    public function down(): void
    {
        DB::table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', 'profile_projection')
            ->delete();
    }
};
