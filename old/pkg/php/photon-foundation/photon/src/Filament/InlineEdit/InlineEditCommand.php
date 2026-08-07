<?php

declare(strict_types=1);

namespace Init\Photon\Filament\InlineEdit;

use Closure;
use Init\Photon\Sdk\SchemaValidator;
use Init\Photon\VersionedState\Command;
use LogicException;

final class InlineEditCommand
{
    /**
     * @var null|Closure(object, mixed, ?int): Command
     */
    private ?Closure $factory = null;

    private ?SchemaValidator $sharedValidator = null;

    public static function make(): self
    {
        return new self;
    }

    public function sharedValidator(?SchemaValidator $sharedValidator): self
    {
        $this->sharedValidator = $sharedValidator;

        return $this;
    }

    /**
     * @param  Closure(object, mixed, ?int): Command  $factory
     */
    public function toCommand(Closure $factory): self
    {
        $this->factory = $factory;

        return $this;
    }

    public function sharedValidatorOr(?SchemaValidator $fallback): ?SchemaValidator
    {
        return $this->sharedValidator ?? $fallback;
    }

    public function makeCommand(object $record, mixed $value, ?int $expectedAggregateVersion): Command
    {
        if ($this->factory === null) {
            throw new LogicException('Inline edit mapping is missing a command factory.');
        }

        return ($this->factory)($record, $value, $expectedAggregateVersion);
    }
}
