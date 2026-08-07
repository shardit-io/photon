<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Releases;

use Init\Photon\VersionedState\Releases\StaleDraftResolution;

final class ThreeWayMergeSession
{
    /**
     * @param  array<string, mixed>  $submittedData
     * @param  array<string, mixed>|null  $submittedActionData
     * @param  \Closure(array<string, string>): void  $submit
     * @param  \Closure(): void  $close
     */
    public function __construct(
        public readonly StaleDraftResolution $resolution,
        public readonly array $submittedData,
        public readonly ?array $submittedActionData,
        private readonly \Closure $submit,
        private readonly \Closure $close,
    ) {}

    /**
     * @param  array<string, string>  $fieldSelections
     */
    public function submit(array $fieldSelections): void
    {
        ($this->submit)($fieldSelections);
    }

    public function close(): void
    {
        ($this->close)();
    }
}
