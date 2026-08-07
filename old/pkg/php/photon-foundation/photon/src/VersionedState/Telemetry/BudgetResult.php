<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

final class BudgetResult
{
    /**
     * @param  list<BudgetEntry>  $entries
     */
    public function __construct(private array $entries) {}

    /**
     * @return list<BudgetEntry>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    public function overallPassed(): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry->status === BudgetEntry::STATUS_FAILED
                || $entry->status === BudgetEntry::STATUS_INSUFFICIENT_SAMPLES) {
                return false;
            }
        }
        return true;
    }

    /**
     * @return list<BudgetEntry>
     */
    public function failures(): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn (BudgetEntry $e): bool => $e->status === BudgetEntry::STATUS_FAILED
                || $e->status === BudgetEntry::STATUS_INSUFFICIENT_SAMPLES,
        ));
    }

    /**
     * @return array{overallPassed: bool, entries: list<array<string,mixed>>}
     */
    public function toArray(): array
    {
        return [
            'overallPassed' => $this->overallPassed(),
            'entries' => array_map(static fn (BudgetEntry $e) => $e->toArray(), $this->entries),
        ];
    }
}
