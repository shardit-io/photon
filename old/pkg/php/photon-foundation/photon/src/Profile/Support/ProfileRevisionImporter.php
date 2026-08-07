<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Support;

use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ProfileRevisionImporter
{
    /**
     * @return array{imported:int,skipped:int}
     */
    public function importRevisions(): array
    {
        /** @var Command $command */
        $command = Artisan::all()['profile:import-legacy:revisions'];
        $tester = new CommandTester($command);
        $code = $tester->execute(['--json' => true], ['capture_stderr_separately' => false]);
        $payload = json_decode(trim($tester->getDisplay()), true);

        if (! is_array($payload)) {
            throw new \LogicException('Profile revision import did not return valid JSON output.');
        }

        if ($code !== 0) {
            throw new \LogicException((string) (
                $payload['error']
                ?? $payload['progressDetail']['failureSamples'][0]['summary']
                ?? 'Profile revision import failed.'
            ));
        }

        if (($payload['status'] ?? null) !== 'completed') {
            throw new \LogicException((string) (
                $payload['error']
                ?? 'Profile revision import did not report a completed status.'
            ));
        }

        if ((int) ($payload['counts']['failed'] ?? 0) > 0) {
            throw new \LogicException(sprintf(
                'Profile revision import reported %d failed row(s).',
                (int) ($payload['counts']['failed'] ?? 0),
            ));
        }

        return [
            'imported' => (int) ($payload['counts']['imported'] ?? 0),
            'skipped' => (int) ($payload['counts']['skipped'] ?? 0),
        ];
    }
}
