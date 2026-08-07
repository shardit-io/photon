"use client";

export type PhotonRuntimePageDecorator<TPage> = (
	page: TPage,
	input: {
		path: string;
		search: string;
		services?: Record<string, unknown>;
	},
) => TPage;

export const composePhotonRuntimePageDecorators =
	<TPage,>(
		decorators: readonly PhotonRuntimePageDecorator<TPage>[],
	): PhotonRuntimePageDecorator<TPage> =>
	(page, input) =>
		decorators.reduce((nextPage, decorator) => decorator(nextPage, input), page);

export const createPhotonClientRuntimePageService = <
	TPageService extends {
		resolvePage: (...args: any[]) => Promise<unknown>;
	},
	TPage,
>({
	pageService,
	initialSearchSnapshot,
	decoratePage,
}: {
	pageService: TPageService;
	initialSearchSnapshot?: null | string;
	decoratePage: PhotonRuntimePageDecorator<TPage>;
}) => ({
	...pageService,
	resolvePage: async (...args: any[]): Promise<TPage> => {
		const resolvedPage = (await pageService.resolvePage(...args)) as TPage;
		const [path] = args as [string, ...unknown[]];
		const search =
			typeof window === "undefined"
				? (initialSearchSnapshot ?? "")
				: window.location.search;

		return decoratePage(resolvedPage, {
			path,
			search,
		});
	},
});
