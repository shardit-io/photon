<?php

namespace Init\SeoPhoton\PageSettings;

use Init\Seo\Models\SeoMeta;
use Init\Seo\Models\SeoPage;
use Init\Seo\Services\SeoMetaService;
use Init\SeoPhoton\Support\SeoPhotonSettingsPayloadFactory;
use Init\SeoPhoton\Support\SeoPhotonSettingsPersister;
use Init\Photon\Pages\Support\PhotonPageRuntime;
use Init\Photon\Workspace\PhotonWorkspaceContext;
use Init\Photon\Workspace\PhotonWorkspaceStore;

class SeoPhotonPageSettingsSynchronizer
{
    public function __construct(
        protected SeoMetaService $seoMetaService,
        protected SeoPhotonSettingsPayloadFactory $payloadFactory,
        protected SeoPhotonSettingsPersister $persister,
        protected PhotonWorkspaceContext $workspaceContext,
        protected PhotonWorkspaceStore $workspaceStore,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolve(PhotonPageRuntime $page, string $scope): ?array
    {
        if (! $this->supportsScope($page, $scope)) {
            return null;
        }

        $workspace = $this->workspaceContext->current();

        if (! $workspace->isDefault()) {
            return $this->workspaceStore->get($workspace, $this->workspaceKey($page, $scope));
        }

        /** @var SeoPage|null $seoPage */
        $seoPage = SeoPage::query()
            ->where('path', $page->route)
            ->with(['seoMeta.resourceTemplate', 'seoMeta.media'])
            ->first();

        /** @var SeoMeta|null $seoMeta */
        $seoMeta = $seoPage?->seoMeta;

        return $this->payloadFactory->fromSeoMeta(
            $seoMeta,
            SeoPage::class,
            [],
            [
                'id' => $seoPage?->getKey(),
                'includeInSitemap' => $seoPage?->include_in_sitemap ?? true,
            ],
        );
    }

    public function persist(PhotonPageRuntime $page, string $scope, mixed $value): void
    {
        if (! $this->supportsScope($page, $scope) || ! is_array($value)) {
            return;
        }

        $workspace = $this->workspaceContext->current();

        if (! $workspace->isDefault()) {
            $this->workspaceStore->put($workspace, $this->workspaceKey($page, $scope), $value);

            return;
        }

        /** @var SeoPage|null $seoPage */
        $seoPage = is_string($value['id'] ?? null)
            ? SeoPage::query()->find($value['id'])
            : null;

        if (! $seoPage instanceof SeoPage) {
            $seoPage = SeoPage::query()->where('path', $page->route)->first();
        }

        $seoPage ??= new SeoPage();

        $seoPage->forceFill([
            'path' => $page->route,
            'include_in_sitemap' => (bool) ($value['includeInSitemap'] ?? true),
        ])->save();

        /** @var SeoMeta $seoMeta */
        $seoMeta = $seoPage->seoMeta()->firstOrNew();
        $seoMeta->seoable()->associate($seoPage);
        $this->persister->syncSeoMeta($seoMeta, $value);
    }

    public function resolveRuntimeData(PhotonPageRuntime $page): array
    {
        if ($page->isDynamic && $page->route !== $page->routePattern) {
            return [];
        }

        $workspace = $this->workspaceContext->current();

        if (! $workspace->isDefault()) {
            $payload = $this->workspaceStore->get($workspace, $this->workspaceKey($page, $page->isDynamic ? 'template' : 'page'));

            if (! is_array($payload)) {
                return [];
            }

            return [
                'seo' => $payload,
            ];
        }

        /** @var SeoPage|null $seoPage */
        $seoPage = SeoPage::query()
            ->where('path', $page->route)
            ->with(['seoMeta.resourceTemplate.globalTemplate', 'seoMeta.media'])
            ->first();

        $seoData = $seoPage instanceof SeoPage
            ? $this->seoMetaService->getEntitySeoData($seoPage)
            : null;

        if ($seoData === null) {
            return [];
        }

        return [
            'seo' => $seoData->toArray(),
        ];
    }

    public function supportsScope(PhotonPageRuntime $page, string $scope): bool
    {
        return match ($scope) {
            'page' => ! $page->isDynamic,
            'template' => $page->isDynamic && $page->route === $page->routePattern,
            default => false,
        };
    }

    protected function workspaceKey(PhotonPageRuntime $page, string $scope): string
    {
        return 'page-settings:seo:' . $scope . ':' . md5($page->key . '|' . $page->routePattern . '|' . $page->route);
    }
}
