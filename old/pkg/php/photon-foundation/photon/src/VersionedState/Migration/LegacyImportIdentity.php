<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Migration;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\EventStore;

final class LegacyImportIdentity
{
    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    public function eventIdFor(LegacyRecordIdentity $identity): string
    {
        $hash = sha1(sprintf(
            'photon:%s:%s',
            $identity->legacySource,
            $identity->legacyRecordId,
        ));

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 12, 4),
            substr($hash, 16, 4),
            substr($hash, 20, 12),
        );
    }

    public function alreadyImported(LegacyRecordIdentity $identity): bool
    {
        return $this->connection()->table(EventStore::TABLE)
            ->where('event_id', $this->eventIdFor($identity))
            ->exists();
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
