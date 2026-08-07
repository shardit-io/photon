import {
	pageSeoService,
	type HreflangLocaleInput,
	type SeoData,
} from "@init/seo";
import type { PhotonResolvedPage } from "@init/photon";
import {
	composePhotonSurfaceDocument,
	resolvePhotonSiteDesignSettings,
} from "@init/photon/server";

const defaultDescription =
	"Package-first website editing framework with live preview, content mode, builder mode and backend persistence.";

type SurfaceComposablePhotonPage = {
	document: Parameters<typeof composePhotonSurfaceDocument>[0];
	site: Parameters<typeof composePhotonSurfaceDocument>[1];
};

export type PublicPhotonProjectionInput = Pick<
	PhotonResolvedPage,
	"page" | "document" | "resources" | "pageSettings" | "runtimeData" | "site"
>;

export type PublicPhotonResolvedPage = Pick<
	PhotonResolvedPage,
	"page" | "document" | "resources" | "pageSettings" | "runtimeData" | "site"
>;

const publicResourceKeys = new Set([
	"auth",
	"commerce.taxonomy.categories",
	"commerce.taxonomy.ingredients",
	"commerceCart",
	"commerceCartSummary",
	"commerceCatalog",
	"commerceOrders",
	"commerceProduct",
	"publication",
	"publicationArchive",
]);

export const toPublicPhotonResources = (
	resources: PhotonResolvedPage["resources"],
) =>
	Object.fromEntries(
		Object.entries(resources).filter(([key]) => publicResourceKeys.has(key)),
	);

const toPublicSiteDesignSettings = (design: unknown) => {
	const {
		presetId: _presetId,
		colorSchemeId: _colorSchemeId,
		...settings
	} = resolvePhotonSiteDesignSettings(design);

	return settings;
};

export const toPublicPhotonSite = (
	site: PhotonResolvedPage["site"],
): PhotonResolvedPage["site"] => ({
	settings: {
		...site.settings,
		design: toPublicSiteDesignSettings(site.settings.design),
	},
	regions: Object.fromEntries(
		Object.entries(site.regions).map(([key, region]) => [
			key,
			{
				key: region.key,
				label: region.label,
				order: region.order,
				lockedOnCanvas: region.lockedOnCanvas,
				document: {
					id: `public-site-region:${region.key}`,
					name: region.label,
					route: `/_site/${region.key}`,
					updatedAt: "",
					blocks: [],
				},
			},
		]),
	),
});

export const toPublicPhotonResolvedPage = <
	TPage extends
		| (SurfaceComposablePhotonPage &
				PublicPhotonProjectionInput)
		| null,
>(
	page: TPage,
): PublicPhotonResolvedPage | null => {
	if (!page) {
		return null;
	}

	return {
		page: page.page,
		document: composePhotonSurfaceDocument(page.document, page.site),
		resources: toPublicPhotonResources(page.resources),
		pageSettings: page.pageSettings,
		runtimeData: page.runtimeData,
		site: toPublicPhotonSite(page.site),
	};
};

const resolveSeoData = (value: unknown): null | SeoData =>
	typeof value === "object" && value !== null ? (value as SeoData) : null;

const resolveOpenGraphLocale = (value: string) => {
	switch (value) {
		case "ru":
			return "ru_RU";
		case "en":
			return "en_US";
		default:
			return value.replace("-", "_");
	}
};

const resolveSiteLocales = (
	resolvedPage: null | PublicPhotonResolvedPage,
): HreflangLocaleInput[] => {
	const settings = resolvedPage?.site?.settings as
		| Record<string, unknown>
		| undefined;
	const raw = settings?.locales as
		| { items?: unknown }
		| HreflangLocaleInput[]
		| undefined;
	const items = Array.isArray(raw)
		? raw
		: raw && typeof raw === "object" && "items" in raw && Array.isArray(raw.items)
			? (raw.items as HreflangLocaleInput[])
			: [];
	return items.filter(
		(item): item is HreflangLocaleInput =>
			typeof item === "object" &&
			item !== null &&
			typeof (item as HreflangLocaleInput).code === "string",
	);
};

export const buildPublicPhotonPageMetadata = async (
	pathname: string,
	resolvedPage: null | PublicPhotonResolvedPage,
	locale: string,
) => {
	const siteLocales = resolveSiteLocales(resolvedPage);

	return pageSeoService.generateMetadata({
		fallback: {
			title: resolvedPage?.page.name ?? "Photon",
			description: resolvedPage?.page.description ?? defaultDescription,
			site_name: "Photon",
			locale: resolveOpenGraphLocale(locale),
		},
		pathname,
		seoData: resolveSeoData(resolvedPage?.runtimeData?.seo),
		...(siteLocales.length > 0
			? {
					locales: {
						currentLocale: locale,
						locales: siteLocales,
						publicOnly: true,
					},
				}
			: {}),
	});
};
