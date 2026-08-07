<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\ProjectionWriteForbiddenException;
use Init\Photon\VersionedState\ProjectorContext;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileNameCorrected;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\ProjectionListRow;

/**
 * Foundation regression coverage for CorrectionEvent semantics +
 * ReadOnlyProjection trait write guard.
 */
beforeEach(function (): void {
    Schema::create('projection_list_rows', function (Blueprint $table): void {
        $table->uuid('profile_id')->primary();
        $table->string('name');
    });

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);
    $types->register(ProfileNameCorrected::class);
});

it('appends CorrectionEvent at the prior aggregate_version and lets a parallel writer at the pre-correction version still win', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = (string) Str::uuid7();

    $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, expectedAggregateVersion: 0);

    $original = DB::table('photon_events')
        ->where('aggregate_id', $id)
        ->orderBy('aggregate_version')
        ->first();

    // Correction appends at the same aggregate_version (does not bump).
    $store->append(
        (new ProfileNameCorrected('Augusta Ada'))->withMetadata(new EventMetadata(
            isCorrection: true,
            correctsEventId: (string) $original->event_id,
        )),
        'profile',
        $id,
        expectedAggregateVersion: 1,
    );

    $afterCorrection = DB::table('photon_events')
        ->where('aggregate_id', $id)
        ->orderBy('recorded_at')
        ->orderBy('event_id')
        ->get();

    expect($afterCorrection)->toHaveCount(2);
    // Hard proof of binding decision 1.8 — correction reuses the prior version.
    expect((int) $afterCorrection[1]->aggregate_version)->toBe((int) $afterCorrection[0]->aggregate_version);
    expect((int) $afterCorrection[1]->aggregate_version)->toBe(1);

    // Parallel writer B held the pre-correction expected version (=1) and
    // must still win because the correction did not advance the counter.
    $store->append(new ProfileRenamed($id, 'Ada Lovelace'), 'profile', $id, expectedAggregateVersion: 1);

    $final = DB::table('photon_events')
        ->where('aggregate_id', $id)
        ->orderBy('aggregate_version')
        ->orderBy('recorded_at')
        ->orderBy('event_id')
        ->get();

    expect($final)->toHaveCount(3)
        ->and((int) $final[2]->aggregate_version)->toBe(2);
});

it('exposes the CorrectionEvent chain through a corrects_event_id audit query', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = (string) Str::uuid7();

    $store->append(new ProfileCreated($id, 'Adq'), 'profile', $id, expectedAggregateVersion: 0);
    $original = DB::table('photon_events')->where('aggregate_id', $id)->first();

    $store->append(
        (new ProfileNameCorrected('Ada'))->withMetadata(new EventMetadata(
            isCorrection: true,
            correctsEventId: (string) $original->event_id,
        )),
        'profile',
        $id,
        expectedAggregateVersion: 1,
    );

    $correction = DB::table('photon_events')
        ->where('aggregate_id', $id)
        ->whereRaw("(metadata->>'corrects_event_id') IS NOT NULL")
        ->first();

    expect($correction)->not->toBeNull();
    $meta = json_decode((string) $correction->metadata, true);
    expect($meta['corrects_event_id'])->toBe((string) $original->event_id)
        ->and($meta['is_correction'])->toBeTrue();

    // Resolving the audit reference back to the corrected event must succeed.
    $resolved = DB::table('photon_events')->where('event_id', $meta['corrects_event_id'])->first();
    expect($resolved)->not->toBeNull()
        ->and((string) $resolved->event_type)->toBe(ProfileCreated::class);
});

it('blocks save/delete/forceSave/forceDelete on a ReadOnlyProjection model outside ProjectorContext', function (): void {
    $row = new ProjectionListRow(['profile_id' => (string) Str::uuid7(), 'name' => 'x']);

    foreach (['save', 'forceSave'] as $op) {
        try {
            $row->{$op}();
            expect(false)->toBeTrue("expected ProjectionWriteForbiddenException on {$op}()");
        } catch (ProjectionWriteForbiddenException $e) {
            expect($e->getMessage())->toContain(ProjectionListRow::class)
                ->and($e->getMessage())->toContain($op);
        }
    }

    // Seed a row inside an applying scope so we can attempt deletes outside.
    $seeded = null;
    app(ProjectorContext::class)->applying(function () use (&$seeded): void {
        $seeded = ProjectionListRow::query()->create([
            'profile_id' => (string) Str::uuid7(),
            'name' => 'Seed',
        ]);
    });

    foreach (['delete', 'forceDelete'] as $op) {
        try {
            $seeded->{$op}();
            expect(false)->toBeTrue("expected ProjectionWriteForbiddenException on {$op}()");
        } catch (ProjectionWriteForbiddenException $e) {
            expect($e->getMessage())->toContain(ProjectionListRow::class)
                ->and($e->getMessage())->toContain($op);
        }
    }
});

it('allows the same writes inside ProjectorContext::applying scope', function (): void {
    $id = (string) Str::uuid7();

    app(ProjectorContext::class)->applying(function () use ($id): void {
        $row = new ProjectionListRow(['profile_id' => $id, 'name' => 'x']);
        $row->save();
        expect($row->exists)->toBeTrue();

        $row->delete();
        expect($row->exists)->toBeFalse();
    });
});
