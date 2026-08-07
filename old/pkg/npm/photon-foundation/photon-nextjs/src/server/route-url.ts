export type PhotonRouteSearchParams = Record<
	string,
	string | string[] | undefined
>;

export const toUrlSearchParams = (
	searchParams: PhotonRouteSearchParams,
) => {
	const urlSearchParams = new URLSearchParams();

	for (const [key, value] of Object.entries(searchParams)) {
		if (typeof value === "string") {
			urlSearchParams.set(key, value);
			continue;
		}

		if (Array.isArray(value)) {
			for (const entry of value) {
				if (typeof entry === "string") {
					urlSearchParams.append(key, entry);
				}
			}
		}
	}

	return urlSearchParams;
};

export const buildPathnameFromSegments = (path?: string[]) =>
	path && path.length > 0 ? `/${path.map(encodeURIComponent).join("/")}` : "/";

export const buildLocalizedRedirectHref = ({
	locale,
	path,
	searchParams,
	prefix,
}: {
	locale: string;
	path: string;
	searchParams: PhotonRouteSearchParams;
	prefix?: string;
}) => {
	const query = toUrlSearchParams(searchParams).toString();
	const localizedPath = `/${locale}${prefix ?? ""}${path === "/" ? "" : path}`;

	return query ? `${localizedPath}?${query}` : localizedPath;
};

export const serializeSearchParamsPayload = (
	searchParams: PhotonRouteSearchParams,
) =>
	JSON.stringify(
		Object.entries(searchParams)
			.map(
				([key, value]) =>
					[key, Array.isArray(value) ? [...value].sort() : value] as const,
			)
			.sort(([left], [right]) => left.localeCompare(right)),
	);

export const deserializeSearchParamsPayload = (payload: string) =>
	Object.fromEntries(JSON.parse(payload)) as PhotonRouteSearchParams;

export const deserializePathPayload = (payload: string) =>
	(JSON.parse(payload) as string[] | null) ?? undefined;
