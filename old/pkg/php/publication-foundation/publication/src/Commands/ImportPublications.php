<?php

declare(strict_types=1);

namespace Init\Publication\Commands;

use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\Operations\BulkOperationCommand;
use Init\Photon\VersionedState\Operations\Reversibility;
use Init\Publication\Support\PublicationImportRow;

final class ImportPublications extends BulkOperationCommand
{
    /**
     * @param  list<PublicationImportRow>  $rows
     */
    public function __construct(
        public readonly array $rows,
    ) {
        parent::__construct();
    }

    public function operationKind(): string
    {
        return 'bulk.import-publications';
    }

    public function reversibility(): Reversibility
    {
        return Reversibility::StateOnly;
    }

    public function operationParameters(): array
    {
        return [
            'row_count' => count($this->rows),
            'entity_codes' => array_values(array_unique(array_map(
                static fn (PublicationImportRow $row): string => $row->entityCode,
                $this->rows,
            ))),
        ];
    }

    public function operationAuthorizationDocumentKeys(): array
    {
        return array_values(array_map(
            static fn (string $entityCode): string => 'publications.'.$entityCode,
            $this->operationParameters()['entity_codes'],
        ));
    }

    public function items(): iterable
    {
        return $this->rows;
    }

    public function itemKey(mixed $item): string
    {
        return $item instanceof PublicationImportRow ? $item->rowKey : (string) $item;
    }

    public function commandForItem(mixed $item): Command
    {
        if (! $item instanceof PublicationImportRow) {
            throw new \InvalidArgumentException('ImportPublications expects PublicationImportRow items.');
        }

        return new CreatePublication(
            aggregateId: $item->aggregateId,
            entityCode: $item->entityCode,
            slug: $item->slug,
            payload: $item->payload,
            expectedAggregateVersion: 0,
        );
    }
}
