<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Commerce\Catalog\Authorization\CatalogMutationGuard;
use Init\Commerce\Stock\Enums\WarehouseStatus;
use Init\Commerce\Stock\Models\Warehouse;
use Init\Photon\Contracts\PhotonMutationAccess;
use Tests\TestCase;

pest()
    ->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * @template T
 * @param  \Closure(): T  $work
 * @return T
 */
function withCatalogMutationAccess(\Closure $work, string $actor = 'StockTestUser:user-1|Stock Editor'): mixed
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

function createWarehouse(array $attributes = []): Warehouse
{
    return Warehouse::query()->create([
        'code' => 'MAIN',
        'name' => 'Main Warehouse',
        'status' => WarehouseStatus::ACTIVE,
        'is_default' => true,
        ...$attributes,
    ]);
}
