import type {
	PhotonI18nValue,
	PhotonInterfaceLocaleOption,
	PhotonLocaleDescriptor,
	PhotonSite,
} from "@init/photon/server";
import {
	normalizePhotonLocaleItems,
	resolvePhotonActiveLocales,
	resolvePhotonEditableLocales,
} from "@init/settings-photon/server";
import { routing } from "./routing";

/**
 * Интерфейсные локали (языки UI приложения)
 * Отдельно от сайт-локалей
 */
const INTERFACE_LOCALES: PhotonInterfaceLocaleOption[] = [
	{ code: "en", label: "EN" },
	{ code: "ru", label: "RU" },
];

const readSiteLocales = (
	site?: PhotonSite | null,
): PhotonLocaleDescriptor[] => {
	const rawLocales = (site?.settings as Record<string, unknown> | undefined)
		?.locales as { items?: unknown } | PhotonLocaleDescriptor[] | undefined;

	if (Array.isArray(rawLocales)) {
		return normalizePhotonLocaleItems(rawLocales, routing.defaultLocale);
	}

	if (rawLocales && typeof rawLocales === "object" && "items" in rawLocales) {
		return normalizePhotonLocaleItems(
			(rawLocales as { items?: unknown }).items,
			routing.defaultLocale,
		);
	}

	// Если сайт не имеет локалей в settings, используем routing.locales как fallback
	return routing.locales.map((code, index) => ({
		code,
		label: code.toUpperCase(),
		status: "active" as const,
		isDefault: index === 0,
		sortOrder: index,
	}));
};

export const createPhotonI18nValue = ({
	locale,
	contentLocale,
	interfaceLocale,
	site,
	translate,
}: {
	locale: string;
	contentLocale: string;
	interfaceLocale: string;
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
		interfaceLocales: INTERFACE_LOCALES,
		locales,
		publicLocales,
		editableLocales,
		showLocaleSwitcher: publicLocales.length > 1,
		translate,
	};
};
