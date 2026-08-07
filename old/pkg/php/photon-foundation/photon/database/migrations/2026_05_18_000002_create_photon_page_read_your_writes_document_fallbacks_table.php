<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Init\Photon\Http\Support\PhotonPageReadYourWritesTargetResolver;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photon_page_read_your_writes_document_fallbacks', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->uuid('target_aggregate_id');
            $table->string('route');
            $table->timestamp('created_at', 6)->useCurrent();
            $table->timestamp('updated_at', 6)->useCurrent();

            $table->index('target_aggregate_id', 'photon_page_ryw_document_fallback_target_idx');
        });

        $afterEventId = null;

        do {
            $query = DB::table('photon_page_read_your_writes_tokens')
                ->where('surface', PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE);

            if (is_string($afterEventId)) {
                $query->where('event_id', '>', $afterEventId);
            }

            /** @var Collection<int, object> $rows */
            $rows = $query
                ->orderBy('event_id')
                ->limit(1000)
                ->get(['event_id', 'target_aggregate_id', 'route', 'created_at', 'updated_at']);

            foreach ($rows as $row) {
                if (! is_string($row->event_id ?? null) || ! is_string($row->target_aggregate_id ?? null) || ! is_string($row->route ?? null)) {
                    continue;
                }

                DB::table('photon_page_read_your_writes_document_fallbacks')->updateOrInsert(
                    ['event_id' => $row->event_id],
                    [
                        'target_aggregate_id' => $row->target_aggregate_id,
                        'route' => $row->route,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
                    ],
                );
            }

            $afterEventId = is_string($rows->last()->event_id ?? null)
                ? (string) $rows->last()->event_id
                : null;
        } while ($rows->isNotEmpty());
    }

    public function down(): void
    {
        Schema::dropIfExists('photon_page_read_your_writes_document_fallbacks');
    }
};
