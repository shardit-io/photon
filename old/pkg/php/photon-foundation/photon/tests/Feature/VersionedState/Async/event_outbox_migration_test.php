<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

it('creates event_outbox with retry and claim columns, then rolls back cleanly', function (): void {
    expect(Schema::hasTable('event_outbox'))->toBeTrue();

    foreach ([
        'id',
        'projector',
        'event_id',
        'append_order',
        'aggregate_type',
        'aggregate_id',
        'aggregate_version',
        'event_type',
        'recorded_at',
        'available_at',
        'claimed_at',
        'lock_expires_at',
        'claim_token',
        'processed_at',
        'attempt_count',
        'last_error',
    ] as $column) {
        expect(Schema::hasColumn('event_outbox', $column))->toBeTrue("missing column {$column}");
    }

    expect(Schema::hasColumn('event_outbox', 'tenant_id'))->toBeFalse();

    $indexNames = collect(Schema::getIndexes('event_outbox'))
        ->pluck('name')
        ->all();

    expect($indexNames)->toContain(
        'event_outbox_projector_event_unique',
        'event_outbox_append_order_idx',
        'event_outbox_claim_idx',
        'event_outbox_projector_processed_idx',
    );

    Artisan::call('migrate:rollback');

    expect(Schema::hasTable('event_outbox'))->toBeFalse();
});
