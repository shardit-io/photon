<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\References\Fixtures;

use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\SnapshotCapable;

final class PublicationAggregate extends Aggregate implements SnapshotCapable
{
    public static int $appliedEvents = 0;

    public string $publicationId = '';

    public string $title = '';

    public string $healthCheck = '';

    public bool $deleted = false;

    public function apply(\Init\Photon\VersionedState\Event $event): void
    {
        self::$appliedEvents++;

        parent::apply($event);
    }

    protected function applyPublicationCreated(PublicationCreated $event): void
    {
        $this->publicationId = $event->publicationId;
        $this->title = $event->title;
    }

    protected function applyPublicationRetitled(PublicationRetitled $event): void
    {
        $this->title = $event->title;
    }

    protected function applyPublicationTitleCorrected(PublicationTitleCorrected $event): void
    {
        $this->title = $event->title;
    }

    protected function applyPublicationHealthChecked(PublicationHealthChecked $event): void
    {
        $this->healthCheck = $event->healthCheck;
    }

    protected function applyPublicationDeleted(PublicationDeleted $event): void
    {
        $this->deleted = true;
    }

    /**
     * @return array{publication_id:string,title:string,health_check:string,deleted:bool,version:int}
     */
    public function toSnapshotPayload(): array
    {
        return [
            'publication_id' => $this->publicationId,
            'title' => $this->title,
            'health_check' => $this->healthCheck,
            'deleted' => $this->deleted,
            'version' => $this->version(),
        ];
    }

    /**
     * @param  array{publication_id?:string,title?:string,health_check?:string,deleted?:bool,version?:int}  $payload
     */
    public static function fromSnapshotPayload(array $payload, int $schemaVersion): static
    {
        $aggregate = new static;
        $aggregate->publicationId = (string) ($payload['publication_id'] ?? '');
        $aggregate->title = (string) ($payload['title'] ?? '');
        $aggregate->healthCheck = (string) ($payload['health_check'] ?? '');
        $aggregate->deleted = (bool) ($payload['deleted'] ?? false);
        $aggregate->version = (int) ($payload['version'] ?? 0);

        return $aggregate;
    }

    public static function snapshotSchemaVersion(): int
    {
        return 1;
    }
}
