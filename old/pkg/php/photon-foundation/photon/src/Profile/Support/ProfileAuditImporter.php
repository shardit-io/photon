<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Support;

use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ProfileAuditImporter
{
    /**
     * @return array{imported:int,skipped:int}
     */
    public function importAudits(): array
    {
        /** @var Command $command */
        $command = Artisan::all()['profile:import-legacy:audits'];
        $tester = new CommandTester($command);
        $code = $tester->execute(['--json' => true], ['capture_stderr_separately' => false]);
        $payload = json_decode(trim($tester->getDisplay()), true);

        if (! is_array($payload)) {
            throw new \LogicException('Profile audit import did not return valid JSON output.');
        }

        if ($code !== 0) {
            throw new \LogicException((string) (
                $payload['error']
                ?? $payload['progressDetail']['failureSamples'][0]['summary']
                ?? 'Profile audit import failed.'
            ));
        }

        if (($payload['status'] ?? null) !== 'completed') {
            throw new \LogicException((string) (
                $payload['error']
                ?? 'Profile audit import did not report a completed status.'
            ));
        }

        if ((int) ($payload['counts']['failed'] ?? 0) > 0) {
            throw new \LogicException(sprintf(
                'Profile audit import reported %d failed row(s).',
                (int) ($payload['counts']['failed'] ?? 0),
            ));
        }

        return [
            'imported' => (int) ($payload['counts']['imported'] ?? 0),
            'skipped' => (int) ($payload['counts']['skipped'] ?? 0),
        ];
    }
}
