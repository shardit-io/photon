<?php

declare(strict_types=1);

namespace Init\Photon\Profiles\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Query\Processors\Processor;
use Init\Photon\Profiles\Exceptions\ProfileRevisionReadonlyException;

final class ReadOnlyWebsiteProfileRevisionQueryBuilder extends Builder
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
        $this->guard('insert');

        return parent::insert($values);
    }

    public function insertOrIgnore(array $values)
    {
        $this->guard('insertOrIgnore');

        return parent::insertOrIgnore($values);
    }

    public function insertGetId(array $values, $sequence = null)
    {
        $this->guard('insertGetId');

        return parent::insertGetId($values, $sequence);
    }

    public function update(array $values)
    {
        $this->guard('update');

        return parent::update($values);
    }

    public function updateOrInsert(array $attributes, array|callable $values = [])
    {
        $this->guard('updateOrInsert');

        return parent::updateOrInsert($attributes, $values);
    }

    public function upsert(array $values, array|string $uniqueBy, ?array $update = null)
    {
        $this->guard('upsert');

        return parent::upsert($values, $uniqueBy, $update);
    }

    public function delete($id = null)
    {
        $this->guard('delete');

        return parent::delete($id);
    }

    public function truncate()
    {
        $this->guard('truncate');

        return parent::truncate();
    }

    private function guard(string $operation): never
    {
        throw new ProfileRevisionReadonlyException(sprintf(
            'WebsiteProfileRevision is read-only during the Profile DAG transition; [%s] is forbidden on [%s].',
            $operation,
            $this->modelClass,
        ));
    }
}
