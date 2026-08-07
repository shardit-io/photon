<?php

declare(strict_types=1);

namespace Init\Publication\Filament\Cluster\Resources\Publications\Pages;

use Init\Photon\Filament\Audit\HistoryTab;
use Init\Publication\Commands\RestoreFromRevision;
use Init\Publication\Filament\Cluster\Resources\Publications\Pages\Concerns\InteractsWithPublicationRecordActions;
use Init\Publication\Filament\Cluster\Resources\Publications\PublicationResource;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEventQuery;

class RevisionHistory extends HistoryTab
{
    use InteractsWithPublicationRecordActions;

    protected static string $resource = PublicationResource::class;

    protected static ?string $title = 'Revision history';

    public function restoreRevision(string $revisionEventId): void
    {
        $record = $this->currentPublicationRecord();
        $this->forgetHistoryCache();

        $this->runPublicationAction(
            new RestoreFromRevision(
                aggregateId: (string) $record->getKey(),
                revisionEventId: $revisionEventId,
                expectedAggregateVersion: $this->expectedAggregateVersionForRecord(),
            ),
            $this->expectedAggregateVersionForRecord() + 1,
        );
    }

    public function getBreadcrumb(): string
    {
        return 'History';
    }

    /**
     * @return array<string, mixed>
     */
    protected function publicationEditorState(Publication $record): array
    {
        return app(PublicationEventQuery::class)->editorState($record, surface: 'draft');
    }

    private function currentPublicationRecord(): Publication
    {
        $record = $this->currentAuthorizedRecord();

        if (! $record instanceof Publication) {
            throw new \LogicException('Publication history expects a publication record.');
        }

        return $record;
    }
}
