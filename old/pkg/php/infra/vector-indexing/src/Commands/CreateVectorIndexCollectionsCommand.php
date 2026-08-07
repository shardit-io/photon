<?php

namespace Init\VectorIndexing\Commands;

use Illuminate\Console\Command;
use Init\VectorIndexing\Actions\CreateVectorIndexCollectionsAction;

class CreateVectorIndexCollectionsCommand extends Command
{
    public const NAME = 'vector-indexing:qdrant-create-collections';

    protected $signature = self::NAME . '
        {indexes?* : Registered index keys to create. If omitted, all indexes are created}
        {--recreate : Drop existing collections before re-creating them}';

    protected $description = 'Create or recreate Qdrant collections used by registered vector indexes.';

    public function handle(CreateVectorIndexCollectionsAction $createCollections): int
    {
        $results = $createCollections->execute(
            indexKeys: $this->selectedIndexes(),
            recreate: (bool) $this->option('recreate'),
        );

        foreach ($results as $indexKey => $collection) {
            $this->line(sprintf('%s=%s', $indexKey, $collection));
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>|null
     */
    private function selectedIndexes(): ?array
    {
        $indexes = array_values(array_unique(array_filter(
            $this->argument('indexes') ?? [],
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        )));

        return $indexes === [] ? null : $indexes;
    }
}
