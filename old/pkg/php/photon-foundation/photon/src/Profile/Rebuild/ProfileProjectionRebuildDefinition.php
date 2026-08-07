<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Rebuild;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Init\Photon\Profile\Events\ProfileAuditImported;
use Init\Photon\Profile\Events\ProfileBranchImported;
use Init\Photon\Profile\Events\ProfileSnapshotImported;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Rebuild\RebuildBatchResult;
use Init\Photon\VersionedState\Rebuild\RebuildDefinition;

final class ProfileProjectionRebuildDefinition implements RebuildDefinition
{
    public const TYPE = 'profile_projection';

    public const SOURCE_TARGET = 'legacy';

    public const EVENT_SOURCED_TARGET = 'event_sourced';

    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function sourceTarget(): string
    {
        return self::SOURCE_TARGET;
    }

    public function supportedTargets(): array
    {
        return [self::EVENT_SOURCED_TARGET];
    }

    public function currentLiveTarget(): string
    {
        return (string) ($this->connection()->table(OperationalGuards::LIVE_TARGETS_TABLE)
            ->where('projection_type', self::TYPE)
            ->value('live_target') ?? self::SOURCE_TARGET);
    }

    public function prepare(string $target): void {}

    public function backfill(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return $this->watermark($afterAppendOrder);
    }

    public function catchUp(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return $this->watermark($afterAppendOrder);
    }

    public function swap(string $fromTarget, string $toTarget): void {}

    public function validateSnapshots(int $limit): array
    {
        return [];
    }

    private function watermark(?int $afterAppendOrder): RebuildBatchResult
    {
        $head = $this->rebuildEventsQuery()
            ->orderByDesc('append_order')
            ->first(['append_order', 'recorded_at']);

        if ($head === null) {
            return new RebuildBatchResult(null, null, null, null, processedEvents: 0, caughtUp: true);
        }

        $processed = $this->rebuildEventsQuery()
            ->when($afterAppendOrder !== null, fn (Builder $query) => $query->where('append_order', '>', $afterAppendOrder))
            ->count();

        $appliedAppendOrder = $processed > 0 ? (int) $head->append_order : $afterAppendOrder;
        $sourceHeadAppendOrder = (int) $head->append_order;

        return new RebuildBatchResult(
            sourceHeadAppendOrder: $sourceHeadAppendOrder,
            sourceHeadRecordedAt: new DateTimeImmutable((string) $head->recorded_at, new DateTimeZone('UTC')),
            appliedAppendOrder: $appliedAppendOrder,
            appliedRecordedAt: $appliedAppendOrder === null ? null : $this->timestampForAppendOrder($appliedAppendOrder),
            processedEvents: $processed,
            caughtUp: ($appliedAppendOrder ?? 0) >= $sourceHeadAppendOrder,
        );
    }

    private function rebuildEventsQuery(): Builder
    {
        return $this->connection()->table(EventStore::TABLE)
            ->whereIn('event_type', [
                ProfileSnapshotImported::class,
                ProfileBranchImported::class,
                ProfileAuditImported::class,
            ]);
    }

    private function timestampForAppendOrder(int $appendOrder): ?DateTimeImmutable
    {
        $recordedAt = $this->connection()->table(EventStore::TABLE)
            ->where('append_order', $appendOrder)
            ->value('recorded_at');

        return is_string($recordedAt)
            ? new DateTimeImmutable($recordedAt, new DateTimeZone('UTC'))
            : null;
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
