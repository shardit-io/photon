<?php

declare(strict_types=1);

namespace Init\Photon\Commands\Concerns;

use Illuminate\Support\Facades\Log;
use Throwable;

trait InteractsWithStructuredConsoleOutput
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  callable():void  $humanRenderer
     */
    protected function renderStructuredSuccess(array $payload, bool $json, callable $humanRenderer, int $exitCode = self::SUCCESS): int
    {
        if ($json) {
            $this->line($this->prettyJson($payload));

            return $exitCode;
        }

        $humanRenderer();

        return $exitCode;
    }

    protected function renderStructuredFailure(string $message, bool $json): int
    {
        if ($json) {
            $this->line($this->prettyJson([
                'error' => $message,
            ]));
        } else {
            $this->error($message);
        }

        return self::FAILURE;
    }

    /**
     * @param  array<string, mixed>|list<mixed>  $value
     */
    protected function prettyJson(array $value): string
    {
        return (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    protected function logRedactedFailure(string $code, array $context = [], ?Throwable $exception = null): void
    {
        $safeContext = array_filter(
            [
                'code' => $code,
                ...$context,
                'exception_class' => $exception instanceof Throwable ? $exception::class : null,
            ],
            static fn (mixed $value): bool => $value !== null && $value !== [],
        );

        Log::warning('Photon snapshot operation failed.', $safeContext);
    }
}
