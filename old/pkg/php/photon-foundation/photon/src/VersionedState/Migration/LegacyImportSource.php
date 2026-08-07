<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Migration;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use LogicException;

final class LegacyImportSource
{
    /**
     * @param  EloquentBuilder<Model>|QueryBuilder  $query
     */
    private function __construct(
        private readonly string $type,
        public readonly string $legacySource,
        private readonly EloquentBuilder|QueryBuilder|null $query = null,
        private readonly ?string $connection = null,
        private readonly ?string $sql = null,
        private readonly array $bindings = [],
        private readonly ?string $path = null,
        private readonly ?array $headers = null,
        private readonly string $delimiter = ',',
        private readonly string $enclosure = '"',
        private readonly string $escape = '\\',
    ) {
        if (trim($this->legacySource) === '') {
            throw new LogicException('Legacy import source name must be a non-empty string.');
        }
    }

    /**
     * @param  EloquentBuilder<Model>|QueryBuilder  $query
     */
    public static function eloquent(string $legacySource, EloquentBuilder|QueryBuilder $query): self
    {
        return new self(
            type: 'eloquent',
            legacySource: $legacySource,
            query: $query,
        );
    }

    /**
     * @param  array<int, mixed>  $bindings
     */
    public static function sql(
        string $legacySource,
        string $sql,
        array $bindings = [],
        ?string $connection = null,
    ): self {
        return new self(
            type: 'sql',
            legacySource: $legacySource,
            connection: $connection,
            sql: $sql,
            bindings: $bindings,
        );
    }

    /**
     * @param  list<string>|null  $headers
     */
    public static function csv(
        string $legacySource,
        string $path,
        ?array $headers = null,
        string $delimiter = ',',
        string $enclosure = '"',
        string $escape = '\\',
    ): self {
        return new self(
            type: 'csv',
            legacySource: $legacySource,
            path: $path,
            headers: $headers,
            delimiter: $delimiter,
            enclosure: $enclosure,
            escape: $escape,
        );
    }

    public function type(): string
    {
        return $this->type;
    }

    /**
     * @return EloquentBuilder<Model>|QueryBuilder
     */
    public function query(): EloquentBuilder|QueryBuilder
    {
        return $this->query
            ?? throw new LogicException(sprintf(
                'Legacy import source [%s] does not expose an Eloquent/query builder.',
                $this->type,
            ));
    }

    public function connection(): ?string
    {
        return $this->connection;
    }

    public function sqlStatement(): string
    {
        return $this->sql
            ?? throw new LogicException(sprintf(
                'Legacy import source [%s] does not expose a SQL statement.',
                $this->type,
            ));
    }

    /**
     * @return array<int, mixed>
     */
    public function bindings(): array
    {
        return $this->bindings;
    }

    public function path(): string
    {
        return $this->path
            ?? throw new LogicException(sprintf(
                'Legacy import source [%s] does not expose a CSV path.',
                $this->type,
            ));
    }

    /**
     * @return list<string>|null
     */
    public function headers(): ?array
    {
        return $this->headers;
    }

    public function delimiter(): string
    {
        return $this->delimiter;
    }

    public function enclosure(): string
    {
        return $this->enclosure;
    }

    public function escape(): string
    {
        return $this->escape;
    }

    /**
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        return match ($this->type) {
            'eloquent' => [
                'type' => 'eloquent',
                'legacySource' => $this->legacySource,
                'builder' => $this->query()::class,
            ],
            'sql' => [
                'type' => 'sql',
                'legacySource' => $this->legacySource,
            ],
            'csv' => [
                'type' => 'csv',
                'legacySource' => $this->legacySource,
                'file' => $this->path === null ? null : basename($this->path),
            ],
            default => [
                'type' => $this->type,
                'legacySource' => $this->legacySource,
            ],
        };
    }
}
