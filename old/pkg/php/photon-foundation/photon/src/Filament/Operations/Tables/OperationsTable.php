<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Operations\Tables;

use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Init\Photon\Filament\Operations\CompensationConfirmModal;
use Init\Photon\VersionedState\Operations\CompensatingWorkflow;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\OperationReverter;
use Init\Photon\VersionedState\Operations\OperationView;
use Init\Photon\VersionedState\Operations\Reversibility;
use Init\Photon\VersionedState\Sagas\SagaRegistry;

final class OperationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('started_at', 'desc')
            ->columns([
                TextColumn::make('kind')
                    ->label('Kind')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('reversibility')
                    ->label('Reversibility')
                    ->badge()
                    ->description(static fn (OperationView $record): ?string => self::revertGuidance($record))
                    ->wrap()
                    ->sortable(),
                TextColumn::make('parent_operation_id')
                    ->label('Parent')
                    ->toggleable(),
                TextColumn::make('actor')
                    ->label('Actor')
                    ->toggleable(),
                TextColumn::make('started_at')
                    ->label('Started')
                    ->since()
                    ->sortable(),
                TextColumn::make('completed_at')
                    ->label('Completed')
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('kind')
                    ->label('Kind')
                    ->options(fn (): array => OperationView::query()
                        ->distinct()
                        ->orderBy('kind')
                        ->pluck('kind', 'kind')
                        ->all()),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        Operation::STATUS_STARTED => 'started',
                        Operation::STATUS_COMPLETED => 'completed',
                        Operation::STATUS_FAILED => 'failed',
                        Operation::STATUS_REVERTED => 'reverted',
                    ]),
                SelectFilter::make('reversibility')
                    ->label('Reversibility')
                    ->options([
                        Reversibility::StateOnly->value => Reversibility::StateOnly->value,
                        Reversibility::Compensating->value => Reversibility::Compensating->value,
                        Reversibility::Irreversible->value => Reversibility::Irreversible->value,
                    ]),
            ])
            ->recordActions([
                Action::make('revert')
                    ->label('Revert')
                    ->disabled(static fn (OperationView $record): bool => self::revertDisabled($record))
                    ->tooltip(static fn (OperationView $record): ?string => self::revertTooltip($record))
                    ->requiresConfirmation(static fn (OperationView $record): bool => ! self::revertDisabled($record))
                    ->modalHeading(static fn (OperationView $record): string => CompensationConfirmModal::heading($record))
                    ->modalContent(static fn (OperationView $record): string => CompensationConfirmModal::content($record))
                    ->modalSubmitActionLabel(static fn (OperationView $record): string => CompensationConfirmModal::submitLabel($record))
                    ->action(static fn (OperationView $record) => app(OperationReverter::class)->revert((string) $record->getKey())),
            ])
            ->toolbarActions([]);
    }

    public static function revertDisabled(OperationView $record): bool
    {
        if (self::isCompensationAttempt($record)) {
            return true;
        }

        if ($record->status === Operation::STATUS_REVERTED) {
            return true;
        }

        if (! in_array($record->status, [Operation::STATUS_COMPLETED, Operation::STATUS_FAILED], true)) {
            return true;
        }

        return match ($record->reversibility) {
            Reversibility::StateOnly => false,
            Reversibility::Compensating => ! self::hasRunnableCompensationWorkflow($record),
            Reversibility::Irreversible => true,
        };
    }

    public static function revertTooltip(OperationView $record): ?string
    {
        return self::revertGuidance($record);
    }

    public static function revertGuidance(OperationView $record): string
    {
        if (self::isCompensationAttempt($record)) {
            return self::compensationAttemptGuidance($record);
        }

        if ($record->status === Operation::STATUS_REVERTED) {
            return 'This operation has already been reverted.';
        }

        if (! in_array($record->status, [Operation::STATUS_COMPLETED, Operation::STATUS_FAILED], true)) {
            return match ($record->reversibility) {
                Reversibility::Compensating => 'This operation must finish before Photon can attempt compensation.',
                default => 'This operation must finish before Photon can act on a revert request.',
            };
        }

        return match ($record->reversibility) {
            Reversibility::StateOnly => 'This operation can be reverted directly by appending persisted inverse events.',
            Reversibility::Compensating => self::compensationGuidance($record),
            Reversibility::Irreversible => self::irreversibleGuidance($record),
        };
    }

    private static function compensationGuidance(OperationView $record): string
    {
        if (! self::hasRunnableCompensationWorkflow($record)) {
            return 'This operation requires compensation, but no runnable compensation workflow was persisted with the original operation.';
        }

        $context = self::reversibilityContext($record);
        $label = $context['compensation_label'] ?? null;

        if (is_string($label) && trim($label) !== '') {
            return sprintf('%s starts as a compensation attempt, not a direct revert.', $label);
        }

        return 'This operation requires a compensation attempt, not a direct revert.';
    }

    private static function irreversibleGuidance(OperationView $record): string
    {
        $context = self::reversibilityContext($record);
        $reason = $context['reason'] ?? null;
        $suggestedAction = $context['suggested_action'] ?? null;

        $guidance = is_string($reason) && trim($reason) !== ''
            ? $reason
            : 'This operation cannot be reverted because it may already have effects outside Photon.';

        if (is_string($suggestedAction) && trim($suggestedAction) !== '') {
            $guidance .= ' Suggested action: '.$suggestedAction;
        }

        return $guidance;
    }

    private static function compensationAttemptGuidance(OperationView $record): string
    {
        $context = self::reversibilityContext($record);
        $reason = $context['reason'] ?? null;
        $suggestedAction = $context['suggested_action'] ?? null;

        $guidance = is_string($reason) && trim($reason) !== ''
            ? $reason
            : 'Compensation attempts are audit records and cannot be reverted directly.';

        if (is_string($suggestedAction) && trim($suggestedAction) !== '') {
            $guidance .= ' Suggested action: '.$suggestedAction;
        }

        return $guidance;
    }

    private static function hasRunnableCompensationWorkflow(OperationView $record): bool
    {
        $workflow = self::reversibilityContext($record)['compensation_workflow'] ?? null;

        return is_string($workflow)
            && trim($workflow) !== ''
            && is_a($workflow, CompensatingWorkflow::class, true)
            && app(SagaRegistry::class)->hasWorkflowClass($workflow);
    }

    /**
     * @return array<string, mixed>
     */
    private static function reversibilityContext(OperationView $record): array
    {
        $context = $record->parameters['reversibility_context'] ?? null;

        return is_array($context) ? $context : [];
    }

    private static function isCompensationAttempt(OperationView $record): bool
    {
        return $record->parent_operation_id !== null
            && (
                str_starts_with($record->kind, 'bulk-compensation.')
                || str_starts_with($record->kind, 'compensation.')
            );
    }
}
