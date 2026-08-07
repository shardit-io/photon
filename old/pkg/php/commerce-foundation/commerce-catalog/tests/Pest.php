<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Init\Commerce\Catalog\Authorization\CatalogMutationGuard;
use Init\Commerce\Catalog\Commands\CreateProduct;
use Init\Commerce\Catalog\Commands\PublishProduct;
use Init\Commerce\Catalog\Commands\SaveProductDraft;
use Init\Commerce\Catalog\Enums\CatalogInventoryMode;
use Init\Commerce\Catalog\Enums\CatalogItemStatus;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\CommandBus;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

pest()
    ->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

beforeEach(function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return 'CatalogTestUser:user-1|Catalog Editor';
        }
    });
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function catalogProductPayload(array $overrides = []): array
{
    return [
        'type' => CatalogItemType::PRODUCT->value,
        'status' => CatalogItemStatus::ACTIVE->value,
        'sku' => 'ITEM-'.Str::upper(Str::random(8)),
        'name' => 'Commerce Item',
        'slug' => 'commerce-item-'.Str::lower(Str::random(8)),
        'description' => 'Catalog item description',
        'base_price_amount' => 1000,
        'currency' => 'KZT',
        'manual_price_amount' => null,
        'effective_price_amount' => 1000,
        'pricing_source' => 'base',
        'inventory_mode' => CatalogInventoryMode::TRACKED->value,
        'service_duration_minutes' => null,
        'meta' => [],
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $payload
 */
function createCatalogProduct(array $payload, ?string $productId = null): string
{
    $productId ??= (string) Str::uuid7();

    withCatalogMutationAccess(fn () => app(CommandBus::class)->dispatch(new CreateProduct(
        aggregateId: $productId,
        payload: $payload,
        expectedAggregateVersion: 0,
    )));

    return $productId;
}

/**
 * @param  array<string, mixed>  $payload
 */
function saveCatalogProductDraft(string $productId, array $payload, int $expectedVersion, ?string $releaseId = null): void
{
    $runner = $releaseId === null ? 'withCatalogMutationAccess' : 'withCatalogAndReleaseAccess';

    $runner(fn () => app(CommandBus::class)->dispatch(new SaveProductDraft(
        aggregateId: $productId,
        payload: $payload,
        expectedAggregateVersion: $expectedVersion,
        releaseId: $releaseId,
    )));
}

function publishCatalogProduct(string $productId, int $expectedVersion): void
{
    withCatalogMutationAccess(fn () => app(CommandBus::class)->dispatch(new PublishProduct(
        aggregateId: $productId,
        expectedAggregateVersion: $expectedVersion,
    )));
}

/**
 * @template T
 * @param  \Closure(): T  $work
 * @return T
 */
function withCatalogReleaseAccess(\Closure $work, string $actor = 'CatalogTestUser:user-1|Catalog Editor'): mixed
{
    $app = app();
    $previousAccess = $app->make(PhotonMutationAccess::class);

    $app->instance(PhotonMutationAccess::class, new class($actor) implements PhotonMutationAccess
    {
        public function __construct(private readonly string $actor) {}

        public function authorize(string $documentKey): string
        {
            if ($documentKey === 'releases') {
                return $this->actor;
            }

            throw new AuthorizationException(sprintf(
                'You are not allowed to manage [%s].',
                $documentKey,
            ));
        }
    });

    try {
        return $work();
    } finally {
        $app->instance(PhotonMutationAccess::class, $previousAccess);
    }
}

/**
 * @template T
 * @param  \Closure(): T  $work
 * @return T
 */
function withCatalogAndReleaseAccess(\Closure $work, string $actor = 'CatalogTestUser:user-1|Catalog Editor'): mixed
{
    $app = app();
    $previousAccess = $app->make(PhotonMutationAccess::class);

    $app->instance(PhotonMutationAccess::class, new class($actor) implements PhotonMutationAccess
    {
        public function __construct(private readonly string $actor) {}

        public function authorize(string $documentKey): string
        {
            if (in_array($documentKey, [CatalogMutationGuard::DOCUMENT_KEY, 'releases'], true)) {
                return $this->actor;
            }

            throw new AuthorizationException(sprintf(
                'You are not allowed to manage [%s].',
                $documentKey,
            ));
        }
    });

    try {
        return $work();
    } finally {
        $app->instance(PhotonMutationAccess::class, $previousAccess);
    }
}

/**
 * @template T
 * @param  \Closure(): T  $work
 * @return T
 */
function withCatalogMutationAccess(\Closure $work, string $actor = 'CatalogTestUser:user-1|Catalog Editor'): mixed
{
    $app = app();
    $previousAccess = $app->make(PhotonMutationAccess::class);

    $app->instance(PhotonMutationAccess::class, new class($actor) implements PhotonMutationAccess
    {
        public function __construct(private readonly string $actor) {}

        public function authorize(string $documentKey): string
        {
            if ($documentKey === CatalogMutationGuard::DOCUMENT_KEY) {
                return $this->actor;
            }

            throw new AuthorizationException(sprintf(
                'You are not allowed to manage [%s].',
                $documentKey,
            ));
        }
    });

    try {
        return $work();
    } finally {
        $app->instance(PhotonMutationAccess::class, $previousAccess);
    }
}

/**
 * @template T
 * @param  \Closure(): T  $work
 * @return T
 */
function withDeniedCatalogMutationAccess(\Closure $work): mixed
{
    $app = app();
    $previousAccess = $app->make(PhotonMutationAccess::class);

    $app->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            throw new AuthorizationException(sprintf('Denied [%s].', $documentKey));
        }
    });

    try {
        return $work();
    } finally {
        $app->instance(PhotonMutationAccess::class, $previousAccess);
    }
}

function assertCatalogMutationDenied(\Closure $work): void
{
    try {
        withDeniedCatalogMutationAccess($work);
        Assert::fail('Expected catalog mutation access to be denied.');
    } catch (AuthorizationException $exception) {
        expect($exception->getMessage())->toBe('You are not allowed to manage catalog items.');
    }
}
