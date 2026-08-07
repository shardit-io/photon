<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Pii;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\StoredEventEnvelope;

final class PiiSubjectEventIndex
{
    public const TABLE = 'photon_pii_subject_event_links';

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly PiiFieldOwnershipResolver $ownership,
    ) {}

    public function indexEvent(Event $event, StoredEventEnvelope $storedEvent): void
    {
        if (! $event instanceof HasPiiSubjects) {
            return;
        }

        $subjectMap = $this->ownership->subjectMapForEvent($event);

        if ($subjectMap === []) {
            return;
        }

        $timestamp = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.uP');
        $rows = [];

        foreach ($this->ownership->encryptedFieldPropertiesForClass($event::class) as $property) {
            $value = $property->getValue($event);

            if (! $value instanceof EncryptedField) {
                continue;
            }

            $subject = $this->ownership->resolveSubject($property->getName(), $subjectMap, $value);

            if ($subject === null || $subject === '') {
                continue;
            }

            $rows[] = [
                'subject' => $subject,
                'event_id' => $storedEvent->eventId,
                'aggregate_type' => $storedEvent->aggregateType,
                'aggregate_id' => $storedEvent->aggregateId,
                'event_type' => $storedEvent->eventType,
                'append_order' => $storedEvent->appendOrder,
                'field_name' => $property->getName(),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        if ($rows === []) {
            return;
        }

        $this->db->table(self::TABLE)->upsert(
            $rows,
            ['subject', 'event_id', 'field_name'],
            ['aggregate_type', 'aggregate_id', 'event_type', 'append_order', 'updated_at'],
        );
    }
}
