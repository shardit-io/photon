<?php

declare(strict_types=1);

namespace App\Domain\Profiles\Projectors;

use App\Domain\Profiles\Events\WebsiteProfileWasBranched;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Init\Photon\Profile\Aggregates\Profile as ProfileAggregate;
use Init\Photon\Profile\Branches\ProfileBranchName;
use Init\Photon\Profile\Branches\ProfileBranchProjectionWriter;
use Init\Photon\Profile\Contracts\ProfileBranchingEvent;
use Init\Photon\Profile\Events\ProfileWasBranched;
use Init\Photon\Profile\Support\ProfileAggregateId;
use Init\Photon\Profile\Views\ProfileRevisionView;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorDispatchContext;

final class WebsiteProfileBranchProjector extends Projector
{
    public function __construct(
        private readonly ProjectorContext $projectorContext,
        private readonly ProfileBranchProjectionWriter $branchProjectionWriter,
    ) {}

    /**
     * Batch replay callers can wrap multiple dispatches in one ambient
     * transaction so unique historical branch events do not each open their
     * own fallback transaction before the idempotency marker write.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function replayingInTransaction(Closure $work): mixed
    {
        if (DB::transactionLevel() > 0) {
            return $this->projectorContext->replaying($work);
        }

        return DB::transaction(
            fn (): mixed => $this->projectorContext->replaying($work),
        );
    }

    protected function applyWebsiteProfileWasBranched(WebsiteProfileWasBranched $event): void
    {
        $this->projectBranchEvent($event);
    }

    protected function applyProfileWasBranched(ProfileWasBranched $event): void
    {
        $this->projectBranchEvent($event);
    }

    private function currentDispatch(): ProjectorDispatchContext
    {
        $dispatch = $this->projectorContext->currentDispatch();

        if ($dispatch === null) {
            throw new \LogicException('WebsiteProfileBranchProjector requires a projector dispatch context.');
        }

        return $dispatch;
    }

    private function isReservedMainBranchName(string $branchName): bool
    {
        return ProfileBranchName::isReservedMain($branchName);
    }

    private function projectBranchEvent(Event $event): void
    {
        if (! $event instanceof ProfileBranchingEvent) {
            throw new \LogicException(sprintf(
                'WebsiteProfileBranchProjector requires a branching event; "%s" was dispatched.',
                $event::class,
            ));
        }

        $dispatch = $this->currentDispatch();

        if ($dispatch->aggregateType !== ProfileAggregate::TYPE) {
            throw new \LogicException(sprintf(
                'WebsiteProfileBranchProjector only supports aggregate type "%s"; "%s" was dispatched.',
                ProfileAggregate::TYPE,
                $dispatch->aggregateType,
            ));
        }

        $profileId = $this->exactAggregateId($dispatch);
        $branchName = $this->normalizedBranchName($event->branchName());
        $timestamp = $this->formatTimestamp($dispatch->recordedAt);
        $actor = $event->actor();

        $this->withinProjectionTransaction(function () use (
            $event,
            $profileId,
            $branchName,
            $actor,
            $timestamp,
        ): void {
            $this->once($event, function () use (
                $event,
                $profileId,
                $branchName,
                $actor,
                $timestamp,
            ): void {
                $sourceRevisionId = $this->sourceRevisionId($event->sourceRevisionId(), $profileId);

                if (! $this->branchProjectionWriter->upsertNonMainBranch(
                    profileId: $profileId,
                    name: $branchName,
                    headRevisionId: $sourceRevisionId,
                    createdFromRevisionId: $sourceRevisionId,
                    actor: $actor,
                    ts: $timestamp,
                )) {
                    throw new \LogicException(sprintf(
                        'WebsiteProfileBranchProjector requires an existing projected main branch before branching; profile "%s" was not found or has no main branch projection.',
                        $profileId,
                    ));
                }
            });
        });
    }

    /**
     * Keep the processed-event marker and branch upsert atomic when the
     * projector is dispatched outside EventStore::append(), but avoid nested
     * savepoints when append() already opened the surrounding transaction.
     *
     * @param  Closure(): void  $work
     */
    private function withinProjectionTransaction(Closure $work): void
    {
        if (DB::transactionLevel() > 0) {
            $work();

            return;
        }

        DB::transaction($work);
    }

    private function exactAggregateId(ProjectorDispatchContext $dispatch): string
    {
        $aggregateId = $dispatch->aggregateId;
        $trimmedAggregateId = ProfileAggregateId::normalize($aggregateId);

        if ($trimmedAggregateId === '') {
            throw new \LogicException('WebsiteProfileBranchProjector requires a non-empty aggregate id in the projector dispatch context.');
        }

        if ($trimmedAggregateId !== $aggregateId) {
            throw new \LogicException('WebsiteProfileBranchProjector requires an exact aggregate id without surrounding whitespace.');
        }

        if (! ProfileAggregateId::isCanonicalLowercaseUuid($aggregateId)) {
            throw new \LogicException('WebsiteProfileBranchProjector requires a canonical lower-case UUID aggregate id in the projector dispatch context.');
        }

        return $aggregateId;
    }

    private function normalizedBranchName(string $branchName): string
    {
        $normalizedBranchName = ProfileBranchName::normalize($branchName);

        if ($normalizedBranchName === '') {
            throw new \LogicException('WebsiteProfileBranchProjector requires a non-empty branch name after normalization.');
        }

        if (! ProfileBranchName::isSafeAscii($normalizedBranchName)) {
            throw new \LogicException('WebsiteProfileBranchProjector only accepts safe ASCII branch names.');
        }

        if ($this->isReservedMainBranchName($normalizedBranchName)) {
            throw new \LogicException(sprintf(
                'WebsiteProfileBranchProjector rejects reserved branch name "%s".',
                ProfileBranchName::MAIN,
            ));
        }

        return $normalizedBranchName;
    }

    private function sourceRevisionId(string $sourceRevisionId, string $profileId): string
    {
        $normalizedRevisionId = ProfileAggregateId::normalize($sourceRevisionId);

        if (
            $normalizedRevisionId === ''
            || $normalizedRevisionId !== $sourceRevisionId
            || ! ProfileAggregateId::isCanonicalLowercaseUuid($sourceRevisionId)
        ) {
            throw new \LogicException('WebsiteProfileBranchProjector requires a canonical lower-case UUID source revision id.');
        }

        $revisionProfileId = ProfileRevisionView::query()
            ->whereKey($sourceRevisionId)
            ->value('profile_id');

        if (! is_string($revisionProfileId) || $revisionProfileId !== $profileId) {
            throw new \LogicException(sprintf(
                'WebsiteProfileBranchProjector requires source revision "%s" to belong to profile "%s".',
                $sourceRevisionId,
                $profileId,
            ));
        }

        return $sourceRevisionId;
    }

    private function formatTimestamp(DateTimeImmutable $timestamp): string
    {
        return $timestamp
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.u');
    }
}
