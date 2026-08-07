<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Bulk;

use Init\Photon\VersionedState\Operations\CompensatingWorkflow;
use LogicException;

final readonly class BulkActionReversibility
{
    private function __construct(
        public string $kind,
        public ?string $compensationWorkflow = null,
        public ?string $compensationLabel = null,
        public ?string $reason = null,
        public ?string $suggestedAction = null,
    ) {}

    public static function stateOnly(): self
    {
        return new self('state_only');
    }

    public static function compensating(string $workflowClass, ?string $label = null): self
    {
        if (! is_a($workflowClass, CompensatingWorkflow::class, true)) {
            throw new LogicException(sprintf(
                'BulkActionReversibility::compensating() expects a %s class, got [%s].',
                CompensatingWorkflow::class,
                $workflowClass,
            ));
        }

        return new self('compensating', compensationWorkflow: $workflowClass, compensationLabel: $label);
    }

    public static function irreversible(string $reason, ?string $suggestedAction = null): self
    {
        return new self('irreversible', reason: $reason, suggestedAction: $suggestedAction);
    }

    public function supportsDirectRevert(): bool
    {
        return $this->kind === 'state_only';
    }

    /**
     * @return array<string, mixed>
     */
    public function reversibilityContext(): array
    {
        $context = [];

        if ($this->compensationWorkflow !== null) {
            $context['compensation_workflow'] = $this->compensationWorkflow;
        }

        if ($this->compensationLabel !== null) {
            $context['compensation_label'] = $this->compensationLabel;
        }

        if ($this->reason !== null) {
            $context['reason'] = $this->reason;
        }

        if ($this->suggestedAction !== null) {
            $context['suggested_action'] = $this->suggestedAction;
        }

        return $context;
    }
}
