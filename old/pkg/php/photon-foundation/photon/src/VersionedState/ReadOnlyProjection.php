<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Illuminate\Database\Query\Builder as BaseQueryBuilder;

/**
 * Eloquent model trait that locks both model-instance writes and query-builder
 * mutation paths behind an active ProjectorContext::applying() scope.
 *
 * Outside a projector context, save/delete/forceSave/forceDelete and builder
 * mutation methods such as insert/update/delete/upsert throw
 * ProjectionWriteForbiddenException. Inside (Projector::project, manual
 * ProjectorContext::applying(), replay) they delegate to the parent Eloquent
 * and query-builder implementations unchanged.
 *
 * Overrides the write methods directly (rather than the saving/deleting model
 * events) so the stack trace points at the offending caller.
 *
 * The phpstan static rule that catches direct projection writes at analysis
 * time is intentionally deferred to slice #17 (see plan); this trait is the
 * runtime guard that ships now.
 */
trait ReadOnlyProjection
{
    protected function newBaseQueryBuilder(): BaseQueryBuilder
    {
        $connection = $this->getConnection();

        return new ReadOnlyProjectionQueryBuilder(
            $connection,
            $connection->getQueryGrammar(),
            $connection->getPostProcessor(),
            static::class,
        );
    }

    public function save(array $options = []): bool
    {
        $this->guardProjectionWrite('save');

        return parent::save($options);
    }

    public function delete(): ?bool
    {
        $this->guardProjectionWrite('delete');

        return parent::delete();
    }

    public function forceSave(array $options = []): bool
    {
        $this->guardProjectionWrite('forceSave');

        return parent::forceSave($options);
    }

    public function forceDelete(): ?bool
    {
        $this->guardProjectionWrite('forceDelete');

        return parent::forceDelete();
    }

    private function guardProjectionWrite(string $operation): void
    {
        $context = app(ProjectorContext::class);

        if (! $context->isApplying()) {
            throw ProjectionWriteForbiddenException::forModel(static::class, $operation);
        }
    }
}
