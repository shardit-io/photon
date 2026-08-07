import { resolvePhotonLocaleCodes } from "@init/settings-photon/server";
import { defineRouting } from "next-intl/routing";

const supportedLocales = resolvePhotonLocaleCodes(
	process.env.NEXT_PUBLIC_TRANSLATABLE_LOCALES ??
		process.env.TRANSLATABLE_LOCALES,
);

export const routing = defineRouting({
	locales: supportedLocales,
	defaultLocale: supportedLocales[0] ?? "ru",
	localePrefix: "as-needed",
	localeDetection: false,
});
