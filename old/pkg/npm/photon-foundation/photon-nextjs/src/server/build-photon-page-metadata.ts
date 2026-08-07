import {
	pageSeoService,
	type HreflangLocaleInput,
	type SeoData,
} from "@init/seo";
import type { PhotonResolvedPage } from "@init/photon/server";

const defaultDescription =
	"Package-first website editing framework with live preview, content mode, builder mode and backend persistence.";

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
	resolvedPage: null | PhotonResolvedPage,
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

const resolveBrandFavicon = (
	resolvedPage: null | PhotonResolvedPage,
): string | undefined => {
	const settings = resolvedPage?.site?.settings as
		| Record<string, unknown>
		| undefined;
	const brand = settings?.brand as Record<string, unknown> | undefined;
	const url = brand?.faviconUrl;
	return typeof url === "string" && url.length > 0 ? url : undefined;
};

export interface BuildPhotonPageMetadataOptions {
	publicOnly?: boolean;
}

export const buildPhotonPageMetadata = async (
	pathname: string,
	resolvedPage: null | PhotonResolvedPage,
	locale: string,
	options: BuildPhotonPageMetadataOptions = {},
) => {
	const siteLocales = resolveSiteLocales(resolvedPage);
	const faviconUrl = resolveBrandFavicon(resolvedPage);

	const metadata = await pageSeoService.generateMetadata({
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
						publicOnly: options.publicOnly ?? true,
					},
				}
			: {}),
	});

	if (faviconUrl) {
		return { ...metadata, icons: { icon: faviconUrl } };
	}
	return metadata;
};
