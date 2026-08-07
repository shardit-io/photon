<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Sagas;

use Closure;
use Generator;
use Throwable;

final class SagaStepPlan
{
    /** @var list<array{name: string, forward: Closure|null, compensate: Closure|null, compensate_takes_result: bool}> */
    private array $steps = [];

    /** @var array<string, int> */
    private array $stepIndexes = [];

    /** @var array<string, array{compensate: Closure, compensate_takes_result: bool, result: mixed}> */
    private array $completed = [];

    public function step(string $name, Closure $forward, ?Closure $compensate = null): self
    {
        $this->registerStep($name, $forward, $compensate, false);

        return $this;
    }

    public function stepUsingResult(string $name, Closure $forward, Closure $compensate): self
    {
        $this->registerStep($name, $forward, $compensate, true);

        return $this;
    }

    public function compensation(string $name, Closure $compensate): self
    {
        $this->registerStep($name, null, $compensate, false);

        return $this;
    }

    public function complete(string $name, mixed $result = null): void
    {
        $step = $this->stepDefinition($name);

        if (! $step['compensate'] instanceof Closure) {
            throw new \InvalidArgumentException(sprintf(
                'Saga step "%s" cannot be marked complete because it has no compensation handler.',
                $step['name'],
            ));
        }

        $this->completed[$step['name']] = [
            'compensate' => $step['compensate'],
            'compensate_takes_result' => $step['compensate_takes_result'],
            'result' => $step['compensate_takes_result'] ? $result : null,
        ];
    }

    public function execute(): Generator
    {
        try {
            foreach ($this->steps as $step) {
                if (! $step['forward'] instanceof Closure) {
                    continue;
                }

                $result = yield from $this->invoke($step['forward']);

                if ($step['compensate'] instanceof Closure) {
                    $this->complete($step['name'], $result);
                }
            }
        } catch (SagaSkipCompensation $exception) {
            $this->completed = [];

            throw $exception->reason();
        } catch (Throwable $exception) {
            yield from $this->compensate();

            throw $exception;
        }
    }

    private function compensate(): Generator
    {
        try {
            for ($index = count($this->steps) - 1; $index >= 0; $index--) {
                $name = $this->steps[$index]['name'];
                $step = $this->completed[$name] ?? null;

                if ($step === null) {
                    continue;
                }

                try {
                    if ($step['compensate_takes_result']) {
                        yield from $this->invoke($step['compensate'], $step['result']);
                    } else {
                        yield from $this->invoke($step['compensate']);
                    }
                } catch (Throwable $exception) {
                    throw new SagaCompensationFailed($name, $exception);
                }
            }
        } finally {
            $this->completed = [];
        }
    }

    private function invoke(Closure $callback, mixed ...$arguments): Generator
    {
        $result = $callback(...$arguments);

        if ($result instanceof Generator) {
            return yield from $result;
        }

        return $result;
    }

    private function registerStep(string $name, ?Closure $forward, ?Closure $compensate, bool $compensateTakesResult): void
    {
        $trimmedName = trim($name);

        if ($trimmedName === '') {
            throw new \InvalidArgumentException('Saga step names must be non-empty strings.');
        }

        if (isset($this->stepIndexes[$trimmedName])) {
            throw new \InvalidArgumentException(sprintf('Saga step "%s" is already registered.', $trimmedName));
        }

        $this->stepIndexes[$trimmedName] = count($this->steps);
        $this->steps[] = [
            'name' => $trimmedName,
            'forward' => $forward,
            'compensate' => $compensate,
            'compensate_takes_result' => $compensateTakesResult,
        ];
    }

    /**
     * @return array{name: string, forward: Closure|null, compensate: Closure|null, compensate_takes_result: bool}
     */
    private function stepDefinition(string $name): array
    {
        $index = $this->stepIndexes[$name] ?? null;

        if (! is_int($index)) {
            throw new \InvalidArgumentException(sprintf('Saga step "%s" is not registered.', $name));
        }

        return $this->steps[$index];
    }
}
