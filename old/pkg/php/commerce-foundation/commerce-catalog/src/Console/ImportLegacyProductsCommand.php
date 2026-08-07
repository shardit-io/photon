<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Init\Commerce\Catalog\Aggregates\Product;
use Init\Commerce\Catalog\Events\ProductLegacyImported;
use Init\Commerce\Catalog\Support\ProductPayload;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;

final class ImportLegacyProductsCommand extends Command
{
    protected $signature = 'products:import-legacy';

    protected $description = 'Import mutable commerce_catalog_items rows into product event streams.';

    public function __construct(private readonly EventStore $events)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $rows = DB::table('commerce_catalog_items')
            ->orderBy('created_at')
            ->orderBy('id')
            ->cursor();
        $importedIds = array_fill_keys(
            DB::table(EventStore::TABLE)
                ->where('aggregate_type', Product::TYPE)
                ->distinct()
                ->pluck('aggregate_id')
                ->filter(fn (mixed $id): bool => is_string($id) && $id !== '')
                ->all(),
            true,
        );
        $payloads = [];
        $hasRows = false;

        foreach ($rows as $row) {
            $hasRows = true;

            if (isset($importedIds[(string) $row->id])) {
                $this->error(sprintf(
                    'Catalog item [%s] already has an event stream; legacy import is one-shot.',
                    (string) $row->id,
                ));

                return self::FAILURE;
            }

            $payloads[(string) $row->id] = ProductPayload::normalize([
                'type' => $row->type,
                'status' => $row->status,
                'sku' => $row->sku,
                'name' => $row->name,
                'slug' => $row->slug,
                'description' => $row->description,
                'base_price_amount' => $row->base_price_amount,
                'currency' => $row->currency,
                'manual_price_amount' => $row->manual_price_amount,
                'effective_price_amount' => $row->effective_price_amount,
                'pricing_source' => $row->pricing_source,
                'inventory_mode' => $row->inventory_mode,
                'service_duration_minutes' => $row->service_duration_minutes,
                'meta' => $this->decodeMeta($row->meta ?? null),
            ]);
        }

        if (! $hasRows) {
            $this->info('No legacy catalog rows were found.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($payloads): void {
            foreach ($payloads as $productId => $payload) {
                $this->events->append(
                    new ProductLegacyImported(
                        productId: $productId,
                        payload: $payload,
                        metadata: new EventMetadata(
                            isLegacy: true,
                            legacySource: 'commerce_catalog_items',
                            importedAt: now()->toDateTimeImmutable(),
                            originalRecordId: $productId,
                            actor: 'System',
                        ),
                    ),
                    Product::TYPE,
                    $productId,
                    0,
                );
            }
        });

        $this->info(sprintf('Imported %d legacy catalog items.', count($payloads)));

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeMeta(mixed $meta): array
    {
        if (is_array($meta)) {
            return $meta;
        }

        if (! is_string($meta) || $meta === '') {
            return [];
        }

        $decoded = json_decode($meta, true);

        return is_array($decoded) ? $decoded : [];
    }
}
