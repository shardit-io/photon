export type PublicationEntity = {
	code: string;
	label: string;
	singularLabel: string;
	pluralLabel: string;
};

export type PublicationCategory = {
	id: string;
	name: string;
	slug: string;
};

export type PublicationSummary = {
	id: string;
	entity: {
		code: string;
		label: string;
	};
	title: string;
	slug: string;
	excerpt: null | string;
	previewImageUrl: null | string;
	publishedAt: null | string;
	categories: PublicationCategory[];
};

export type PublicationDetail = PublicationSummary & {
	content: unknown;
	tags: PublicationCategory[];
	meta: Record<string, unknown> | null;
	updatedAt: null | string;
	createdAt: null | string;
	status: null | string;
};

export type PublicationListMeta = {
	currentPage: number;
	lastPage: number;
	perPage: number;
	total: number;
};

export type PublicationListResponse = {
	data: PublicationSummary[];
	meta: PublicationListMeta;
};

export type PublicationRequest = <T>(input: {
	path: string;
	params?: Record<string, unknown>;
}) => Promise<T>;
