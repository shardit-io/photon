import type { PhotonPageCatalogItem, PhotonResolvedPage } from "@init/photon";
import { coerceInterfaceLocale } from "@init/photon/shared";
import type { PhotonProfileCatalog } from "@init/photon/sdk";
import {
	createBaseFallbackResolvedPage,
	createBaseStarterProfileTree,
	type MarketingDemoLocale,
} from "@init/photon-base-kit";
import type { PhotonSdkProfileStarterSource } from "../sdk-types";

const BASE_KIT_SUPPORTED_LOCALES: readonly MarketingDemoLocale[] = ["en", "ru"];

const coerceToBaseKitLocale = (locale: string): MarketingDemoLocale =>
	coerceInterfaceLocale(locale, {
		supported: BASE_KIT_SUPPORTED_LOCALES,
		fallback: "en",
	}) as MarketingDemoLocale;

export type CreatePhotonStarterProfileTreeOptions = {
	/**
	 * Live profile catalog fetched at the server boundary. Threaded into
	 * `createBaseStarterProfileTree` so the starter tree's home document
	 * inherits its name/slug/family/color-scheme/design-preset from the PHP
	 * catalog row instead of the in-package marketing-demo fixture.
	 */
	catalog?: PhotonProfileCatalog;
	templateSlug?: string;
};

export const createPhotonStarterProfileTree = (
	locale: string,
	source: PhotonSdkProfileStarterSource,
	options: CreatePhotonStarterProfileTreeOptions = {},
) =>
	createBaseStarterProfileTree(coerceToBaseKitLocale(locale), source, {
		catalog: options.catalog,
		templateSlug: options.templateSlug,
	});

export const createPhotonFallbackResolvedPage = (
	pages: PhotonPageCatalogItem[] = [],
	locale: string = "ru",
): PhotonResolvedPage =>
	createBaseFallbackResolvedPage(pages, coerceToBaseKitLocale(locale));
