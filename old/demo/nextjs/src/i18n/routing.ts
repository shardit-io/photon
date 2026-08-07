import { resolvePhotonLocaleCodes } from "@init/settings-photon/server";
import { defineRouting } from "next-intl/routing";

const supportedLocales = resolvePhotonLocaleCodes(
	process.env.NEXT_PUBLIC_TRANSLATABLE_LOCALES ??
		process.env.TRANSLATABLE_LOCALES,
);

// localeDetection=true → next-intl reads the `NEXT_LOCALE` cookie and routes
// returning visitors to the locale they last used. The cookie is written
// automatically by next-intl `Link`/`useRouter` (1-year default lifetime).
// This is the cookie-based persistence specified in V1; no localStorage.
export const routing = defineRouting({
	locales: supportedLocales,
	defaultLocale: supportedLocales[0] ?? "ru",
	localePrefix: "as-needed",
	localeDetection: true,
});
