import {
	normalizePhotonLocaleItems,
	resolvePhotonActiveLocales,
	resolvePhotonEditableLocales,
} from "@init/settings-photon/server";
import type {
	PhotonI18nValue,
	PhotonInterfaceLocaleOption,
	PhotonLocaleDescriptor,
	PhotonSite,
} from "@init/photon/server";
import { routing } from "./routing";

const buildFallbackLocales = (): PhotonLocaleDescriptor[] =>
	routing.locales.map((code, index) => ({
		code,
		label: code.toUpperCase(),
		status: "active",
		isDefault: index === 0,
		sortOrder: index,
	}));

const readSiteLocales = (site?: PhotonSite | null) => {
	const rawLocales = (site?.settings as Record<string, unknown> | undefined)
		?.locales as
		| { items?: unknown }
		| PhotonLocaleDescriptor[]
		| undefined;

	if (Array.isArray(rawLocales)) {
		return normalizePhotonLocaleItems(
			rawLocales,
			routing.defaultLocale,
		);
	}

	if (rawLocales && typeof rawLocales === "object" && "items" in rawLocales) {
		return normalizePhotonLocaleItems(
			(rawLocales as { items?: unknown }).items,
			routing.defaultLocale,
		);
	}

	return buildFallbackLocales();
};

export const createPhotonI18nValue = ({
	locale,
	contentLocale,
	interfaceLocale,
	interfaceLocales,
	site,
	translate,
}: {
	locale: string;
	contentLocale: string;
	interfaceLocale: string;
	interfaceLocales: PhotonInterfaceLocaleOption[];
	site?: PhotonSite | null;
	translate: PhotonI18nValue["translate"];
}): PhotonI18nValue => {
	const locales = readSiteLocales(site);
	const publicLocales = resolvePhotonActiveLocales(locales);
	const editableLocales = resolvePhotonEditableLocales(locales);

	return {
		defaultLocale:
			locales.find((item) => item.isDefault)?.code ?? routing.defaultLocale,
		locale,
		contentLocale,
		interfaceLocale,
		interfaceLocales,
		locales,
		publicLocales,
		editableLocales,
		showLocaleSwitcher: publicLocales.length > 1,
		translate,
	};
};
