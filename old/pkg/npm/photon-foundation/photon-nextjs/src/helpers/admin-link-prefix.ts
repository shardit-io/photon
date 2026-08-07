const PHOTON_ADMIN_PATH_SEGMENT = "photon-admin";

export const normalizePhotonInternalPathPrefix = (prefix?: string) => {
	const normalized = prefix?.trim().replace(/\/+$/u, "");

	return normalized?.startsWith("/") ? normalized : "";
};

export const resolvePhotonAdminPathPrefixFromPathname = (
	currentPathname?: string | null,
	adminPrefixes?: readonly string[],
) => {
	const segments = (currentPathname ?? "").split("/").filter(Boolean);
	const normalizedPrefixes = (adminPrefixes ?? [])
		.map((prefix) => normalizePhotonInternalPathPrefix(prefix))
		.filter(Boolean);

	for (const prefix of normalizedPrefixes) {
		const prefixSegments = prefix.split("/").filter(Boolean);

		if (
			prefixSegments.length > 0 &&
			prefixSegments.every((segment, index) => segments[index] === segment)
		) {
			return prefix;
		}

		if (prefixSegments.length === 1 && segments.includes(prefixSegments[0]!)) {
			return prefix;
		}
	}

	return segments.includes(PHOTON_ADMIN_PATH_SEGMENT)
		? `/${PHOTON_ADMIN_PATH_SEGMENT}`
		: "";
};

const stripLocalePrefix = (pathname: string, locale?: string | null) => {
	const normalizedLocale = locale?.trim();

	if (!normalizedLocale) {
		return pathname;
	}

	const localePrefix = `/${normalizedLocale}`;

	if (pathname === localePrefix) {
		return "/";
	}

	return pathname.startsWith(`${localePrefix}/`)
		? pathname.slice(localePrefix.length)
		: pathname;
};

const inferCurrentLocale = (
	currentPathname?: string | null,
	adminPrefixes?: readonly string[],
) => {
	const segments = (currentPathname ?? "").split("/").filter(Boolean);
	const configuredAdminSegmentIndex = (adminPrefixes ?? [])
		.map((prefix) => normalizePhotonInternalPathPrefix(prefix))
		.filter(Boolean)
		.map((prefix) => prefix.split("/").filter(Boolean))
		.find(
			(prefixSegments) =>
				prefixSegments.length > 0 &&
				prefixSegments.every(
					(segment, index) => segments[index + 1] === segment,
				),
		)?.length;
	const adminSegmentIndex =
		configuredAdminSegmentIndex !== undefined
			? configuredAdminSegmentIndex
			: segments.indexOf(PHOTON_ADMIN_PATH_SEGMENT);

	return adminSegmentIndex > 0 ? segments[0] : undefined;
};

export const applyPhotonInternalPathPrefix = ({
	pathname,
	explicitPrefix,
	currentPathname,
	locale,
	adminPrefixes,
}: {
	pathname: string;
	explicitPrefix?: string;
	currentPathname?: string | null;
	locale?: string | null;
	adminPrefixes?: readonly string[];
}) => {
	const prefix =
		normalizePhotonInternalPathPrefix(explicitPrefix) ||
		resolvePhotonAdminPathPrefixFromPathname(currentPathname, adminPrefixes);
	const unlocalizedPathname = stripLocalePrefix(
		stripLocalePrefix(pathname, locale),
		inferCurrentLocale(currentPathname, adminPrefixes),
	);

	if (
		!prefix ||
		unlocalizedPathname === prefix ||
		unlocalizedPathname.startsWith(`${prefix}/`)
	) {
		return unlocalizedPathname;
	}

	return unlocalizedPathname === "/"
		? prefix
		: `${prefix}${unlocalizedPathname}`;
};
