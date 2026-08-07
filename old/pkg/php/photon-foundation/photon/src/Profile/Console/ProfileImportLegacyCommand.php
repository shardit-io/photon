<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Init\Photon\Commands\Concerns\InteractsWithStructuredConsoleOutput;
use Init\Photon\Profile\Rebuild\ProfileProjectionRebuildDefinition;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Rebuild\RebuildRegistry;
use Symfony\Component\Console\Output\BufferedOutput;

final class ProfileImportLegacyCommand extends Command
{
    use InteractsWithStructuredConsoleOutput;

    private const STAGE_REVISIONS = 'revisions';

    private const STAGE_BRANCHES = 'branches';

    private const STAGE_AUDITS = 'audits';

    private const REVISION_COMMAND = 'profile:import-legacy:revisions';

    private const BRANCH_COMMAND = 'profile:import-legacy:branches';

    private const AUDIT_COMMAND = 'profile:import-legacy:audits';

    protected $signature = 'profile:import-legacy
        {--revisions : Import legacy profile revisions into photon_events}
        {--branches : Import legacy profile branches into photon_events}
        {--audits : Import legacy profile audits into photon_events}
        {--audit-and-swap : Import revisions, branches, and audits, then catch up and swap the live read target.}
        {--json : Emit structured JSON output.}';

    protected $description = 'Import legacy Profile DAG data into the event-sourced Profile module.';

    public function handle(
        RebuildRegistry $rebuilds,
        OperationalGuards $guards,
    ): int {
        $json = (bool) $this->option('json');
        $definition = $this->profileRebuildDefinition($rebuilds);

        if ((bool) $this->option('audit-and-swap')) {
            try {
                $this->assertLegacyImportAllowed($definition);
                $payload = $this->importAuditAndSwap($guards, $definition);

                return $this->renderStructuredSuccess(
                    $payload,
                    $json,
                    function () use ($payload): void {
                        $this->renderHumanAuditAndSwapSuccess($payload);
                    },
                );
            } catch (\Throwable $exception) {
                return $this->renderProfileImportFailure($exception->getMessage(), $json);
            }
        }

        $stages = $this->selectedStages();

        if ($stages === []) {
            return $this->renderProfileImportFailure(
                'Pass at least one import mode: --revisions, --branches, --audits, or --audit-and-swap.',
                $json,
            );
        }

        try {
            $this->assertLegacyImportAllowed($definition);
            $payload = [
                'status' => 'completed',
                'stages' => [],
            ];

            foreach ($stages as $stage) {
                $run = match ($stage) {
                    self::STAGE_REVISIONS => $this->invokeRailStage(self::REVISION_COMMAND),
                    self::STAGE_BRANCHES => $this->invokeRailStage(self::BRANCH_COMMAND),
                    self::STAGE_AUDITS => $this->invokeRailStage(self::AUDIT_COMMAND),
                    default => throw new \LogicException(sprintf('Unsupported profile legacy import stage [%s].', $stage)),
                };

                $payload['stages'][$stage] = $this->mergeStage(
                    $this->emptyRailStage(match ($stage) {
                        self::STAGE_REVISIONS => self::REVISION_COMMAND,
                        self::STAGE_BRANCHES => self::BRANCH_COMMAND,
                        self::STAGE_AUDITS => self::AUDIT_COMMAND,
                    }),
                    $run,
                );
            }

            return $this->renderStructuredSuccess(
                $payload,
                $json,
                function () use ($payload): void {
                    $this->renderHumanStageSuccess($payload);
                },
            );
        } catch (\Throwable $exception) {
            return $this->renderProfileImportFailure($exception->getMessage(), $json);
        }
    }

    /**
     * @return array{
     *     status:string,
     *     stages:array<string, array<string, mixed>>,
     *     replay?:array<string, mixed>,
     *     catchUp?:array<string, mixed>,
     *     swap?:array<string, mixed>,
     *     liveTarget?:string
     * }
     */
    private function importAuditAndSwap(
        OperationalGuards $guards,
        ProfileProjectionRebuildDefinition $definition,
    ): array {
        $payload = [
            'status' => 'completed',
            'stages' => [
                self::STAGE_REVISIONS => $this->emptyRailStage(self::REVISION_COMMAND),
                self::STAGE_BRANCHES => $this->emptyRailStage(self::BRANCH_COMMAND),
                self::STAGE_AUDITS => $this->emptyRailStage(self::AUDIT_COMMAND),
            ],
        ];

        $watermarks = [];
        $cycle = $this->runImportCycle($watermarks);
        $this->mergeImportCycle($payload['stages'], $cycle);
        $watermarks = $this->advanceWatermarks($watermarks, $cycle);

        $replay = $this->callJsonCommand('photon:replay', [
            'type' => ProfileProjectionRebuildDefinition::TYPE,
            '--target' => ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET,
            '--json' => true,
        ]);
        $replayOperationId = $this->requireString(
            $replay['operationId'] ?? null,
            'Replay command did not return an operationId.',
        );
        $this->assertReplayOperationScope($replay, $guards, $replayOperationId);
        $payload['replay'] = $replay;

        for ($iteration = 0; $iteration < 20; $iteration++) {
            $cycle = $this->runImportCycle($watermarks);
            $this->mergeImportCycle($payload['stages'], $cycle);
            $watermarks = $this->advanceWatermarks($watermarks, $cycle);

            $catchUp = $this->callJsonCommand('photon:replay:catch-up', [
                'operation' => $replayOperationId,
                '--json' => true,
            ]);
            $catchUpOperationId = $this->requireString(
                $catchUp['operationId'] ?? null,
                'Command [photon:replay:catch-up] did not return an operationId.',
            );

            if ($catchUpOperationId !== $replayOperationId) {
                throw new \LogicException(sprintf(
                    'Command [photon:replay:catch-up] returned operationId [%s] but expected [%s].',
                    $catchUpOperationId,
                    $replayOperationId,
                ));
            }

            $payload['catchUp'] = $catchUp;

            $state = $guards->find($replayOperationId);

            if (! $this->importsConverged($cycle)) {
                continue;
            }

            if (! $this->lagAllowsSwap($state, $guards)) {
                continue;
            }

            $swap = $this->callJsonCommand('photon:replay:swap', [
                'operation' => $replayOperationId,
                '--json' => true,
            ]);
            $payload['swap'] = $swap;
            $payload['liveTarget'] = $this->assertSwapOperationScope(
                $swap,
                $replayOperationId,
                $definition,
            );

            return $payload;
        }

        throw new \LogicException('Profile audit-and-swap did not converge within 20 rescan iterations.');
    }

    /**
     * @param  array<string, array{recordedAt:string,id:string}>  $watermarks
     * @return array{
     *     revisions:array<string, mixed>,
     *     branches:array<string, mixed>,
     *     audits:array<string, mixed>
     * }
     */
    private function runImportCycle(array $watermarks): array
    {
        return [
            self::STAGE_REVISIONS => $this->invokeRailStage(self::REVISION_COMMAND, $watermarks[self::STAGE_REVISIONS] ?? null),
            self::STAGE_BRANCHES => $this->invokeRailStage(self::BRANCH_COMMAND, $watermarks[self::STAGE_BRANCHES] ?? null),
            self::STAGE_AUDITS => $this->invokeRailStage(self::AUDIT_COMMAND, $watermarks[self::STAGE_AUDITS] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $stages
     * @param  array{
     *     revisions:array<string, mixed>,
     *     branches:array<string, mixed>,
     *     audits:array<string, mixed>
     * }  $cycle
     */
    private function mergeImportCycle(array &$stages, array $cycle): void
    {
        $stages[self::STAGE_REVISIONS] = $this->mergeStage($stages[self::STAGE_REVISIONS], $cycle[self::STAGE_REVISIONS]);
        $stages[self::STAGE_BRANCHES] = $this->mergeStage($stages[self::STAGE_BRANCHES], $cycle[self::STAGE_BRANCHES]);
        $stages[self::STAGE_AUDITS] = $this->mergeStage($stages[self::STAGE_AUDITS], $cycle[self::STAGE_AUDITS]);
    }

    /**
     * @param  array{
     *     revisions:array<string, mixed>,
     *     branches:array<string, mixed>,
     *     audits:array<string, mixed>
     * }  $cycle
     */
    private function importsConverged(array $cycle): bool
    {
        return (int) ($cycle[self::STAGE_REVISIONS]['counts']['imported'] ?? 0) === 0
            && (int) ($cycle[self::STAGE_BRANCHES]['counts']['imported'] ?? 0) === 0
            && (int) ($cycle[self::STAGE_AUDITS]['counts']['imported'] ?? 0) === 0;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function lagAllowsSwap(array $state, OperationalGuards $guards): bool
    {
        return ($state['phase'] ?? null) === OperationalGuards::PHASE_CAUGHT_UP
            && (
                $state['latest_lag_ms'] === null
                || (is_int($state['latest_lag_ms']) && $state['latest_lag_ms'] < $guards->swapLagMilliseconds())
            );
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function callJsonCommand(string $command, array $arguments): array
    {
        $outputBuffer = new BufferedOutput;
        $exitCode = app(Kernel::class)->call($command, $arguments, $outputBuffer);
        $output = trim($outputBuffer->fetch());
        $decoded = $output === ''
            ? null
            : json_decode($output, true);

        if (! is_array($decoded)) {
            throw new \LogicException(sprintf(
                'Command [%s] did not return valid JSON output. Raw output: %s',
                $command,
                $output,
            ));
        }

        if ($exitCode !== self::SUCCESS) {
            throw new \LogicException($this->commandFailureMessage($decoded, $command));
        }

        if (($decoded['status'] ?? null) !== 'completed') {
            throw new \LogicException($this->commandFailureMessage($decoded, $command));
        }

        return $decoded;
    }

    private function renderProfileImportFailure(string $message, bool $json): int
    {
        if ($json) {
            $this->line($this->prettyJson([
                'status' => 'failed',
                'error' => $message,
            ]));

            return self::FAILURE;
        }

        return $this->renderStructuredFailure($message, false);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function commandFailureMessage(array $payload, string $command): string
    {
        $message = $payload['error'] ?? $payload['progressDetail']['failureSamples'][0]['summary'] ?? null;

        if (is_string($message) && trim($message) !== '') {
            return trim($message);
        }

        $status = $payload['status'] ?? null;

        if (is_string($status) && trim($status) !== '' && $status !== 'completed') {
            return sprintf('Command [%s] reported status [%s].', $command, $status);
        }

        return sprintf('Command [%s] failed.', $command);
    }

    /**
     * @param  array{recordedAt:string,id:string}|null  $resumeFrom
     * @return array<string, mixed>
     */
    private function invokeRailStage(string $command, ?array $resumeFrom = null): array
    {
        $arguments = [
            '--json' => true,
        ];

        if ($resumeFrom !== null) {
            $arguments['--after-recorded-at'] = $resumeFrom['recordedAt'];
            $arguments['--after-id'] = $resumeFrom['id'];
        }

        $payload = $this->callJsonCommand($command, $arguments);

        $this->requireString(
            $payload['operationId'] ?? null,
            sprintf('Command [%s] did not return an operationId.', $command),
        );

        if (! isset($payload['counts']) || ! is_array($payload['counts'])) {
            throw new \LogicException(sprintf(
                'Command [%s] did not return legacy import counts.',
                $command,
            ));
        }

        if (! isset($payload['progressDetail']) || ! is_array($payload['progressDetail'])) {
            throw new \LogicException(sprintf(
                'Command [%s] did not return progress detail.',
                $command,
            ));
        }

        if ((int) ($payload['counts']['failed'] ?? 0) > 0) {
            throw new \LogicException(sprintf(
                'Command [%s] reported %d failed row(s).',
                $command,
                (int) ($payload['counts']['failed'] ?? 0),
            ));
        }

        return [
            'command' => $command,
            ...$payload,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyRailStage(string $command): array
    {
        return [
            'command' => $command,
            'status' => 'completed',
            'counts' => [
                'imported' => 0,
                'skipped' => 0,
                'failed' => 0,
                'processed' => 0,
            ],
            'runs' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $aggregate
     * @param  array<string, mixed>  $run
     * @return array<string, mixed>
     */
    private function mergeStage(array $aggregate, array $run): array
    {
        $counts = is_array($run['counts'] ?? null) ? $run['counts'] : [];
        $runs = is_array($aggregate['runs'] ?? null) ? $aggregate['runs'] : [];
        $runs[] = $run;

        return [
            ...$aggregate,
            ...$run,
            'counts' => [
                'imported' => (int) ($aggregate['counts']['imported'] ?? 0) + (int) ($counts['imported'] ?? 0),
                'skipped' => (int) ($aggregate['counts']['skipped'] ?? 0) + (int) ($counts['skipped'] ?? 0),
                'failed' => (int) ($aggregate['counts']['failed'] ?? 0) + (int) ($counts['failed'] ?? 0),
                'processed' => (int) ($aggregate['counts']['processed'] ?? 0) + (int) ($counts['processed'] ?? 0),
            ],
            'runs' => $runs,
        ];
    }

    /**
     * @param  array<string, array{recordedAt:string,id:string}>  $current
     * @param  array{
     *     revisions:array<string, mixed>,
     *     branches:array<string, mixed>,
     *     audits:array<string, mixed>
     * }  $cycle
     * @return array<string, array{recordedAt:string,id:string}>
     */
    private function advanceWatermarks(array $current, array $cycle): array
    {
        foreach ([self::STAGE_REVISIONS, self::STAGE_BRANCHES, self::STAGE_AUDITS] as $stage) {
            $watermark = $cycle[$stage]['progressDetail']['watermark'] ?? null;

            if (
                is_array($watermark)
                && is_string($watermark['recordedAt'] ?? null)
                && trim((string) $watermark['recordedAt']) !== ''
                && is_string($watermark['id'] ?? null)
                && trim((string) $watermark['id']) !== ''
            ) {
                $current[$stage] = [
                    'recordedAt' => trim((string) $watermark['recordedAt']),
                    'id' => trim((string) $watermark['id']),
                ];
            }
        }

        return $current;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderHumanStageSuccess(array $payload): void
    {
        foreach ($payload['stages'] as $stage => $details) {
            $counts = is_array($details['counts'] ?? null) ? $details['counts'] : [];

            $this->info(sprintf(
                'Profile %s import completed. Imported: %d. Skipped: %d. Failed: %d.',
                match ($stage) {
                    self::STAGE_REVISIONS => 'revision',
                    self::STAGE_BRANCHES => 'branch',
                    self::STAGE_AUDITS => 'audit',
                    default => $stage,
                },
                (int) ($counts['imported'] ?? 0),
                (int) ($counts['skipped'] ?? 0),
                (int) ($counts['failed'] ?? 0),
            ));

            if (is_string($details['operationId'] ?? null) && trim((string) $details['operationId']) !== '') {
                $this->line('Operation ID: '.$details['operationId']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderHumanAuditAndSwapSuccess(array $payload): void
    {
        $stages = is_array($payload['stages'] ?? null) ? $payload['stages'] : [];

        $this->info(sprintf(
            'Profile migration cutover completed. Revisions imported: %d. Branches imported: %d. Audits imported: %d.',
            (int) ($stages[self::STAGE_REVISIONS]['counts']['imported'] ?? 0),
            (int) ($stages[self::STAGE_BRANCHES]['counts']['imported'] ?? 0),
            (int) ($stages[self::STAGE_AUDITS]['counts']['imported'] ?? 0),
        ));

        if (is_string($payload['replay']['operationId'] ?? null) && trim((string) $payload['replay']['operationId']) !== '') {
            $this->line('Replay operation ID: '.$payload['replay']['operationId']);
        }

        if (is_string($payload['swap']['swapOperationId'] ?? null) && trim((string) $payload['swap']['swapOperationId']) !== '') {
            $this->line('Swap operation ID: '.$payload['swap']['swapOperationId']);
        }
    }

    /**
     * @return list<string>
     */
    private function selectedStages(): array
    {
        $stages = [];

        if ((bool) $this->option('revisions')) {
            $stages[] = self::STAGE_REVISIONS;
        }

        if ((bool) $this->option('branches')) {
            $stages[] = self::STAGE_BRANCHES;
        }

        if ((bool) $this->option('audits')) {
            $stages[] = self::STAGE_AUDITS;
        }

        return $stages;
    }

    private function requireString(mixed $value, string $message): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw new \LogicException($message);
        }

        return $value;
    }

    private function assertLegacyImportAllowed(ProfileProjectionRebuildDefinition $definition): void
    {
        $liveTarget = $definition->currentLiveTarget();

        if ($liveTarget !== ProfileProjectionRebuildDefinition::SOURCE_TARGET) {
            throw new \LogicException(sprintf(
                'Legacy profile import is unavailable because live target [%s] is already active for projection [%s].',
                $liveTarget,
                ProfileProjectionRebuildDefinition::TYPE,
            ));
        }

        if ($this->hasProjectionBackedStateWithoutLegacyProfileSource()) {
            throw new \LogicException(
                'Legacy profile import is unavailable because projection-backed profile state already exists without legacy profile source rows. Fresh event-sourced installations do not require legacy profile import.',
            );
        }
    }

    private function hasProjectionBackedStateWithoutLegacyProfileSource(): bool
    {
        if (
            ! Schema::hasTable('photon_profiles')
            || ! Schema::hasTable('photon_profile_views')
            || DB::table('photon_profiles')->exists()
        ) {
            return false;
        }

        if (Schema::hasTable('photon_profile_revisions') && DB::table('photon_profile_revisions')->exists()) {
            return false;
        }

        if (Schema::hasTable('photon_profile_audits') && DB::table('photon_profile_audits')->exists()) {
            return false;
        }

        // photon_profile_branches is the v1 branch projection table after cutover,
        // so branch rows alone must not make the importer treat a fresh ES seed as legacy DAG data.
        return DB::table('photon_profile_views')->exists();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertReplayOperationScope(array $payload, OperationalGuards $guards, string $operationId): void
    {
        $type = $this->requireString(
            $payload['type'] ?? null,
            'Replay command did not return a projection type.',
        );
        $target = $this->requireString(
            $payload['target'] ?? null,
            'Replay command did not return a target.',
        );

        if ($type !== ProfileProjectionRebuildDefinition::TYPE || $target !== ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET) {
            throw new \LogicException(sprintf(
                'Replay command returned [%s -> %s] but expected [%s -> %s].',
                $type,
                $target,
                ProfileProjectionRebuildDefinition::TYPE,
                ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET,
            ));
        }

        $state = $guards->find($operationId);

        if (
            ($state['projection_type'] ?? null) !== ProfileProjectionRebuildDefinition::TYPE
            || ($state['target'] ?? null) !== ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET
        ) {
            throw new \LogicException(sprintf(
                'Replay command returned rebuild [%s] for [%s -> %s] but expected [%s -> %s].',
                $operationId,
                (string) ($state['projection_type'] ?? 'unknown'),
                (string) ($state['target'] ?? 'unknown'),
                ProfileProjectionRebuildDefinition::TYPE,
                ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET,
            ));
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertSwapOperationScope(
        array $payload,
        string $replayOperationId,
        ProfileProjectionRebuildDefinition $definition,
    ): string {
        $this->requireString(
            $payload['swapOperationId'] ?? null,
            'Swap command did not return a swapOperationId.',
        );
        $rebuildOperationId = $this->requireString(
            $payload['rebuildOperationId'] ?? null,
            'Swap command did not return a rebuildOperationId.',
        );
        $projectionType = $this->requireString(
            $payload['projectionType'] ?? null,
            'Swap command did not return a projectionType.',
        );
        $liveTarget = $this->requireString(
            $payload['liveTarget'] ?? null,
            'Swap command did not return the live target.',
        );

        if ($rebuildOperationId !== $replayOperationId) {
            throw new \LogicException(sprintf(
                'Swap command returned rebuildOperationId [%s] but expected [%s].',
                $rebuildOperationId,
                $replayOperationId,
            ));
        }

        if ($projectionType !== ProfileProjectionRebuildDefinition::TYPE) {
            throw new \LogicException(sprintf(
                'Swap command returned projectionType [%s] but expected [%s].',
                $projectionType,
                ProfileProjectionRebuildDefinition::TYPE,
            ));
        }

        if ($liveTarget !== ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET) {
            throw new \LogicException(sprintf(
                'Swap command returned liveTarget [%s] but expected [%s].',
                $liveTarget,
                ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET,
            ));
        }

        if ($definition->currentLiveTarget() !== ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET) {
            throw new \LogicException(sprintf(
                'Swap command reported [%s] but the live target is still [%s].',
                ProfileProjectionRebuildDefinition::EVENT_SOURCED_TARGET,
                $definition->currentLiveTarget(),
            ));
        }

        return $liveTarget;
    }

    private function profileRebuildDefinition(RebuildRegistry $rebuilds): ProfileProjectionRebuildDefinition
    {
        $definition = $rebuilds->for(ProfileProjectionRebuildDefinition::TYPE);

        if (! $definition instanceof ProfileProjectionRebuildDefinition) {
            throw new \LogicException(sprintf(
                'No rebuild definition is registered for [%s].',
                ProfileProjectionRebuildDefinition::TYPE,
            ));
        }

        return $definition;
    }
}
