<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use InvalidArgumentException;

final class SnapshotScheduleRegistrar
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function register(Schedule $schedule, array $config): void
    {
        foreach ($this->takeDefinitions($config['take'] ?? []) as $index => $definition) {
            $arguments = [
                'aggregateType' => $definition['aggregate_type'],
            ];

            if ($definition['mode'] === 'queued') {
                $arguments['--queued'] = true;
                $arguments['--limit'] = $definition['limit'];
            } elseif ($definition['limit'] !== null) {
                $arguments['--limit'] = $definition['limit'];
            }

            $event = $schedule->command('photon:snapshot:take', $arguments);
            $event->withoutOverlapping();

            $this->applyCadence($event, $definition['cadence'], sprintf(
                'photon.versioned_state.snapshots.schedule.take.%d.cadence',
                $index,
            ));
        }

        $prune = $this->pruneDefinition($config['prune'] ?? null);

        if ($prune !== null) {
            $event = $schedule->command('photon:snapshot:prune', [
                '--keep' => $prune['keep_days'],
            ]);
            $event->withoutOverlapping();

            $this->applyCadence($event, $prune['cadence'], 'photon.versioned_state.snapshots.schedule.prune.cadence');
        }

        $validate = $this->validateDefinition($config['validate'] ?? null);

        if ($validate !== null) {
            $event = $schedule->command('photon:replay:validate-snapshots', [
                '--limit' => $validate['limit'],
            ]);
            $event->withoutOverlapping();

            $this->applyCadence($event, $validate['cadence'], 'photon.versioned_state.snapshots.schedule.validate.cadence');
        }
    }

    /**
     * @return list<array{aggregate_type:string,cadence:string,mode:string,limit:?int}>
     */
    private function takeDefinitions(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if (! is_array($value)) {
            throw new InvalidArgumentException('photon.versioned_state.snapshots.schedule.take must be a list.');
        }

        $definitions = [];

        foreach (array_values($value) as $index => $definition) {
            if (! is_array($definition)) {
                throw new InvalidArgumentException(sprintf(
                    'photon.versioned_state.snapshots.schedule.take.%d must be an array.',
                    $index,
                ));
            }

            $aggregateType = trim((string) ($definition['aggregate_type'] ?? ''));
            $cadence = trim((string) ($definition['cadence'] ?? ''));
            $mode = trim((string) ($definition['mode'] ?? 'queued'));
            $limit = array_key_exists('limit', $definition)
                ? (int) $definition['limit']
                : null;

            if ($aggregateType === '') {
                throw new InvalidArgumentException(sprintf(
                    'photon.versioned_state.snapshots.schedule.take.%d.aggregate_type must be a non-empty string.',
                    $index,
                ));
            }

            if ($cadence === '') {
                throw new InvalidArgumentException(sprintf(
                    'photon.versioned_state.snapshots.schedule.take.%d.cadence must be a non-empty string.',
                    $index,
                ));
            }

            if (! in_array($mode, ['full', 'queued'], true)) {
                throw new InvalidArgumentException(sprintf(
                    'photon.versioned_state.snapshots.schedule.take.%d.mode must be one of [full, queued].',
                    $index,
                ));
            }

            if ($limit !== null && $limit < 1) {
                throw new InvalidArgumentException(sprintf(
                    'photon.versioned_state.snapshots.schedule.take.%d.limit must be a positive integer when present.',
                    $index,
                ));
            }

            if ($mode === 'full' && $limit === null) {
                throw new InvalidArgumentException(sprintf(
                    'photon.versioned_state.snapshots.schedule.take.%d.limit must be provided for explicit full-mode schedules.',
                    $index,
                ));
            }

            $definitions[] = [
                'aggregate_type' => $aggregateType,
                'cadence' => $cadence,
                'mode' => $mode,
                'limit' => $mode === 'queued'
                    ? ($limit ?? 100)
                    : $limit,
            ];
        }

        return $definitions;
    }

    /**
     * @return array{keep_days:int,cadence:string}|null
     */
    private function pruneDefinition(mixed $value): ?array
    {
        if ($value === null || $value === []) {
            return null;
        }

        if (! is_array($value)) {
            throw new InvalidArgumentException('photon.versioned_state.snapshots.schedule.prune must be an array.');
        }

        $keepDays = (int) ($value['keep_days'] ?? 0);
        $cadence = trim((string) ($value['cadence'] ?? ''));

        if ($keepDays < 1) {
            throw new InvalidArgumentException('photon.versioned_state.snapshots.schedule.prune.keep_days must be a positive integer.');
        }

        if ($cadence === '') {
            throw new InvalidArgumentException('photon.versioned_state.snapshots.schedule.prune.cadence must be a non-empty string.');
        }

        return [
            'keep_days' => $keepDays,
            'cadence' => $cadence,
        ];
    }

    /**
     * @return array{limit:int,cadence:string}|null
     */
    private function validateDefinition(mixed $value): ?array
    {
        if ($value === null || $value === []) {
            return null;
        }

        if (! is_array($value)) {
            throw new InvalidArgumentException('photon.versioned_state.snapshots.schedule.validate must be an array.');
        }

        $limit = (int) ($value['limit'] ?? 0);
        $cadence = trim((string) ($value['cadence'] ?? ''));

        if ($limit < 1) {
            throw new InvalidArgumentException('photon.versioned_state.snapshots.schedule.validate.limit must be a positive integer.');
        }

        if ($cadence === '') {
            throw new InvalidArgumentException('photon.versioned_state.snapshots.schedule.validate.cadence must be a non-empty string.');
        }

        return [
            'limit' => $limit,
            'cadence' => $cadence,
        ];
    }

    private function applyCadence(Event $event, string $cadence, string $configPath): void
    {
        match ($cadence) {
            'everyFiveMinutes' => $event->everyFiveMinutes(),
            'everyTenMinutes' => $event->everyTenMinutes(),
            'everyFifteenMinutes' => $event->everyFifteenMinutes(),
            'everyThirtyMinutes' => $event->everyThirtyMinutes(),
            'hourly' => $event->hourly(),
            'daily' => $event->daily(),
            'weekly' => $event->weekly(),
            'monthly' => $event->monthly(),
            default => throw new InvalidArgumentException(sprintf(
                'Unsupported cadence [%s] at [%s].',
                $cadence,
                $configPath,
            )),
        };
    }
}
