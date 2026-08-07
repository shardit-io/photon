<?php

declare(strict_types=1);

namespace Init\Photon\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\LazyCollection;
use Init\Photon\Pages\Services\PhotonPageManager;
use Init\Photon\Profile\Views\ProfileView;

/**
 * A1 — one-shot backfill that reconciles every profile-workspace page's CURRENT
 * published (main-branch) body onto its event-sourced shadow DocumentBody, so the
 * `es_profile_body` serve switch and per-page history cover pages that were not
 * re-saved since the flag flip. Idempotent (checksum dedup) and re-runnable — a
 * page left partially reconciled by a mid-flight failure converges on the next
 * run. Uses the command bus / handlers only (no raw event-row rewrites).
 * `--dry-run` reports the plan without writing.
 */
final class ReconcileProfileBodyCommand extends Command
{
    protected $signature = 'photon:profile-body:reconcile
        {--profile=* : Profile id(s) to reconcile; omit to reconcile every profile}
        {--with-references : Also stamp the body reference onto each page tree node (commits a tree revision per profile)}
        {--drop-embedded : Also drop a page\'s embedded blocks from the tree node once the shadow body is confirmed to hold them (implies --with-references)}
        {--dry-run : Report the planned changes without writing}';

    protected $description = 'Reconcile profile-workspace page bodies onto their event-sourced shadow DocumentBody aggregates (and, with --with-references / --drop-embedded, stamp the tree page references and drop the embedded bodies).';

    public function handle(PhotonPageManager $manager): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $dropEmbedded = (bool) $this->option('drop-embedded');
        // The strip rides the reference backfill path (it needs the reference it
        // strips behind), so --drop-embedded implies --with-references.
        $withReferences = (bool) $this->option('with-references') || $dropEmbedded;
        // Body backfill yields created|updated|unchanged|skipped; the reference
        // backfill yields stamped|stripped|stamped+stripped|unchanged|skipped.
        // Pre-seed every status so each action is tallied regardless of mode.
        $totals = ['created' => 0, 'updated' => 0, 'stamped' => 0, 'stripped' => 0, 'unchanged' => 0, 'skipped' => 0, 'error' => 0];
        $seen = false;

        foreach ($this->targetProfileIds() as $profileId) {
            $seen = true;

            try {
                $results = $withReferences
                    ? $manager->backfillProfileReferences($profileId, $dryRun, $dropEmbedded)
                    : $manager->backfillProfileBodies($profileId, $dryRun);
            } catch (\Throwable $exception) {
                $totals['error']++;
                $this->error(sprintf('Profile %s → %s', $profileId, $exception->getMessage()));
                report($exception);

                continue;
            }

            $this->line(sprintf('Profile %s — %d page(s)', $profileId, count($results)));

            foreach ($results as $pageKey => $action) {
                // A page may both stamp and strip in one run ('stamped+stripped');
                // tally each constituent action.
                foreach (explode('+', $action) as $part) {
                    $totals[$part] = ($totals[$part] ?? 0) + 1;
                }

                if ($action !== 'unchanged') {
                    $this->line(sprintf('  %s %s → %s', $dryRun ? '[plan]' : '[done]', $pageKey, $action));
                }
            }
        }

        if (! $seen) {
            $this->warn('No matching profiles found.');

            return self::SUCCESS;
        }

        $this->newLine();
        // The references backfill reconciles each body but reports only the
        // reference action (stamped|stripped|unchanged|skipped), so created/updated
        // are always 0 there — show only the columns that mode actually emits.
        $label = $dryRun
            ? 'Dry run'
            : ($dropEmbedded ? 'Backfilled references (dropped embedded)' : ($withReferences ? 'Backfilled references' : 'Reconciled'));

        $this->info($withReferences
            ? sprintf(
                '%s — stamped=%d stripped=%d unchanged=%d skipped=%d errors=%d',
                $label, $totals['stamped'], $totals['stripped'], $totals['unchanged'], $totals['skipped'], $totals['error'],
            )
            : sprintf(
                '%s — created=%d updated=%d unchanged=%d skipped=%d errors=%d',
                $label, $totals['created'], $totals['updated'], $totals['unchanged'], $totals['skipped'], $totals['error'],
            ));

        if ($dryRun && $dropEmbedded) {
            $this->comment('Note: --dry-run reflects only the FIRST real pass — pages whose shadow body is not yet reconciled report "stamped" here and strip on a later run once ES holds the body.');
        }

        return $totals['error'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return iterable<string>
     */
    private function targetProfileIds(): iterable
    {
        $ids = array_values(array_filter(
            array_map(static fn (mixed $id): string => trim((string) $id), (array) $this->option('profile')),
            static fn (string $id): bool => $id !== '',
        ));

        if ($ids !== []) {
            yield from $ids;

            return;
        }

        // Lazily stream ids (id column only) so a full-install backfill never
        // materializes every profile's full latest_tree at once.
        /** @var LazyCollection<int, ProfileView> $profiles */
        $profiles = ProfileView::query()->select('id')->lazyById();

        foreach ($profiles as $profile) {
            yield (string) $profile->getKey();
        }
    }
}
