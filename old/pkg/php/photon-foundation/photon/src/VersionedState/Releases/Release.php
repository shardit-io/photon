<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use DateTimeImmutable;
use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\Inspection\InspectableAggregateState;
use Init\Photon\VersionedState\Releases\Events\ReleaseCancelled;
use Init\Photon\VersionedState\Releases\Events\ReleaseCreated;
use Init\Photon\VersionedState\Releases\Events\ReleaseDetailsUpdated;
use Init\Photon\VersionedState\Releases\Events\ReleasePublishFailed;
use Init\Photon\VersionedState\Releases\Events\ReleasePublishFailureNotified;
use Init\Photon\VersionedState\Releases\Events\ReleasePublished;
use Init\Photon\VersionedState\Releases\Events\ReleaseRenamed;
use Init\Photon\VersionedState\Releases\Events\ReleaseScheduled;

final class Release extends Aggregate implements InspectableAggregateState
{
    public const TYPE = 'release';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_PUBLISHED = 'published';

    private bool $exists = false;

    private string $name = '';

    private string $status = self::STATUS_DRAFT;

    private ?DateTimeImmutable $scheduledFor = null;

    private ?DateTimeImmutable $publishedAt = null;

    private ?DateTimeImmutable $cancelledAt = null;

    private ?string $activeScheduledEventId = null;

    /** @var list<string> */
    private array $dependsOnReleaseIds = [];

    public static function reconstitute(iterable $events): self
    {
        $aggregate = new self;

        foreach ($events as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }

    /**
     * @param  list<string>  $dependsOnReleaseIds
     */
    public static function create(string $name, array $dependsOnReleaseIds = []): ReleaseCreated
    {
        return new ReleaseCreated($name, self::normalizeDependencies($dependsOnReleaseIds));
    }

    public function rename(string $name): ReleaseRenamed
    {
        $this->assertMutable();

        return new ReleaseRenamed($name);
    }

    /**
     * @param  list<string>  $dependsOnReleaseIds
     */
    public function updateDetails(string $name, array $dependsOnReleaseIds): ReleaseDetailsUpdated
    {
        $this->assertMutable();

        return new ReleaseDetailsUpdated($name, self::normalizeDependencies($dependsOnReleaseIds));
    }

    public function schedule(DateTimeImmutable $scheduledFor): ReleaseScheduled
    {
        $this->assertMutable();

        return new ReleaseScheduled($scheduledFor);
    }

    public function cancel(?string $reason = null, ?DateTimeImmutable $cancelledAt = null): ReleaseCancelled
    {
        $this->assertMutable();

        return new ReleaseCancelled($reason, $cancelledAt ?? new DateTimeImmutable('now'));
    }

    public function publish(
        ReleasePublishManifest|DateTimeImmutable|null $manifest = null,
        ?DateTimeImmutable $publishedAt = null,
    ): ReleasePublished
    {
        $this->assertMutable();

        if ($manifest instanceof DateTimeImmutable) {
            $publishedAt = $manifest;
            $manifest = null;
        }

        return new ReleasePublished($manifest ?? new ReleasePublishManifest, $publishedAt ?? new DateTimeImmutable('now'));
    }

    public function publishFailed(
        string $scheduledEventId,
        string $message,
        ?DateTimeImmutable $failedAt = null,
    ): ReleasePublishFailed {
        if (! $this->isScheduledOccurrenceActive($scheduledEventId)) {
            throw new \LogicException(sprintf(
                'Release [%s] does not have an active schedule occurrence [%s].',
                $this->name,
                $scheduledEventId,
            ));
        }

        return new ReleasePublishFailed(
            scheduledEventId: $scheduledEventId,
            message: $message,
            failedAt: $failedAt ?? new DateTimeImmutable('now'),
        );
    }

    public function publishFailureNotified(
        string $scheduledEventId,
        ?DateTimeImmutable $notifiedAt = null,
    ): ReleasePublishFailureNotified {
        if (! $this->exists) {
            throw new \LogicException('Release does not exist.');
        }

        return new ReleasePublishFailureNotified(
            scheduledEventId: $scheduledEventId,
            notifiedAt: $notifiedAt ?? new DateTimeImmutable('now'),
        );
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function scheduledFor(): ?DateTimeImmutable
    {
        return $this->scheduledFor;
    }

    public function publishedAt(): ?DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function cancelledAt(): ?DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function activeScheduledEventId(): ?string
    {
        return $this->activeScheduledEventId;
    }

    public function isScheduledOccurrenceActive(string $scheduledEventId): bool
    {
        return $this->status === self::STATUS_SCHEDULED
            && $this->activeScheduledEventId === $scheduledEventId;
    }

    /**
     * @return list<string>
     */
    public function dependsOnReleaseIds(): array
    {
        return $this->dependsOnReleaseIds;
    }

    public function toInspectionState(): array
    {
        return [
            'exists' => $this->exists,
            'name' => $this->name,
            'status' => $this->status,
            'scheduled_for' => $this->scheduledFor?->format('Y-m-d\\TH:i:s.uP'),
            'published_at' => $this->publishedAt?->format('Y-m-d\\TH:i:s.uP'),
            'cancelled_at' => $this->cancelledAt?->format('Y-m-d\\TH:i:s.uP'),
            'active_scheduled_event_id' => $this->activeScheduledEventId,
            'depends_on_release_ids' => $this->dependsOnReleaseIds,
        ];
    }

    protected function applyReleaseCreated(ReleaseCreated $event): void
    {
        $this->exists = true;
        $this->name = $event->name;
        $this->status = self::STATUS_DRAFT;
        $this->scheduledFor = null;
        $this->publishedAt = null;
        $this->cancelledAt = null;
        $this->activeScheduledEventId = null;
        $this->dependsOnReleaseIds = self::normalizeDependencies($event->dependsOnReleaseIds);
    }

    protected function applyReleaseRenamed(ReleaseRenamed $event): void
    {
        $this->name = $event->name;
    }

    protected function applyReleaseDetailsUpdated(ReleaseDetailsUpdated $event): void
    {
        $this->name = $event->name;
        $this->dependsOnReleaseIds = self::normalizeDependencies($event->dependsOnReleaseIds);
    }

    protected function applyReleaseScheduled(ReleaseScheduled $event): void
    {
        $this->scheduledFor = $event->scheduledFor;
        $this->status = self::STATUS_SCHEDULED;
        $this->activeScheduledEventId = $event->eventId;
    }

    protected function applyReleaseCancelled(ReleaseCancelled $event): void
    {
        $this->status = self::STATUS_CANCELLED;
        $this->scheduledFor = null;
        $this->cancelledAt = $event->cancelledAt;
        $this->activeScheduledEventId = null;
    }

    protected function applyReleasePublished(ReleasePublished $event): void
    {
        $this->status = self::STATUS_PUBLISHED;
        $this->scheduledFor = null;
        $this->publishedAt = $event->publishedAt;
        $this->activeScheduledEventId = null;
    }

    protected function applyReleasePublishFailed(ReleasePublishFailed $event): void
    {
        $this->status = self::STATUS_DRAFT;
        $this->scheduledFor = null;
        $this->activeScheduledEventId = null;
    }

    protected function applyReleasePublishFailureNotified(ReleasePublishFailureNotified $event): void {}

    private function assertMutable(): void
    {
        if (! $this->exists) {
            throw new \LogicException('Release does not exist.');
        }

        if ($this->status === self::STATUS_CANCELLED) {
            throw new \LogicException('Cancelled releases cannot be changed.');
        }

        if ($this->status === self::STATUS_PUBLISHED) {
            throw new \LogicException('Published releases cannot be changed.');
        }
    }

    /**
     * @param  list<string>  $dependsOnReleaseIds
     * @return list<string>
     */
    private static function normalizeDependencies(array $dependsOnReleaseIds): array
    {
        return array_values(array_unique(array_filter(
            $dependsOnReleaseIds,
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        )));
    }
}
