import { getRequestConfig } from "next-intl/server";
import { routing } from "./routing";

const messageLoaders: Record<string, () => Promise<Record<string, unknown>>> = {
	en: async () => (await import("../messages/en.json")).default,
	ru: async () => (await import("../messages/ru.json")).default,
};

export default getRequestConfig(async ({ requestLocale }) => {
	const resolvedLocale = await requestLocale;
	const locale =
		typeof resolvedLocale === "string" &&
		routing.locales.includes(resolvedLocale)
			? resolvedLocale
			: routing.defaultLocale;
	const loadMessages =
		messageLoaders[locale] ?? messageLoaders[routing.defaultLocale];

	return {
		locale,
		messages: await loadMessages(),
	};
});
