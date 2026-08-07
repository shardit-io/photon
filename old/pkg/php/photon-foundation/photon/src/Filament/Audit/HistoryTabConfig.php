<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Audit;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\VersionedState\Audit\AuditEntry;

final class HistoryTabConfig
{
    private ?Closure $versionStateResolver = null;

    private ?Closure $rowDecorator = null;

    private ?Closure $rowsDecorator = null;

    /**
     * @var array<int, mixed>|Closure|null
     */
    private array|Closure|null $rowActions = null;

    private function __construct() {}

    public static function make(): self
    {
        return new self;
    }

    public function versionState(callable $resolver): self
    {
        $clone = clone $this;
        $clone->versionStateResolver = Closure::fromCallable($resolver);

        return $clone;
    }

    public function decorateRow(callable $resolver): self
    {
        $clone = clone $this;
        $clone->rowDecorator = Closure::fromCallable($resolver);

        return $clone;
    }

    public function decorateRows(callable $resolver): self
    {
        $clone = clone $this;
        $clone->rowsDecorator = Closure::fromCallable($resolver);

        return $clone;
    }

    /**
     * @param  array<int, mixed>|callable  $actions
     */
    public function rowActions(array|callable $actions): self
    {
        $clone = clone $this;
        $clone->rowActions = is_callable($actions) ? Closure::fromCallable($actions) : $actions;

        return $clone;
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveVersionState(Model $record, HistoryTab $page): array
    {
        if (! $this->versionStateResolver instanceof Closure) {
            return [];
        }

        $resolved = ($this->versionStateResolver)($record, $page);

        return is_array($resolved) ? $resolved : [];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function decorateResolvedRow(array $row, AuditEntry $entry, Model $record, HistoryTab $page): array
    {
        if (! $this->rowDecorator instanceof Closure) {
            return $row;
        }

        $resolved = ($this->rowDecorator)($row, $entry, $record, $page);

        return is_array($resolved) ? $resolved : $row;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function decorateResolvedRows(array $rows, Model $record, HistoryTab $page): array
    {
        if (! $this->rowsDecorator instanceof Closure) {
            return $rows;
        }

        $resolved = ($this->rowsDecorator)($rows, $record, $page);

        return is_array($resolved) ? $resolved : $rows;
    }

    /**
     * @return array<int, mixed>
     */
    public function resolveRowActions(HistoryTab $page): array
    {
        if ($this->rowActions instanceof Closure) {
            $resolved = ($this->rowActions)($page);

            return is_array($resolved) ? $resolved : [];
        }

        return $this->rowActions ?? [];
    }
}
