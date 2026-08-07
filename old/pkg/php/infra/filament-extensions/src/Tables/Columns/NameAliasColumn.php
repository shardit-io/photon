<?php

namespace Init\Filament\Extensions\Tables\Columns;

use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

class NameAliasColumn extends TextColumn
{
    protected string $view = 'core::filament.tables.columns.name-alias-column';

    protected string $aliasAttribute = 'alias';

    protected function setUp(): void
    {
        parent::setUp();

        $this->searchable(
            query: fn(Builder $query, string $search): Builder => $query->where(
                fn(Builder $query) => $query
                    ->where($this->getPrimaryColumn(), 'ilike', "%{$search}%")
                    ->orWhere($this->getAliasAttribute(), 'ilike', "%{$search}%"),
            ),
        );
    }

    public function alias(string $attribute): static
    {
        $this->aliasAttribute = $attribute;

        return $this;
    }

    public function getAliasAttribute(): string
    {
        return $this->aliasAttribute;
    }

    public function getAliasValue(mixed $record): ?string
    {
        return data_get($record, $this->aliasAttribute);
    }

    protected function getPrimaryColumn(): string
    {
        return $this->getName();
    }
}
