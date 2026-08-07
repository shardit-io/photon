export interface HreflangLocaleInput {
	code: string;
	status?: "active" | "draft" | "inactive";
	isDefault?: boolean;
}

export interface BuildHreflangAlternatesInput {
	/** Path including current locale prefix, e.g. "/en/about" or "/en". */
	currentPathname: string;
	/** Current locale code, e.g. "en". */
	currentLocale: string;
	/** All locales known to the site. Filtering is performed inside. */
	locales: readonly HreflangLocaleInput[];
	/**
	 * If true (default), only active locales are emitted. Use `false` for the
	 * admin bundle where draft locales are also legitimate alternates.
	 */
	publicOnly?: boolean;
	/**
	 * Optional absolute base URL. When provided, hreflang URLs are absolute.
	 * Otherwise paths-only.
	 */
	metadataBase?: null | URL | string;
}

const stripLocalePrefix = (
	pathname: string,
	localeCodes: readonly string[],
): string => {
	const normalized = pathname.startsWith("/") ? pathname : `/${pathname}`;
	const parts = normalized.split("/");
	const candidate = parts[1];
	if (candidate && localeCodes.includes(candidate)) {
		const rest = parts.slice(2).join("/");
		return rest.length === 0 ? "/" : `/${rest}`;
	}
	return normalized;
};

const composeUrl = (
	pathname: string,
	metadataBase: null | URL | string | undefined,
): string => {
	const normalized = pathname.startsWith("/") ? pathname : `/${pathname}`;
	if (!metadataBase) {
		return normalized;
	}
	const base =
		typeof metadataBase === "string" ? new URL(metadataBase) : metadataBase;
	return new URL(normalized, base).toString();
};

const buildLocalePath = (locale: string, restPath: string): string => {
	const trimmed = restPath === "/" ? "" : restPath;
	return `/${locale}${trimmed}`;
};

/**
 * Build the `alternates.languages` map for Next.js `Metadata`.
 *
 * Public-bundle behavior:
 * - Includes only locales with status === "active" (or unspecified, treated as active).
 * - Adds "x-default" pointing at the default locale URL.
 *
 * Admin-bundle behavior (`publicOnly: false`):
 * - Includes active and draft. Inactive is always excluded.
 * - "x-default" omitted (admin doesn't use hreflang for SEO).
 */
export const buildHreflangAlternates = ({
	currentPathname,
	currentLocale,
	locales,
	publicOnly = true,
	metadataBase = null,
}: BuildHreflangAlternatesInput): Record<string, string> => {
	const allowed = locales.filter((locale) => {
		if (locale.status === "inactive") return false;
		if (publicOnly && locale.status === "draft") return false;
		return true;
	});

	const allowedCodes = allowed.map((l) => l.code);
	const restPath = stripLocalePrefix(
		currentPathname,
		[currentLocale, ...allowedCodes],
	);

	const result: Record<string, string> = {};

	for (const locale of allowed) {
		const path = buildLocalePath(locale.code, restPath);
		result[locale.code] = composeUrl(path, metadataBase);
	}

	if (publicOnly) {
		const defaultLocale = allowed.find((l) => l.isDefault);
		if (defaultLocale) {
			result["x-default"] = composeUrl(
				buildLocalePath(defaultLocale.code, restPath),
				metadataBase,
			);
		}
	}

	return result;
};
