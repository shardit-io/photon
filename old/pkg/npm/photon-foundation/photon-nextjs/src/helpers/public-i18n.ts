import type {
	PhotonI18nValue,
	PhotonLocaleDescriptor,
	PhotonSite,
} from "@init/photon/server";

export const defaultPhotonPublicLocales: PhotonLocaleDescriptor[] = [];

const normalizePhotonPublicLocale = (
	value: unknown,
	index: number,
): PhotonLocaleDescriptor | null => {
	if (!value || typeof value !== "object") {
		return null;
	}

	const record = value as Record<string, unknown>;
	const code = typeof record.code === "string" ? record.code : null;

	if (!code) {
		return null;
	}

	return {
		code,
		label: typeof record.label === "string" ? record.label : code.toUpperCase(),
		status:
			record.status === "draft" || record.status === "inactive"
				? record.status
				: "active",
		isDefault: record.isDefault === true,
		sortOrder: typeof record.sortOrder === "number" ? record.sortOrder : index,
	};
};

export const readPhotonPublicLocales = (
	site?: PhotonSite | null,
	fallbackLocales: readonly PhotonLocaleDescriptor[] =
		defaultPhotonPublicLocales,
) => {
	const rawLocales = (site?.settings as Record<string, unknown> | undefined)
		?.locales as
		| { items?: unknown }
		| PhotonLocaleDescriptor[]
		| undefined;
	const items = Array.isArray(rawLocales)
		? rawLocales
		: rawLocales && typeof rawLocales === "object" && "items" in rawLocales
			? rawLocales.items
			: null;

	if (!Array.isArray(items)) {
		return [...fallbackLocales];
	}

	const locales = items
		.map(normalizePhotonPublicLocale)
		.filter((item): item is PhotonLocaleDescriptor => item !== null)
		.sort((left, right) => (left.sortOrder ?? 0) - (right.sortOrder ?? 0));

	return locales.length > 0 ? locales : [...fallbackLocales];
};

export const createPhotonPublicI18nValue = ({
	locale,
	contentLocale,
	interfaceLocale,
	site,
	fallbackLocales = defaultPhotonPublicLocales,
	interfaceLocales = [] as PhotonI18nValue["interfaceLocales"],
	translate = (key, fallback) => fallback ?? key,
}: {
	locale: string;
	contentLocale: string;
	interfaceLocale: string;
	site?: PhotonSite | null;
	fallbackLocales?: readonly PhotonLocaleDescriptor[];
	interfaceLocales?: PhotonI18nValue["interfaceLocales"];
	translate?: PhotonI18nValue["translate"];
}): PhotonI18nValue => {
	const locales = readPhotonPublicLocales(site, fallbackLocales);
	const publicLocales = locales.filter((item) => item.status === "active");
	const editableLocales = locales.filter((item) => item.status !== "inactive");

	return {
		defaultLocale:
			locales.find((item) => item.isDefault)?.code ??
			fallbackLocales[0]?.code ??
			locale,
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
