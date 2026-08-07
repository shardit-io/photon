<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Telemetry;

/**
 * Per-budget evaluation record. status:
 *   passed                — observed percentile <= threshold
 *   failed                — observed percentile >  threshold
 *   skipped               — non-required budget, histogram not recorded
 *   insufficient_samples  — required budget, no/too-few samples
 */
final class BudgetEntry
{
    public const STATUS_PASSED = 'passed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_INSUFFICIENT_SAMPLES = 'insufficient_samples';

    public function __construct(
        public string $metric,
        public string $percentile,
        public float $thresholdSeconds,
        public ?float $observedSeconds,
        public string $status,
        public ?string $reason = null,
        public int $sampleCount = 0,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'metric' => $this->metric,
            'percentile' => $this->percentile,
            'thresholdSeconds' => $this->thresholdSeconds,
            'observedSeconds' => $this->observedSeconds,
            'status' => $this->status,
            'reason' => $this->reason,
            'sampleCount' => $this->sampleCount,
        ];
    }
}
