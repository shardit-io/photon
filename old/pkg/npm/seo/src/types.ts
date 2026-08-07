export interface SeoMediaAsset {
	id?: string;
	file_name?: string;
	mime_type?: null | string;
	name?: null | string;
	original_url?: null | string;
	preview_url?: null | string;
	[key: string]: unknown;
}

export interface SeoData {
	title: null | string;
	description: null | string;
	keywords: string[];
	canonical_url: null | string;
	robots: null | string;
	og_title: null | string;
	og_description: null | string;
	og_type: null | string;
	og_url: null | string;
	twitter_title: null | string;
	twitter_description: null | string;
	json_ld: unknown[];
	og_image: null | SeoMediaAsset;
	twitter_image: null | SeoMediaAsset;
	priority: null | number;
}
