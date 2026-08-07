<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\VersionedState\Testing\UpcasterFixtures\AbstractPayloadUpcasterFixture;
use Init\Photon\VersionedState\Testing\UpcasterFixtures\AbstractSkippedUpcasterFixture;
use Init\Photon\VersionedState\Testing\UpcasterFixtures\UpcasterFixtureCatalog;
use Init\Photon\VersionedState\Testing\UpcasterFixtures\UpcasterFixtureRegistrar;

uses(RefreshDatabase::class);

final class MissingHopFixture extends AbstractPayloadUpcasterFixture
{
    public function name(): string
    {
        return 'missing_hop_fixture';
    }

    public function eventType(): string
    {
        return DocumentBodyApplied::class;
    }

    public function fromVersion(): int
    {
        return 1;
    }

    public function toVersion(): int
    {
        return 3;
    }

    protected function input(): array
    {
        return [
            'snapshotUrl' => 'https://cdn.example.test/crdt-snapshots/page-7/event-9/snapshot.json',
            'sizeBytes' => 13,
            'checksum' => hash('sha256', 'body-snapshot'),
        ];
    }

    protected function expected(): array
    {
        return [
            'snapshot_url' => 'unused',
        ];
    }
}

final class DuplicateReleaseFixture extends AbstractSkippedUpcasterFixture
{
    public function name(): string
    {
        return 'release_published_v1_to_v2';
    }

    public function eventType(): string
    {
        return DocumentBodyApplied::class;
    }

    public function fromVersion(): int
    {
        return 1;
    }

    public function toVersion(): int
    {
        return 2;
    }

    protected function skipReason(): string
    {
        return 'duplicate fixture probe';
    }
}

it('runs the registered upcaster fixtures in human and json modes', function (): void {
    $this->artisan('photon:upcaster:test')
        ->expectsOutputToContain('[PASSED] release_published_v1_to_v2')
        ->expectsOutputToContain('[SKIPPED] legacy_import_current_schema')
        ->expectsOutputToContain('Summary: 2 passed, 1 skipped, 0 failed.')
        ->assertSuccessful();

    $exit = Artisan::call('photon:upcaster:test', [
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['summary'])->toBe([
            'passed' => 2,
            'skipped' => 1,
            'failed' => 0,
        ])
        ->and($payload['results'][0]['fixture'])->toBe('release_published_v1_to_v2');
});

it('reports failing fixture details and rejects unknown fixture names', function (): void {
    app(UpcasterFixtureCatalog::class)->register(new MissingHopFixture);

    $failedExit = Artisan::call('photon:upcaster:test', [
        '--fixture' => ['missing_hop_fixture'],
        '--json' => true,
    ]);
    $failedPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($failedExit)->toBe(1)
        ->and($failedPayload['summary']['failed'])->toBe(1)
        ->and($failedPayload['results'][0]['status'])->toBe('failed')
        ->and($failedPayload['results'][0]['detail'])->toContain('No upcaster registered');

    $unknownExit = Artisan::call('photon:upcaster:test', [
        '--fixture' => ['unknown_fixture'],
        '--json' => true,
    ]);
    $unknownPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($unknownExit)->toBe(1)
        ->and($unknownPayload['error'])->toContain('Unknown upcaster fixture');
});

it('rejects invalid configured fixture classes and duplicate fixture names', function (): void {
    expect(fn () => app(UpcasterFixtureRegistrar::class)->registerConfigured([stdClass::class]))
        ->toThrow(InvalidArgumentException::class, 'must implement');

    expect(fn () => app(UpcasterFixtureRegistrar::class)->registerConfigured([DuplicateReleaseFixture::class]))
        ->toThrow(InvalidArgumentException::class, 'Duplicate upcaster fixture');

    expect(fn () => app(UpcasterFixtureCatalog::class)->register(new DuplicateReleaseFixture))
        ->toThrow(InvalidArgumentException::class, 'Duplicate upcaster fixture');
});
