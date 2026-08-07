<?php

namespace Init\Review\Support;

use Illuminate\Database\Eloquent\Model;

class ReviewSubjectRegistry
{
    /**
     * @var array<class-string<Model>, ReviewSubjectDefinition>
     */
    protected array $subjects = [];

    /**
     * @param class-string<Model> $modelClass
     */
    public function register(string $modelClass, string $label, string $recordLabelAttribute): void
    {
        $this->subjects[$modelClass] = new ReviewSubjectDefinition(
            modelClass: $modelClass,
            label: $label,
            recordLabelAttribute: $recordLabelAttribute,
        );
    }

    public function options(): array
    {
        $options = [];

        foreach ($this->subjects as $definition) {
            $options[$definition->modelClass] = $definition->label;
        }

        return $options;
    }

    public function recordOptions(string $modelClass): array
    {
        $definition = $this->subjects[$modelClass] ?? null;

        if (! $definition) {
            return [];
        }

        $subjectModelClass = $definition->modelClass;

        /** @var Model $model */
        $model = new $subjectModelClass();
        $keyName = $model->getKeyName();

        return $subjectModelClass::query()
            ->orderBy($definition->recordLabelAttribute)
            ->pluck($definition->recordLabelAttribute, $keyName)
            ->all();
    }

    public function labelForType(?string $modelClass): ?string
    {
        return $modelClass ? ($this->subjects[$modelClass]->label ?? null) : null;
    }

    public function labelForRecord(?Model $record): ?string
    {
        if (! $record) {
            return null;
        }

        $definition = $this->subjects[$record::class] ?? null;

        if (! $definition) {
            return method_exists($record, '__toString')
                ? (string) $record
                : class_basename($record);
        }

        return (string) data_get($record, $definition->recordLabelAttribute, $record->getKey());
    }
}
