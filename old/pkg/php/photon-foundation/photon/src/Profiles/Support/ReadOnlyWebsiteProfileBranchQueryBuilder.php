<?php

declare(strict_types=1);

namespace Init\Photon\Profiles\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\Query\Processors\Processor;
use Init\Photon\Profiles\Exceptions\ProfileBranchDirectWritesForbiddenException;

final class ReadOnlyWebsiteProfileBranchQueryBuilder extends Builder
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
    }

    public function insertOrIgnore(array $values)
    {
        $this->guard('insertOrIgnore');
    }

    public function insertGetId(array $values, $sequence = null)
    {
        $this->guard('insertGetId');
    }

    public function insertUsing(array $columns, $query)
    {
        $this->guard('insertUsing');
    }

    public function insertOrIgnoreUsing(array $columns, $query)
    {
        $this->guard('insertOrIgnoreUsing');
    }

    public function update(array $values)
    {
        $this->guard('update');
    }

    public function updateFrom(array $values)
    {
        $this->guard('updateFrom');
    }

    public function updateOrInsert(array $attributes, array|callable $values = [])
    {
        $this->guard('updateOrInsert');
    }

    public function upsert(array $values, array|string $uniqueBy, ?array $update = null)
    {
        $this->guard('upsert');
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        $this->guard('increment');
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        $this->guard('incrementEach');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        $this->guard('decrement');
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        $this->guard('decrementEach');
    }

    public function delete($id = null)
    {
        $this->guard('delete');
    }

    public function truncate()
    {
        $this->guard('truncate');
    }

    private function guard(string $operation): never
    {
        throw new ProfileBranchDirectWritesForbiddenException(sprintf(
            'WebsiteProfileBranch is read-only during the Profile DAG transition; [%s] is forbidden on [%s].',
            $operation,
            $this->modelClass,
        ));
    }
}
