<?php

namespace Init\Photon\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Init\Settings\Support\LocaleRegistry;
use Init\Photon\Site\Registry\PhotonSiteSettingsExtensionRegistry;
use Init\Photon\Workspace\PhotonWorkspace;
use Init\Photon\Workspace\PhotonRequestWorkspaceResolver;
use Init\Photon\Workspace\PhotonWorkspaceContext;
use Symfony\Component\HttpFoundation\Response;

class ResolvePhotonLocaleContext
{
    public function __construct(
        protected LocaleRegistry $localeRegistry,
        protected PhotonSiteSettingsExtensionRegistry $siteSettingsExtensionRegistry,
        protected PhotonRequestWorkspaceResolver $workspaceResolver,
        protected PhotonWorkspaceContext $workspaceContext,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $this->workspaceResolver->fromPublicRequest($request);
        $requestedLocale = $this->requestedLocale($request);
        $locale = $this->resolveLocale($requestedLocale, $workspace);

        if ($locale === null) {
            abort(404, 'Locale not found.');
        }

        if ($workspace->isDefault()) {
            $this->localeRegistry->bootstrapApplicationLocales();
        }

        $locales = $this->resolveLocales($workspace);
        $defaultLocale = collect($locales)->firstWhere('isDefault', true) ?? $locale;

        config([
            'app.locale' => $locale['code'],
            'app.fallback_locale' => $defaultLocale['code'],
            'translatable.locales' => array_values(array_map(
                static fn (array $definition): string => $definition['code'],
                array_values(array_filter(
                    $locales,
                    static fn (array $definition): bool => ($definition['status'] ?? null) !== LocaleRegistry::STATUS_INACTIVE,
                )),
            )),
        ]);

        app()->setLocale($locale['code']);
        $request->attributes->set('photon_locale', $locale['code']);
        $request->attributes->set('photon_workspace', $workspace->toArray());

        return $this->workspaceContext->run($workspace, fn (): Response => $next($request));
    }

    /**
     * @return array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}|null
     */
    protected function resolveLocale(?string $requestedLocale, PhotonWorkspace $workspace): ?array
    {
        $locales = $this->resolveLocales($workspace);

        if ($requestedLocale === null) {
            return collect($locales)->firstWhere('isDefault', true);
        }

        $locale = collect($locales)->firstWhere('code', $requestedLocale);

        if (! is_array($locale)) {
            return null;
        }

        if ($locale['status'] === LocaleRegistry::STATUS_INACTIVE) {
            return null;
        }

        return $locale;
    }

    /**
     * @return array<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    protected function resolveLocales(PhotonWorkspace $workspace): array
    {
        $locales = $this->siteSettingsExtensionRegistry->resolve($workspace)['locales']['items'] ?? null;

        if (! is_array($locales) || $locales === []) {
            return $workspace->isDefault()
                ? $this->localeRegistry->all()
                : [$this->localeRegistry->default()];
        }

        return array_values(array_filter($locales, static fn (mixed $locale): bool => is_array($locale)));
    }

    protected function requestedLocale(Request $request): ?string
    {
        $value = $request->header('X-Locale');

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }
}
