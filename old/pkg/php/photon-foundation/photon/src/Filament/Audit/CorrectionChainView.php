<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Audit;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

final class CorrectionChainView implements Htmlable
{
    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $visibleRows
     */
    private function __construct(
        private readonly array $row,
        private readonly array $visibleRows,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $visibleRows
     */
    public static function forHistoryRow(array $row, array $visibleRows): self
    {
        return new self($row, $visibleRows);
    }

    /**
     * @return array<string, mixed>
     */
    public function row(): array
    {
        return $this->row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function visibleRows(): array
    {
        return $this->visibleRows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function correctionTargetRow(): ?array
    {
        $targetEventId = $this->correctionTargetId();

        if ($targetEventId === null) {
            return null;
        }

        foreach ($this->visibleRows as $row) {
            if (($row['event_id'] ?? null) === $targetEventId) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function correctingRow(): ?array
    {
        if (! $this->isCorrectedTarget()) {
            return null;
        }

        $eventId = (string) ($this->row['event_id'] ?? '');

        foreach ($this->visibleRows as $row) {
            if (($row['corrects_event_id'] ?? null) === $eventId) {
                return $row;
            }
        }

        return null;
    }

    public function correctionTargetId(): ?string
    {
        $targetEventId = $this->row['corrects_event_id'] ?? null;

        return is_string($targetEventId) && $targetEventId !== '' ? $targetEventId : null;
    }

    public function isCorrectedTarget(): bool
    {
        return (bool) ($this->row['is_corrected_target'] ?? false);
    }

    public function render(): View
    {
        return view()->file(__DIR__.'/../../../resources/views/filament/audit/correction-chain.blade.php', [
            'view' => $this,
        ]);
    }

    public function toHtml(): string
    {
        return $this->render()->render();
    }

    public function toHtmlString(): HtmlString
    {
        return new HtmlString($this->toHtml());
    }

    /**
     * @param  array<string, mixed>|null  $row
     */
    public function rowLabel(?array $row): string
    {
        if ($row === null) {
            return 'revision';
        }

        $label = $row['label'] ?? $row['event_type'] ?? $row['event_id'] ?? 'revision';

        return is_string($label) && $label !== '' ? $label : 'revision';
    }
}
