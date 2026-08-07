<?php

declare(strict_types=1);

namespace Tests\Feature\VersionedState;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Init\Photon\Authorization\RequestPhotonMutationAccess;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Filament\Releases\Pages\CreateRelease as CreateReleasePage;
use Init\Photon\Filament\Releases\Pages\EditRelease as EditReleasePage;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseView;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationPublished;
use Tests\TestCase;

final class ReleasePageActionsTest extends TestCase
{
    public function test_executes_release_page_create_or_update_paths_and_explicit_publish_or_cancel_actions(): void
    {
        $store = app(EventStore::class);
        $publicationId = (string) Str::uuid7();
        $dependencyId = (string) Str::uuid7();
        $publishReleaseId = (string) Str::uuid7();
        $cancelReleaseId = (string) Str::uuid7();

        $this->seedManagedPublication($store, $publicationId, 'release-page-publication');
        $store->append(Release::create('Dependency release'), Release::TYPE, $dependencyId, expectedAggregateVersion: 0);
        $dependencyAggregate = Release::reconstitute($store->loadStream(Release::TYPE, $dependencyId));
        $store->append($dependencyAggregate->publish(), Release::TYPE, $dependencyId, expectedAggregateVersion: 1);
        $store->append(Release::create('Publish page release'), Release::TYPE, $publishReleaseId, expectedAggregateVersion: 0);
        $store->append(Release::create('Cancel page release'), Release::TYPE, $cancelReleaseId, expectedAggregateVersion: 0);
        $store->append(
            new PublicationDraftSaved(
                publicationId: $publicationId,
                slug: 'release-page-publication',
                payload: $this->releaseManagementPayload('Page staged title', 'release-page-publication'),
            ),
            PublicationAggregate::TYPE,
            $publicationId,
            expectedAggregateVersion: 0,
            context: new AppendContext(releaseId: $publishReleaseId),
        );

        $this->withReleaseDocumentAccess(function () use ($dependencyId, $publishReleaseId, $cancelReleaseId): void {
            $createPage = new class extends CreateReleasePage
            {
                /**
                 * @param  array<string, mixed>  $data
                 */
                public function createRecordForTest(array $data): \Illuminate\Database\Eloquent\Model
                {
                    return $this->handleRecordCreation($data);
                }
            };

            $createPage->createRecordForTest([
                'name' => 'Created from page',
                'depends_on_release_ids' => [$dependencyId],
            ]);

            $createdRelease = ReleaseView::query()
                ->where('name', 'Created from page')
                ->firstOrFail();

            self::assertSame([$dependencyId], $createdRelease->dependencies()->pluck('depends_on_release_id')->all());

            $editPage = new class extends EditReleasePage
            {
                public function setRecordForTest(ReleaseView $record): void
                {
                    $this->record = $record;
                }

                /**
                 * @param  array<string, mixed>  $data
                 */
                public function updateRecordForTest(ReleaseView $record, array $data): \Illuminate\Database\Eloquent\Model
                {
                    return $this->handleRecordUpdate($record, $data);
                }

                /**
                 * @return array<string, \Filament\Actions\Action>
                 */
                public function headerActionsForTest(): array
                {
                    $actions = [];

                    foreach ($this->getHeaderActions() as $action) {
                        $actions[$action->getName()] = $action->livewire($this);
                    }

                    return $actions;
                }

                protected function fillForm(): void {}
            };

            $publishRecord = ReleaseView::query()->findOrFail($publishReleaseId);
            $updatedRecord = $editPage->updateRecordForTest($publishRecord, [
                'name' => 'Updated publish page release',
                'depends_on_release_ids' => [$dependencyId],
                'expected_aggregate_version' => (int) $publishRecord->aggregate_version,
            ]);
            $editPage->setRecordForTest(ReleaseView::query()->findOrFail((string) $updatedRecord->getKey()));
            $editPage->headerActionsForTest()['publish']->call();

            $publishedRelease = ReleaseView::query()->findOrFail($publishReleaseId);

            self::assertSame('Updated publish page release', $publishedRelease->name);
            self::assertSame(Release::STATUS_PUBLISHED, $publishedRelease->status);
            self::assertSame(
                'Page staged title',
                $publishedRelease->published_manifest['entries'][0]['summary']['title'] ?? null,
            );

            $cancelPage = new class extends EditReleasePage
            {
                public function setRecordForTest(ReleaseView $record): void
                {
                    $this->record = $record;
                }

                /**
                 * @return array<string, \Filament\Actions\Action>
                 */
                public function headerActionsForTest(): array
                {
                    $actions = [];

                    foreach ($this->getHeaderActions() as $action) {
                        $actions[$action->getName()] = $action->livewire($this);
                    }

                    return $actions;
                }

                protected function fillForm(): void {}
            };

            $cancelPage->setRecordForTest(ReleaseView::query()->findOrFail($cancelReleaseId));
            $cancelPage->headerActionsForTest()['cancel']->call();

            self::assertSame(Release::STATUS_CANCELLED, ReleaseView::query()->findOrFail($cancelReleaseId)->status);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function releaseManagementPayload(string $title, string $slug): array
    {
        return [
            'primary_locale' => 'en',
            'slug' => $slug,
            'locales' => [
                'en' => [
                    'title' => $title,
                    'excerpt' => null,
                    'content' => ['type' => 'doc', 'content' => []],
                ],
            ],
            'meta' => [],
            'published_at' => null,
        ];
    }

    private function seedManagedPublication(EventStore $store, string $publicationId, string $slug = 'managed-publication'): void
    {
        $store->append(
            new PublicationCreated(
                publicationId: $publicationId,
                entityCode: 'blog',
                slug: $slug,
                payload: $this->releaseManagementPayload('Live draft', $slug),
            ),
            PublicationAggregate::TYPE,
            $publicationId,
            expectedAggregateVersion: 0,
        );

        $store->append(
            new PublicationPublished(
                publicationId: $publicationId,
                payload: $this->releaseManagementPayload('Live published', $slug),
            ),
            PublicationAggregate::TYPE,
            $publicationId,
            expectedAggregateVersion: 1,
        );
    }

    /**
     * @param  Closure(): void  $work
     */
    private function withReleaseDocumentAccess(Closure $work): void
    {
        $app = app();
        $previousAccess = $app->make(PhotonMutationAccess::class);
        $previousAuthorizer = $app->make(PhotonAuthorizer::class);
        $previousRequest = $app->make(Request::class);
        $guard = Auth::guard();
        $previousUser = $guard->user();
        $request = Request::create('/release-test', 'POST');
        $user = new class implements Authenticatable
        {
            public function getAuthIdentifierName(): string
            {
                return 'id';
            }

            public function getAuthIdentifier(): string
            {
                return 'release-tester';
            }

            public function getAuthPasswordName(): string
            {
                return 'password';
            }

            public function getAuthPassword(): string
            {
                return '';
            }

            public function getRememberToken(): ?string
            {
                return null;
            }

            public function setRememberToken($value): void {}

            public function getRememberTokenName(): string
            {
                return 'remember_token';
            }
        };

        $app->instance('request', $request);
        $app->instance(Request::class, $request);
        $app->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
        {
            public function canManage(Request $request, string $documentKey): bool
            {
                return in_array($documentKey, ['releases', 'publications.blog'], true);
            }
        });

        if (method_exists($guard, 'setUser')) {
            $guard->setUser($user);
        }

        $app->forgetInstance(PhotonMutationAccess::class);
        $app->forgetInstance(RequestPhotonMutationAccess::class);
        $app->instance(PhotonMutationAccess::class, $app->make(RequestPhotonMutationAccess::class));

        try {
            $work();
        } finally {
            if ($previousUser !== null && method_exists($guard, 'setUser')) {
                $guard->setUser($previousUser);
            } elseif (method_exists($guard, 'logout')) {
                $guard->logout();
            }

            $app->instance(PhotonMutationAccess::class, $previousAccess);
            $app->instance(PhotonAuthorizer::class, $previousAuthorizer);
            $app->instance('request', $previousRequest);
            $app->instance(Request::class, $previousRequest);
        }
    }
}
