import {
	pageSeoService,
	type PageSeoMetadataFallback,
	type PageSeoMetadataLocaleAwareness,
} from "./page-seo.service";
import type { SeoData } from "./types";

interface PageParams {
	[key: string]: string | string[];
}

interface GenerateSeoPageMetadataOptions<TParams extends PageParams> {
	fallback:
		| PageSeoMetadataFallback
		| ((
				params: TParams,
		  ) => PageSeoMetadataFallback | Promise<PageSeoMetadataFallback>);
	path: (params: TParams) => string;
	seoData: (params: TParams) => Promise<null | SeoData>;
	locales?: (
		params: TParams,
	) =>
		| PageSeoMetadataLocaleAwareness
		| Promise<PageSeoMetadataLocaleAwareness | null>
		| null;
}

export function generateSeoPageMetadataFactory<TParams extends PageParams>({
	fallback,
	path,
	seoData,
	locales,
}: GenerateSeoPageMetadataOptions<TParams>) {
	return async ({
		params,
	}: {
		params: Promise<TParams> | TParams;
	}) => {
		const resolvedParams = await params;
		const fallbackMetadata =
			typeof fallback === "function"
				? await fallback(resolvedParams)
				: fallback;
		const resolvedLocales = locales ? await locales(resolvedParams) : undefined;

		return pageSeoService.generateMetadata({
			fallback: fallbackMetadata,
			pathname: path(resolvedParams),
			seoData: await seoData(resolvedParams),
			...(resolvedLocales ? { locales: resolvedLocales } : {}),
		});
	};
}
