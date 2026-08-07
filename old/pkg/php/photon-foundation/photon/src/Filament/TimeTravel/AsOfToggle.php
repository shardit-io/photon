<?php

declare(strict_types=1);

namespace Init\Photon\Filament\TimeTravel;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;

final class AsOfToggle
{
    public const QUERY_KEY = 'photonAsOf';

    private const RESOLVED_TIME_ATTRIBUTE = '_photon_resolved_as_of_time';

    private const RESOLVED_TIME_KNOWN_ATTRIBUTE = '_photon_resolved_as_of_time_known';

    public function fromRequest(?Request $request = null): ?DateTimeImmutable
    {
        $request ??= request();
        $raw = trim((string) $request->query(self::QUERY_KEY, $request->route(self::QUERY_KEY, '')));

        if ($raw === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($raw))->setTimezone(new DateTimeZone('UTC'));
        } catch (\Throwable) {
            return null;
        }
    }

    public function activeFromRequest(?Request $request = null): ?DateTimeImmutable
    {
        $request ??= request();

        if ($request->attributes->get(self::RESOLVED_TIME_KNOWN_ATTRIBUTE) === true) {
            $resolved = $request->attributes->get(self::RESOLVED_TIME_ATTRIBUTE);

            return $resolved instanceof DateTimeImmutable ? $resolved : null;
        }

        return $this->rememberResolvedTime($this->fromRequest($request), $request);
    }

    public function rememberResolvedTime(?DateTimeImmutable $timestamp, ?Request $request = null): ?DateTimeImmutable
    {
        $request ??= request();
        $resolved = $timestamp?->setTimezone(new DateTimeZone('UTC'));

        $request->attributes->set(self::RESOLVED_TIME_KNOWN_ATTRIBUTE, true);
        $request->attributes->set(self::RESOLVED_TIME_ATTRIBUTE, $resolved);

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public function applyToParameters(array $parameters, ?DateTimeImmutable $timestamp = null): array
    {
        $timestamp ??= $this->activeFromRequest();

        if ($timestamp === null) {
            unset($parameters[self::QUERY_KEY]);

            return $parameters;
        }

        $parameters[self::QUERY_KEY] = $timestamp
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.u\Z');

        return $parameters;
    }
}
