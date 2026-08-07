import type {
	PublicationDetail,
	PublicationEntity,
	PublicationListResponse,
	PublicationRequest,
} from "./types";

type ListPublicationsInput = {
	entity?: null | string;
	category?: null | string;
	tag?: null | string;
	search?: null | string;
	perPage?: number;
};

export const createPublicationClient = (request: PublicationRequest) => ({
	listEntities: () =>
		request<{ data: PublicationEntity[] }>({
			path: "/publications/v1/entities",
		}),
	listPublications: (input: ListPublicationsInput = {}) =>
		request<PublicationListResponse>({
			path: "/publications/v1/publications",
			params: {
				entity: input.entity ?? undefined,
				category: input.category ?? undefined,
				tag: input.tag ?? undefined,
				search: input.search ?? undefined,
				per_page: input.perPage ?? undefined,
			},
		}),
	getPublication: (entity: string, slug: string) =>
		request<{ data: PublicationDetail }>({
			path: `/publications/v1/publications/${entity}/${slug}`,
		}),
});
