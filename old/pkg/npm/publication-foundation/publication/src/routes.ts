export const buildPublicationArchiveRoute = (entityCode: string) =>
	`/${entityCode.trim().replace(/^\/+|\/+$/g, "")}`;

export const buildPublicationSingleRoute = (
	entityCode: string,
	slug: string,
) =>
	`${buildPublicationArchiveRoute(entityCode)}/${slug
		.trim()
		.replace(/^\/+|\/+$/g, "")}`;
