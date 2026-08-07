import type {
	PhotonBlock,
	PhotonDocument,
	PhotonDocumentsMap,
	PhotonPageCatalogItem,
	PhotonPageRuntimeData,
	PhotonPageSettings,
	PhotonResources,
	PhotonSite,
} from "@init/photon";
import { matchRoutePattern } from "@init/photon";
import {
	createPhotonNotFoundDocument,
	PHOTON_NOT_FOUND_DOCUMENT_KEY,
	PHOTON_NOT_FOUND_ROUTE,
} from "./not-found-document";

export type PackagedRuntimeDocumentsInput = PhotonDocumentsMap;

export type PhotonPackagedDocumentsConfig = {
	documents?: PhotonDocumentsMap;
	accountDocument?: PhotonDocument | null;
};

type PhotonStarterProfileTree = {
	pages?: Record<string, ReturnType<typeof createPackagedPageEntry>>;
};

type PackagedDocumentPageShape = {
	page: PhotonPageCatalogItem;
	document: PhotonDocument;
	resources: PhotonResources;
	pageSettings: PhotonPageSettings;
	runtimeData: PhotonPageRuntimeData;
	site: PhotonSite;
	pages: PhotonPageCatalogItem[];
	workspace: unknown;
	capabilities: unknown;
	revision: unknown;
	integrations: unknown;
};

const defaultPackagedRuntimeDocuments: PhotonDocumentsMap = {};

const clonePhotonValue = <T>(value: T): T =>
	JSON.parse(JSON.stringify(value)) as T;

export const normalizePackageDocumentRoute = (route: string) => {
	const trimmed = route.trim();

	if (trimmed === "") {
		return "/";
	}

	return trimmed.startsWith("/") ? trimmed : `/${trimmed}`;
};

const isAccountRuntimePath = (path: string) => {
	const normalizedPath = normalizePackageDocumentRoute(path);

	return (
		normalizedPath === "/account" || normalizedPath.startsWith("/account/")
	);
};

const hasAccountShellBlock = (document: PhotonDocument) =>
	(document.blocks ?? []).some(
		(block) =>
			block.module === "auth-photon" &&
			block.type === "auth-account-shell",
	);

const createAccountShellWrapperBlock = (
	accountDocument: PhotonDocument | null,
	document: PhotonDocument,
): PhotonBlock => {
	const accountShell = clonePhotonValue(
		accountDocument?.blocks?.[0] ?? {
			id: "auth-account-shell",
			module: "auth-photon",
			type: "auth-account-shell",
			props: {},
		},
	) as PhotonBlock;
	const existingAreas = accountShell.areas ?? [];
	const contentArea = existingAreas.find((area) => area.id === "content") ??
		existingAreas[0] ?? {
			id: "content",
			label: "Account content",
			blocks: [],
		};

	return {
		...accountShell,
		id: `${document.id}-account-shell`,
		areas: [
			{
				...contentArea,
				id: "content",
				blocks: clonePhotonValue(document.blocks ?? []),
			},
		],
	};
};

const createPackagedPageCatalogItem = (
	key: string,
	document: PhotonDocument,
): PhotonPageCatalogItem => ({
	key,
	name: document.name,
	description: null,
	group: "Package pages",
	kind: "page",
	route: document.route,
	routePattern: document.route,
	navigationRoute: document.route,
	canOpen: true,
	canDuplicate: false,
	isDynamic: false,
});

const createPackagedPageEntry = (document: PhotonDocument) => ({
	document: clonePhotonValue(document),
	settings: {
		page: {
			name: document.name,
			path: document.route,
		},
		template: {},
		record: {},
	},
	resources: {},
	seo: {
		page: {
			title: document.name,
		},
		template: {},
		record: {},
	},
});

export const createPackagedPhotonDocuments = ({
	documents,
	accountDocument,
}: PhotonPackagedDocumentsConfig = {}) => {
	const providedDocuments = documents ?? defaultPackagedRuntimeDocuments;
	// Auto-inject a default "Page not found" document if the host app
	// didn't provide one. This makes /__not_found resolvable for every
	// Photon-nextjs app and surfaces the 404 page in the admin page
	// browser. Apps can override by setting their own `notFound`
	// document in `packagedDocuments.documents`.
	const packagedRuntimeDocuments: PhotonDocumentsMap =
		providedDocuments[PHOTON_NOT_FOUND_DOCUMENT_KEY]
			? providedDocuments
			: {
					...providedDocuments,
					[PHOTON_NOT_FOUND_DOCUMENT_KEY]: createPhotonNotFoundDocument(),
				};
	const resolvedAccountDocument =
		accountDocument ?? packagedRuntimeDocuments.account ?? null;

	const findDocumentForPath = (path: string) => {
		const normalizedPath = normalizePackageDocumentRoute(path);

		const exactMatch = Object.entries(packagedRuntimeDocuments).find(
			([, document]) => {
				const route = normalizePackageDocumentRoute(document.route);

				return (
					route === normalizedPath &&
					route !== "/" &&
					!route.startsWith("/_site/")
				);
			},
		);

		if (exactMatch) {
			return exactMatch;
		}

		return Object.entries(packagedRuntimeDocuments).find(([, document]) => {
			const patterns = document.routePatterns;
			if (!patterns || patterns.length === 0) {
				return false;
			}
			return patterns.some(
				(pattern) => matchRoutePattern(pattern, normalizedPath) !== null,
			);
		});
	};

	const withAccountLayoutDocument = (document: PhotonDocument): PhotonDocument => {
		if (
			!isAccountRuntimePath(document.route) ||
			hasAccountShellBlock(document)
		) {
			return document;
		}

		return {
			...document,
			blocks: [
				createAccountShellWrapperBlock(resolvedAccountDocument, document),
			],
		};
	};

	const withAccountLayoutPage = <T extends { document: PhotonDocument }>(
		page: T,
	): T => ({
		...page,
		document: withAccountLayoutDocument(page.document),
	});

	const withPackagedDocumentPages = <TTree extends PhotonStarterProfileTree>(
		tree: TTree,
	): TTree => {
		const pages = { ...(tree.pages ?? {}) } as Record<
			string,
			ReturnType<typeof createPackagedPageEntry>
		>;
		const existingRoutes = new Set(
			Object.values(pages).flatMap((entry) =>
				typeof entry?.document?.route === "string"
					? [normalizePackageDocumentRoute(entry.document.route)]
					: [],
			),
		);

		for (const [key, document] of Object.entries(packagedRuntimeDocuments)) {
			const route = normalizePackageDocumentRoute(document.route);

			if (
				route === "/" ||
				route.startsWith("/_site/") ||
				route.startsWith("/template/") ||
				existingRoutes.has(route)
			) {
				continue;
			}

			pages[`package_${key}`] = createPackagedPageEntry(
				withAccountLayoutDocument(clonePhotonValue(document)),
			);
			existingRoutes.add(route);
		}

		return {
			...tree,
			pages,
		};
	};

	const withPackagedPagesCatalog = <
		TPage extends { pages?: PhotonPageCatalogItem[] | null },
	>(
		page: TPage,
	): TPage => {
		const existingPages = page.pages ?? [];
		const existingRoutes = new Set(
			existingPages.map((item) =>
				normalizePackageDocumentRoute(item.route ?? ""),
			),
		);
		const additions: PhotonPageCatalogItem[] = [];

		for (const [key, document] of Object.entries(packagedRuntimeDocuments)) {
			const route = normalizePackageDocumentRoute(document.route);

			if (
				route === "/" ||
				route.startsWith("/_site/") ||
				route.startsWith("/template/") ||
				existingRoutes.has(route)
			) {
				continue;
			}

			additions.push(
				createPackagedPageCatalogItem(`package:${key}`, document),
			);
			existingRoutes.add(route);
		}

		if (additions.length === 0) {
			return page;
		}

		return {
			...page,
			pages: [...existingPages, ...additions],
		};
	};

	const resolvePackagedDocumentPage = async <
		TOptions,
		TResolvedPage extends PackagedDocumentPageShape,
	>(
		path: string,
		options: TOptions | undefined,
		resolveShellPage: (
			path: string,
			options: TOptions | undefined,
		) => Promise<TResolvedPage>,
	): Promise<TResolvedPage | null> => {
		const packagedDocument = findDocumentForPath(path);

		if (!packagedDocument) {
			return null;
		}

		const [documentKey, document] = packagedDocument;
		const clonedDocument = withAccountLayoutDocument(
			clonePhotonValue(document),
		);
		const packagedPage = createPackagedPageCatalogItem(
			`package:${documentKey}`,
			clonedDocument,
		);
		const shellPage = await resolveShellPage("/", options);
		const pages = shellPage.pages ?? [];
		const pageExists = pages.some(
			(page) => normalizePackageDocumentRoute(page.route) === packagedPage.route,
		);

		const resolvedPage: PackagedDocumentPageShape = {
			page: packagedPage,
			document: clonedDocument,
			resources: shellPage.resources,
			pageSettings: {
				page: {
					name: clonedDocument.name,
					path: clonedDocument.route,
				},
				template: {},
				record: {},
			},
			runtimeData: shellPage.runtimeData,
			site: shellPage.site,
			pages: pageExists ? pages : [...pages, packagedPage],
			workspace: shellPage.workspace,
			capabilities: shellPage.capabilities,
			revision: shellPage.revision,
			integrations: shellPage.integrations,
		};

		return resolvedPage as TResolvedPage;
	};

	return {
		documents: packagedRuntimeDocuments,
		accountDocument: resolvedAccountDocument,
		findDocumentForPath,
		withAccountLayoutDocument,
		withAccountLayoutPage,
		withPackagedDocumentPages,
		withPackagedPagesCatalog,
		resolvePackagedDocumentPage,
	};
};

export type PhotonPackagedDocuments = ReturnType<
	typeof createPackagedPhotonDocuments
>;

let defaultPackagedPhotonDocuments = createPackagedPhotonDocuments();

export const configurePackagedPhotonDocuments = (
	config: PhotonPackagedDocumentsConfig,
) => {
	defaultPackagedPhotonDocuments = createPackagedPhotonDocuments(config);
};

export const findPackagedDocumentForPath = (path: string) =>
	defaultPackagedPhotonDocuments.findDocumentForPath(path);

export const withAccountLayoutDocument = (document: PhotonDocument) =>
	defaultPackagedPhotonDocuments.withAccountLayoutDocument(document);

export const withAccountLayoutPage = <T extends { document: PhotonDocument }>(
	page: T,
) => defaultPackagedPhotonDocuments.withAccountLayoutPage(page);

export const withPackagedDocumentPages = <
	TTree extends PhotonStarterProfileTree,
>(
	tree: TTree,
) => defaultPackagedPhotonDocuments.withPackagedDocumentPages(tree);

export const resolvePackagedDocumentPage = async <
	TOptions,
	TResolvedPage extends PackagedDocumentPageShape,
>(
	path: string,
	options: TOptions | undefined,
	resolveShellPage: (
		path: string,
		options: TOptions | undefined,
	) => Promise<TResolvedPage>,
) =>
	defaultPackagedPhotonDocuments.resolvePackagedDocumentPage(
		path,
		options,
		resolveShellPage,
	);
