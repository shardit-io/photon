<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\Process\Process;

final class IsolatedJsonScriptRunner
{
    /**
     * @param  array<string, string>  $env
     * @return array<string, mixed>
     */
    public static function run(string $relativeScriptPath, array $env = [], int $timeoutSeconds = 180): array
    {
        $process = new Process(
            [PHP_BINARY, base_path($relativeScriptPath)],
            base_path(),
            TestingDatabaseScope::subprocessEnvironment($env),
        );
        $process->setTimeout($timeoutSeconds);
        $process->mustRun();

        $output = self::extractJsonDocument($process->getOutput(), $process->getErrorOutput());

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

        return $decoded;
    }

    private static function extractJsonDocument(string $stdout, string $stderr): string
    {
        $combined = trim($stdout);

        if ($combined === '') {
            $combined = trim($stderr);
        } elseif (trim($stderr) !== '') {
            $combined .= "\n".trim($stderr);
        }

        $start = strpos($combined, '{');
        $end = strrpos($combined, '}');

        if ($start === false || $end === false || $end < $start) {
            return $combined;
        }

        return substr($combined, $start, $end - $start + 1);
    }
}
