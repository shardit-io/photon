import type { PhotonPageService } from "../api/photon.service";
import type { PhotonWorkspaceSelection } from "../api/photon-workspace.models";
import {
	createPhotonRouteResolver,
	resolvePhotonCurrentPath,
} from "./resolve-photon-route";

type ResolvePhotonRequestContextInput = {
	path?: string[];
	routeLocale: string;
	workspace?: Partial<PhotonWorkspaceSelection> | null;
	/** A2 preview lens — `?photonRelease=<id>` (backend-gated on manage-auth). */
	releaseId?: string | null;
};

export const createPhotonRequestContextResolver = (input: {
	pageService: PhotonPageService;
	setRequestLocale: (locale: string) => void;
}) => {
	const resolveRoute = createPhotonRouteResolver(input.pageService);

	return async ({
		path,
		routeLocale,
		workspace,
		releaseId,
	}: ResolvePhotonRequestContextInput) => {
		const currentPath = resolvePhotonCurrentPath(path);
		input.setRequestLocale(routeLocale);

		const resolution = await resolveRoute(
			currentPath,
			routeLocale,
			workspace,
			releaseId,
		);

		if (resolution.resolvedPage !== null) {
			return {
				routeLocale,
				contentLocale: routeLocale,
				currentPath,
				resolvedPath: resolution.resolvedPath,
				resolvedPage: resolution.resolvedPage,
			};
		}

		input.setRequestLocale(routeLocale);

		return {
			routeLocale,
			contentLocale: routeLocale,
			currentPath,
			resolvedPath: currentPath,
			resolvedPage: null,
		};
	};
};
