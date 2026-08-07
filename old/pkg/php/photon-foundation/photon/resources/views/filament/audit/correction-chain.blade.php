@php
    /** @var \Init\Photon\Filament\Audit\CorrectionChainView $view */
    $row = $view->row();
    $targetId = $view->correctionTargetId();
    $targetRow = $view->correctionTargetRow();
    $correctingRow = $view->correctingRow();
@endphp

@if ($targetId !== null)
    @if ($targetRow !== null)
        <a href="#event-{{ e($targetId) }}" class="text-primary-700 underline">
            Corrects {{ $view->rowLabel($targetRow) }}
        </a>
    @else
        <span class="text-amber-700">Correction target is outside the loaded history window.</span>
    @endif
@elseif ($view->isCorrectedTarget())
    @if ($correctingRow !== null)
        <a href="#event-{{ e((string) $correctingRow['event_id']) }}" class="text-amber-700 underline">
            Marked corrected by {{ $view->rowLabel($correctingRow) }}
        </a>
    @else
        <span class="text-amber-700">Marked corrected outside the loaded history window.</span>
    @endif
@else
    <span class="text-gray-500">—</span>
@endif
