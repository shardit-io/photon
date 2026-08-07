<?php

namespace Init\Photon\Pages\Contracts;

use Init\Photon\Data\PhotonDocumentData;

interface PhotonPageDefinition
{
    public function key(): string;

    public function name(): string;

    public function description(): ?string;

    public function group(): ?string;

    public function kind(): string;

    public function routePattern(): string;

    public function navigationRoute(): ?string;

    public function canOpen(): bool;

    public function canDuplicate(): bool;

    /**
     * @return array<string, mixed>|null
     */
    public function matchesPath(string $path): ?array;

    public function fallbackDocument(): PhotonDocumentData;

    /**
     * @param  array<string, mixed>  $context
     */
    public function resolveDocument(
        PhotonDocumentData $document,
        array $context,
    ): PhotonDocumentData;

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function resolveResources(array $context): array;

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $resources
     */
    public function persistResources(array $context, array $resources): void;

    /**
     * @param  array<string, mixed>  $context
     */
    public function prepareDocumentForSave(
        PhotonDocumentData $storedDocument,
        PhotonDocumentData $submittedDocument,
        array $context,
    ): PhotonDocumentData;

    /**
     * @return array<string, mixed>
     */
    public function toCatalogItem(): array;
}
