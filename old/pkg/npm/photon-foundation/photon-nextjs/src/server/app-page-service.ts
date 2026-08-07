import type { createPhotonPageService } from "../api/photon.service";
import { isPageResolverNotFoundError } from "./http-errors";
import {
	createPackagedPhotonDocuments,
	normalizePackageDocumentRoute,
	type PhotonPackagedDocuments,
} from "./packaged-documents";

type BasePhotonPageService = ReturnType<
	typeof createPhotonPageService
>;
type ResolvedPhotonPage = Awaited<
	ReturnType<BasePhotonPageService["resolvePage"]>
>;
type PhotonPageServiceOptions = NonNullable<
	Parameters<BasePhotonPageService["resolvePage"]>[1]
>;
type PhotonPrivatePageServiceOptions =
	PhotonPageServiceOptions & {
		publicRuntimeProjection?: false;
	};
export type PublicRuntimePageServiceOptions =
	PhotonPageServiceOptions & {
		publicRuntimeProjection: true;
	};
type PhotonPublicPageServiceOptions =
	PhotonPageServiceOptions & {
		publicRuntimeProjection?: boolean;
	};
export type PublicRuntimePageServiceResult = Pick<
	ResolvedPhotonPage,
	"page" | "document" | "resources" | "pageSettings" | "runtimeData" | "site"
>;

export type PhotonPageDecorator = <TPage extends ResolvedPhotonPage>(
	path: string,
	page: TPage,
	input?: {
		services?: Record<string, unknown>;
	},
) => Promise<TPage> | TPage;

export type PhotonSearchProvider = (
	query: string,
	limit: number,
	options?: Parameters<BasePhotonPageService["search"]>[2] & {
		services?: Record<string, unknown>;
	},
) => Promise<Awaited<ReturnType<BasePhotonPageService["search"]>>["results"]>;

const shouldUsePublicRuntimeProjection = (
	options: Parameters<BasePhotonPageService["resolvePage"]>[1],
) =>
	(options as PhotonPublicPageServiceOptions | undefined)
		?.publicRuntimeProjection === true;

const toPublicRuntimePageServiceResult = (
	page: ResolvedPhotonPage,
): PublicRuntimePageServiceResult => {
	const {
		pages: _pages,
		workspace: _workspace,
		capabilities: _capabilities,
		revision: _revision,
		integrations: _integrations,
		...publicPage
	}: ResolvedPhotonPage & {
		integrations?: unknown;
		revision?: unknown;
	} = page;

	return publicPage;
};

export const createPhotonAppPageService = (
	basePhotonPageService: BasePhotonPageService,
	options: {
		pageDecorators?: readonly PhotonPageDecorator[];
		searchProviders?: readonly PhotonSearchProvider[];
		packagedDocuments?: PhotonPackagedDocuments;
	} = {},
) => {
	const pageDecorators = options.pageDecorators ?? [];
	const searchProviders = options.searchProviders ?? [];
	const packagedDocuments =
		options.packagedDocuments ?? createPackagedPhotonDocuments();
	const applyPageDecorators = async <TPage extends ResolvedPhotonPage>(
		path: string,
		page: TPage,
	) => {
		let nextPage = page;

		for (const decorator of pageDecorators) {
			nextPage = await decorator(path, nextPage);
		}

		return nextPage;
	};
	async function resolvePhotonPage(
		path: string,
		options: PublicRuntimePageServiceOptions,
	): Promise<PublicRuntimePageServiceResult>;
	async function resolvePhotonPage(
		path: string,
		options?: PhotonPrivatePageServiceOptions,
	): Promise<ResolvedPhotonPage>;
	async function resolvePhotonPage(
		path: string,
		options?: PhotonPublicPageServiceOptions,
	): Promise<ResolvedPhotonPage | PublicRuntimePageServiceResult> {
		const args: [string, PhotonPageServiceOptions | undefined] = [
			path,
			options,
		];
		const resolveShellPage = basePhotonPageService.resolvePage.bind(
			basePhotonPageService,
		);

		if (shouldUsePublicRuntimeProjection(options)) {
			return basePhotonPageService
				.resolvePage(...args)
				.catch(async (error) => {
					if (!isPageResolverNotFoundError(error)) {
						throw error;
					}

					const packagedPage = await packagedDocuments.resolvePackagedDocumentPage(
						path,
						options,
						resolveShellPage,
					);

					if (!packagedPage) {
						throw error;
					}

					return packagedPage;
				})
				.then(packagedDocuments.withAccountLayoutPage)
				.then(packagedDocuments.withPackagedPagesCatalog)
				.then((page) => applyPageDecorators(path, page))
				.then(toPublicRuntimePageServiceResult);
		}

		let page: ResolvedPhotonPage;
		const packagedDocument = packagedDocuments.findDocumentForPath(path);

		if (packagedDocument) {
			const pagesResponse = await basePhotonPageService
				.listPages(args[1])
				.catch(() => null);
			const routeExists = pagesResponse?.pages.some(
				(candidate) =>
					normalizePackageDocumentRoute(candidate.route) ===
					normalizePackageDocumentRoute(packagedDocument[1].route),
			);

			if (pagesResponse && !routeExists) {
				const packagedPage = await packagedDocuments.resolvePackagedDocumentPage(
					path,
					options,
					resolveShellPage,
				);

				if (packagedPage) {
					page = packagedDocuments.withAccountLayoutPage(packagedPage);
					page = packagedDocuments.withPackagedPagesCatalog(page);

					return applyPageDecorators(path, page);
				}
			}
		}

		try {
			page = await basePhotonPageService.resolvePage(...args);
		} catch (error) {
			if (!isPageResolverNotFoundError(error)) {
				throw error;
			}

			const packagedPage = await packagedDocuments.resolvePackagedDocumentPage(
				path,
				options,
				resolveShellPage,
			);

			if (!packagedPage) {
				throw error;
			}

			page = packagedPage;
		}

		page = packagedDocuments.withAccountLayoutPage(page);
		page = packagedDocuments.withPackagedPagesCatalog(page);

		return applyPageDecorators(path, page);
	}

	return {
		...basePhotonPageService,
		resolvePage: resolvePhotonPage,
		async search(...args: Parameters<BasePhotonPageService["search"]>) {
			const [query, limit = 8, options] = args;
			const [baseResults, ...extensionResults] = await Promise.all([
				basePhotonPageService.search(query, limit, options),
				...searchProviders.map((provider) => provider(query, limit, options)),
			]);
			const results = extensionResults.flatMap((items) => items);

			return {
				...baseResults,
				results: [...results, ...baseResults.results].slice(0, limit),
			};
		},
	};
};
