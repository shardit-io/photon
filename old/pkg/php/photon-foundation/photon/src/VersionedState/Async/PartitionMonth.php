<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

final readonly class PartitionMonth
{
    public function __construct(
        public string $key,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAtExclusive,
    ) {}

    public static function fromDateTime(DateTimeInterface $value): self
    {
        $utc = DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'));
        $startsAt = $utc->setDate((int) $utc->format('Y'), (int) $utc->format('m'), 1)
            ->setTime(0, 0, 0, 0);

        return new self(
            key: $startsAt->format('Y-m'),
            startsAt: $startsAt,
            endsAtExclusive: $startsAt->add(new DateInterval('P1M')),
        );
    }

    public static function fromKey(string $key): self
    {
        $startsAt = new DateTimeImmutable(sprintf('%s-01 00:00:00 UTC', $key));

        return self::fromDateTime($startsAt);
    }

    public function contains(DateTimeInterface $value): bool
    {
        $utc = DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'));

        return $utc >= $this->startsAt && $utc < $this->endsAtExclusive;
    }
}
