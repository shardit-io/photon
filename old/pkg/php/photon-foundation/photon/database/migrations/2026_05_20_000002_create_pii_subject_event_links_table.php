<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Pii\PiiSubjectEventIndex;
use Init\Photon\VersionedState\StoredEventEnvelope;
use Init\Photon\VersionedState\StoredEventHydrator;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(PiiSubjectEventIndex::TABLE, function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->string('subject');
            $table->uuid('event_id');
            $table->string('aggregate_type');
            $table->uuid('aggregate_id');
            $table->string('event_type');
            $table->unsignedBigInteger('append_order');
            $table->string('field_name');
            $table->timestamps();

            $table->unique(
                ['subject', 'event_id', 'field_name'],
                'photon_pii_subject_event_links_unique',
            );
            $table->index(
                ['subject', 'append_order', 'event_id'],
                'photon_pii_subject_event_links_subject_lookup_idx',
            );
            $table->index(
                ['event_id'],
                'photon_pii_subject_event_links_event_idx',
            );
        });

        $this->backfillExistingRows();
    }

    public function down(): void
    {
        Schema::dropIfExists(PiiSubjectEventIndex::TABLE);
    }

    private function backfillExistingRows(): void
    {
        /** @var PiiSubjectEventIndex $index */
        $index = app(PiiSubjectEventIndex::class);
        /** @var StoredEventHydrator $hydrator */
        $hydrator = app(StoredEventHydrator::class);

        $query = DB::table(EventStore::TABLE)
            ->orderBy('append_order')
            ->orderBy('event_id');

        /** @var iterable<object> $rows */
        $rows = $query->cursor();

        foreach ($rows as $row) {
            try {
                $storedEvent = StoredEventEnvelope::fromDatabaseRow($row);
                $event = $hydrator->hydrate($storedEvent);
                $index->indexEvent($event, $storedEvent);
            } catch (\Throwable) {
                continue;
            }
        }
    }
};
