<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Operations;

use Init\Photon\VersionedState\Operations\OperationView;
use Init\Photon\VersionedState\Operations\Reversibility;

final class CompensationConfirmModal
{
    public static function heading(OperationView $record): string
    {
        if ($record->reversibility === Reversibility::Compensating) {
            return 'Attempt compensation workflow?';
        }

        return 'Revert operation?';
    }

    public static function content(OperationView $record): string
    {
        if ($record->reversibility === Reversibility::Compensating) {
            $label = self::compensationLabel($record);

            return sprintf(
                '%s This starts a compensation attempt, not a direct revert. Photon will launch a workflow that tries to offset the original operation, and the original row will remain in history unchanged.',
                $label === null ? 'This operation requires compensation.' : sprintf('%s will run as a compensation attempt.', $label),
            );
        }

        return 'Photon will append inverse events to revert the original operation where durable inverse events are available.';
    }

    public static function submitLabel(OperationView $record): string
    {
        if ($record->reversibility === Reversibility::Compensating) {
            return self::compensationLabel($record) ?? 'Start compensation attempt';
        }

        return 'Revert operation';
    }

    private static function compensationLabel(OperationView $record): ?string
    {
        $context = $record->parameters['reversibility_context'] ?? null;

        if (! is_array($context)) {
            return null;
        }

        $label = $context['compensation_label'] ?? null;

        return is_string($label) && trim($label) !== '' ? $label : null;
    }
}
