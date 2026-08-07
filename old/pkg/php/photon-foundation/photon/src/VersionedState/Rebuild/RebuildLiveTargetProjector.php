<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Rebuild;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\Rebuild\Events\RebuildTargetSwitched;

final class RebuildLiveTargetProjector extends Projector
{
    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    protected function applyRebuildTargetSwitched(RebuildTargetSwitched $event): void
    {
        $this->connection()->table(OperationalGuards::LIVE_TARGETS_TABLE)->updateOrInsert(
            ['projection_type' => $event->projectionType],
            [
                'live_target' => $event->toTarget,
                'updated_at' => $this->formatTimestamp($event->switchedAt),
            ],
        );
    }

    private function formatTimestamp(DateTimeImmutable $timestamp): string
    {
        return $timestamp->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
