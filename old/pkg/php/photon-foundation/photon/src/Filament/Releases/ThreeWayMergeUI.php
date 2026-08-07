<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Releases;

use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\Releases\StaleDraftResolution;

final class ThreeWayMergeUI
{
    /**
     * @param  array<string, mixed>  $submittedData
     * @param  array<string, mixed>|null  $submittedActionData
     */
    public function open(
        object $component,
        Model $record,
        StaleDraftResolution $resolution,
        array $submittedData,
        ?array $submittedActionData = null,
    ): ThreeWayMergeSession {
        if (property_exists($component, 'photonThreeWayMergeState')) {
            $component->photonThreeWayMergeState = [
                'record_key' => (string) $record->getKey(),
                'aggregate_type' => $resolution->aggregateType,
                'aggregate_id' => $resolution->aggregateId,
                'release_id' => $resolution->releaseId,
                'mode' => $resolution->mode,
                'draft_changed_paths' => $resolution->draftChangedPaths,
                'released_changed_paths' => $resolution->releasedChangedPaths,
                'base' => $resolution->surface?->base ?? [],
                'current' => $resolution->surface?->current ?? [],
                'draft' => $resolution->surface?->draft ?? [],
                'expected_aggregate_version' => $this->expectedAggregateVersionFromComponent($component),
                'submitted_data' => $submittedData,
                'submitted_action_data' => $submittedActionData,
            ];
        }

        Notification::make()
            ->warning()
            ->title('Черновик устарел после публикации релиза')
            ->body('Ваши данные сохранены в форме. Сверьте базовую, текущую и черновую версии перед повторной отправкой.')
            ->persistent()
            ->send();

        return new ThreeWayMergeSession(
            $resolution,
            $submittedData,
            $submittedActionData,
            function (array $fieldSelections) use ($component): void {
                $this->submit($component, $fieldSelections);
            },
            function () use ($component): void {
                $this->close($component);
            },
        );
    }

    /**
     * @param  array<string, string>  $fieldSelections
     */
    public function submit(object $component, array $fieldSelections): void
    {
        $state = $this->state($component);

        if ($state === []) {
            throw new \LogicException('No pending three-way merge state is available.');
        }

        if (! $component instanceof HandlesThreeWayMergeSubmission) {
            throw new \LogicException(sprintf(
                'Component [%s] must implement [%s] to submit a three-way merge.',
                $component::class,
                HandlesThreeWayMergeSubmission::class,
            ));
        }

        $component->submitThreeWayMerge($fieldSelections, $state);
    }

    /**
     * @return array<string, mixed>
     */
    public function state(object $component): array
    {
        if (! property_exists($component, 'photonThreeWayMergeState')) {
            return [];
        }

        $state = $component->photonThreeWayMergeState;

        return is_array($state) ? $state : [];
    }

    public function close(object $component): void
    {
        if (property_exists($component, 'photonThreeWayMergeState')) {
            $component->photonThreeWayMergeState = [];
        }
    }

    private function expectedAggregateVersionFromComponent(object $component): ?int
    {
        if (! property_exists($component, 'photonEventSourcedFormState')) {
            return null;
        }

        $state = $component->photonEventSourcedFormState;

        if (! is_array($state)) {
            return null;
        }

        $expected = $state['expected_aggregate_versions']['default']['expected_aggregate_version'] ?? null;

        return is_numeric($expected) ? max(0, (int) $expected) : null;
    }
}
