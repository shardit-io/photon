<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Bulk;

use Closure;
use Init\Photon\Sdk\SchemaValidator;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\Operations\ClassifiesReversibility;
use LogicException;

final class BulkActionDefinition
{
    /**
     * @var array<int, string>
     */
    private array $confirmationFields = [];

    /**
     * @var Closure(array<string, mixed>): array<string, mixed>
     */
    private Closure $confirmationMapper;

    /**
     * @var Closure(object, array<string, mixed>): Command
     */
    private Closure $dispatchFactory;

    /**
     * @var Closure(object, array<string, mixed>): string|array<int, string>|null
     */
    private Closure $operationDocumentKeysResolver;

    /**
     * @var class-string<Command>
     */
    private string $commandClass;

    private ?SchemaValidator $sharedValidator = null;

    private ?BulkActionReversibility $reversibility = null;

    private function __construct(
        private readonly string $name,
    ) {
        $this->confirmationMapper = static fn (array $input): array => $input;
        $this->operationDocumentKeysResolver = static fn (object $record, array $input): null|string|array => null;
    }

    public static function make(string $name): self
    {
        return new self($name);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function sharedValidator(?SchemaValidator $sharedValidator): self
    {
        $this->sharedValidator = $sharedValidator;

        return $this;
    }

    /**
     * @param  array<int, string>  $confirmationFields
     */
    public function confirmationFields(array $confirmationFields): self
    {
        $this->confirmationFields = $confirmationFields;

        return $this;
    }

    /**
     * @param  Closure(array<string, mixed>): array<string, mixed>  $mapper
     */
    public function mapConfirmationToInput(Closure $mapper): self
    {
        $this->confirmationMapper = $mapper;

        return $this;
    }

    /**
     * @param  class-string<Command>  $commandClass
     * @param  Closure(object, array<string, mixed>): Command  $factory
     */
    public function dispatchEach(string $commandClass, Closure $factory): self
    {
        if (! is_a($commandClass, Command::class, true)) {
            throw new LogicException(sprintf(
                'Bulk action [%s] dispatchEach() expects a Command class, got [%s].',
                $this->name,
                $commandClass,
            ));
        }

        $this->commandClass = $commandClass;
        $this->dispatchFactory = $factory;

        return $this;
    }

    public function reversibility(BulkActionReversibility $reversibility): self
    {
        $this->reversibility = $reversibility;

        return $this;
    }

    /**
     * @param  Closure(object, array<string, mixed>): string|array<int, string>|null  $resolver
     */
    public function operationDocumentKeys(Closure $resolver): self
    {
        $this->operationDocumentKeysResolver = $resolver;

        return $this;
    }

    /**
     * Legacy no-op kept so older call sites fail on missing durable inverse
     * descriptors instead of on missing method resolution.
     *
     * @param  Closure(object, array<string, mixed>): Command  $factory
     */
    public function revertEach(Closure $factory): self
    {
        return $this;
    }

    public function sharedValidatorOr(?SchemaValidator $fallback): ?SchemaValidator
    {
        return $this->sharedValidator ?? $fallback;
    }

    public function reversibilityDefinition(): BulkActionReversibility
    {
        if ($this->reversibility instanceof BulkActionReversibility) {
            return $this->reversibility;
        }

        $commandClass = $this->commandClass();

        if (is_a($commandClass, ClassifiesReversibility::class, true)) {
            return $commandClass::reversibility();
        }

        throw new LogicException(sprintf(
            'Bulk action [%s] must declare reversibility explicitly.',
            $this->name,
        ));
    }

    /**
     * @return class-string<Command>
     */
    public function commandClass(): string
    {
        if (! isset($this->commandClass)) {
            throw new LogicException(sprintf('Bulk action [%s] is missing a command class.', $this->name));
        }

        return $this->commandClass;
    }

    /**
     * @return array<int, string>
     */
    public function confirmationFieldNames(): array
    {
        return $this->confirmationFields;
    }

    public function hasConfirmationFields(): bool
    {
        return $this->confirmationFields !== [];
    }

    /**
     * @param  array<string, mixed>  $confirmation
     * @return array<string, mixed>
     */
    public function mapInput(array $confirmation): array
    {
        return ($this->confirmationMapper)($confirmation);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function makeCommand(object $record, array $input): Command
    {
        if (! isset($this->dispatchFactory)) {
            throw new LogicException(sprintf('Bulk action [%s] is missing a dispatch factory.', $this->name));
        }

        $command = ($this->dispatchFactory)($record, $input);

        if (! $command instanceof ($this->commandClass())) {
            throw new LogicException(sprintf(
                'Bulk action [%s] declared command [%s] but factory returned [%s].',
                $this->name,
                $this->commandClass(),
                $command::class,
            ));
        }

        return $command;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public function resolveOperationDocumentKeys(object $record, array $input): array
    {
        $resolved = ($this->operationDocumentKeysResolver)($record, $input);

        if (is_string($resolved)) {
            $resolved = [$resolved];
        }

        if (! is_array($resolved)) {
            return [];
        }

        return array_values(array_filter(
            $resolved,
            static fn (mixed $documentKey): bool => is_string($documentKey) && trim($documentKey) !== '',
        ));
    }
}
