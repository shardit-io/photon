import type { Metadata } from "next";
import { headers } from "next/headers";
import {
	buildHreflangAlternates,
	type HreflangLocaleInput,
} from "./build-hreflang-alternates";
import type { SeoData, SeoMediaAsset } from "./types";

type SupportedOpenGraphType = "article" | "website";

export interface PageSeoMetadataFallback {
	title: string;
	description: string;
	image_url?: null | string;
	keywords?: string[];
	og_type?: SupportedOpenGraphType;
	site_name?: string;
	locale?: string;
	twitter_image_url?: null | string;
}

export interface PageSeoMetadataLocaleAwareness {
	currentLocale: string;
	locales: readonly HreflangLocaleInput[];
	publicOnly?: boolean;
}

export interface PageSeoMetadataInput {
	fallback: PageSeoMetadataFallback;
	pathname: string;
	seoData: null | SeoData;
	locales?: PageSeoMetadataLocaleAwareness;
}

const SITE_URL_ENV_KEYS = [
	"NEXT_PUBLIC_SITE_URL",
	"SITE_URL",
	"NEXT_PUBLIC_APP_URL",
	"APP_URL",
] as const;

const hasText = (value: null | string | undefined): value is string =>
	typeof value === "string" && value.trim().length > 0;

const toUrl = (value: string): null | URL => {
	try {
		return new URL(value);
	} catch {
		return null;
	}
};

class PageSeoService {
	async generateMetadata({
		fallback,
		pathname,
		seoData,
		locales,
	}: PageSeoMetadataInput): Promise<Metadata> {
		const metadataBase = await this.resolveMetadataBase();
		const normalizedPathname = this.normalizePathname(pathname);
		const canonicalUrl =
			this.resolveAbsoluteUrl(seoData?.canonical_url, metadataBase) ??
			this.resolveAbsoluteUrl(normalizedPathname, metadataBase) ??
			normalizedPathname;
		const openGraphUrl =
			this.resolveAbsoluteUrl(seoData?.og_url, metadataBase) ?? canonicalUrl;
		const ogImageUrl =
			this.resolveMediaUrl(seoData?.og_image, metadataBase) ??
			this.resolveAbsoluteUrl(fallback.image_url, metadataBase);
		const twitterImageUrl =
			this.resolveMediaUrl(seoData?.twitter_image, metadataBase) ??
			this.resolveAbsoluteUrl(fallback.twitter_image_url, metadataBase) ??
			ogImageUrl;
		const keywords = seoData?.keywords?.length
			? seoData.keywords
			: fallback.keywords;
		const ogType = this.resolveOpenGraphType(
			seoData?.og_type,
			fallback.og_type,
		);

		const languageAlternates = locales
			? buildHreflangAlternates({
					currentPathname: normalizedPathname,
					currentLocale: locales.currentLocale,
					locales: locales.locales,
					publicOnly: locales.publicOnly ?? true,
					metadataBase,
				})
			: undefined;

		return {
			alternates: canonicalUrl
				? {
						canonical: canonicalUrl,
						...(languageAlternates &&
						Object.keys(languageAlternates).length > 0
							? { languages: languageAlternates }
							: {}),
					}
				: undefined,
			description: this.pickText(seoData?.description, fallback.description),
			keywords: keywords?.length ? keywords : undefined,
			metadataBase: metadataBase ?? undefined,
			openGraph: {
				description: this.pickText(
					seoData?.og_description,
					seoData?.description,
					fallback.description,
				),
				images: ogImageUrl ? [{ url: ogImageUrl }] : undefined,
				locale: fallback.locale,
				siteName: fallback.site_name,
				title: this.pickText(seoData?.og_title, seoData?.title, fallback.title),
				type: ogType,
				url: openGraphUrl,
			},
			robots: hasText(seoData?.robots) ? seoData.robots : undefined,
			title: this.pickText(seoData?.title, fallback.title),
			twitter: {
				card: twitterImageUrl ? "summary_large_image" : "summary",
				description: this.pickText(
					seoData?.twitter_description,
					seoData?.description,
					fallback.description,
				),
				images: twitterImageUrl ? [twitterImageUrl] : undefined,
				title: this.pickText(
					seoData?.twitter_title,
					seoData?.title,
					fallback.title,
				),
			},
		};
	}

	private normalizePathname(pathname: string): string {
		if (!hasText(pathname)) {
			return "/";
		}

		return pathname.startsWith("/") ? pathname : `/${pathname}`;
	}

	private pickText(...values: Array<null | string | undefined>): string {
		for (const value of values) {
			if (hasText(value)) {
				return value.trim();
			}
		}

		return "";
	}

	private resolveOpenGraphType(
		seoType: null | string | undefined,
		fallbackType: SupportedOpenGraphType | undefined,
	): SupportedOpenGraphType {
		if (seoType === "article" || seoType === "website") {
			return seoType;
		}

		return fallbackType ?? "website";
	}

	private resolveMediaUrl(
		media: null | SeoMediaAsset | undefined,
		metadataBase: null | URL,
	): string | undefined {
		if (!media) {
			return undefined;
		}

		return this.resolveAbsoluteUrl(media.original_url, metadataBase);
	}

	private resolveAbsoluteUrl(
		value: null | string | undefined,
		metadataBase: null | URL,
	): string | undefined {
		if (!hasText(value)) {
			return undefined;
		}

		const absoluteUrl = toUrl(value);

		if (absoluteUrl) {
			return absoluteUrl.toString();
		}

		if (!metadataBase) {
			return value;
		}

		return new URL(value, metadataBase).toString();
	}

	private async resolveMetadataBase(): Promise<null | URL> {
		for (const key of SITE_URL_ENV_KEYS) {
			const envValue = process.env[key];

			if (!hasText(envValue)) {
				continue;
			}

			const url = toUrl(envValue);

			if (url) {
				return url;
			}
		}

		const requestHeaders = await headers();
		const host =
			requestHeaders.get("x-forwarded-host") ?? requestHeaders.get("host");

		if (!hasText(host)) {
			return null;
		}

		const protocol =
			requestHeaders.get("x-forwarded-proto") ??
			(this.isLocalHost(host) ? "http" : "https");

		return toUrl(`${protocol}://${host}`);
	}

	private isLocalHost(host: string): boolean {
		return host.includes("localhost") || host.startsWith("127.0.0.1");
	}
}

export const pageSeoService = new PageSeoService();
