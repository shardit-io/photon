<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Query\Processors\Processor;

final class ReadOnlyProjectionQueryBuilder extends Builder
{
    public function __construct(
        ConnectionInterface $connection,
        ?Grammar $grammar = null,
        ?Processor $processor = null,
        private readonly string $modelClass = '',
    ) {
        parent::__construct($connection, $grammar, $processor);
    }

    public function insert(array $values)
    {
        $this->guardProjectionWrite('insert');

        return parent::insert($values);
    }

    public function insertOrIgnore(array $values)
    {
        $this->guardProjectionWrite('insertOrIgnore');

        return parent::insertOrIgnore($values);
    }

    public function insertGetId(array $values, $sequence = null)
    {
        $this->guardProjectionWrite('insertGetId');

        return parent::insertGetId($values, $sequence);
    }

    public function insertUsing(array $columns, $query)
    {
        $this->guardProjectionWrite('insertUsing');

        return parent::insertUsing($columns, $query);
    }

    public function insertOrIgnoreUsing(array $columns, $query)
    {
        $this->guardProjectionWrite('insertOrIgnoreUsing');

        return parent::insertOrIgnoreUsing($columns, $query);
    }

    public function update(array $values)
    {
        $this->guardProjectionWrite('update');

        return parent::update($values);
    }

    public function updateOrInsert(array $attributes, array|callable $values = [])
    {
        $this->guardProjectionWrite('updateOrInsert');

        return parent::updateOrInsert($attributes, $values);
    }

    public function upsert(array $values, array|string $uniqueBy, ?array $update = null)
    {
        $this->guardProjectionWrite('upsert');

        return parent::upsert($values, $uniqueBy, $update);
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        $this->guardProjectionWrite('increment');

        return parent::increment($column, $amount, $extra);
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        $this->guardProjectionWrite('decrement');

        return parent::decrement($column, $amount, $extra);
    }

    public function delete($id = null)
    {
        $this->guardProjectionWrite('delete');

        return parent::delete($id);
    }

    public function truncate()
    {
        $this->guardProjectionWrite('truncate');

        return parent::truncate();
    }

    private function guardProjectionWrite(string $operation): void
    {
        $context = app(ProjectorContext::class);

        if (! $context->isApplying()) {
            throw ProjectionWriteForbiddenException::forModel($this->modelClass, $operation);
        }
    }
}
