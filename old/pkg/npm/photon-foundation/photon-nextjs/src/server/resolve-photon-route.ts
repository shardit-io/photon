import type { PhotonResolvedPage } from "@init/photon/server";
import type { PhotonPageService } from "../api/photon.service";
import type { PhotonWorkspaceSelection } from "../api/photon-workspace.models";
import { createPhotonFallbackResolvedPage } from "../helpers/default-profile-tree";

export type PhotonRouteResolution = {
	requestedPath: string;
	resolvedPath: string;
	resolvedPage: null | PhotonResolvedPage;
};

export const resolvePhotonCurrentPath = (segments?: string[]) => {
	if (!segments || segments.length === 0) {
		return "/";
	}

	return `/${segments.join("/")}`;
};

export const createPhotonRouteResolver =
	(pageService: PhotonPageService) =>
	async (
		path: string,
		locale?: string,
		workspace?: Partial<PhotonWorkspaceSelection> | null,
		releaseId?: string | null,
	): Promise<PhotonRouteResolution> => {
		const tryResolve = async (
			targetPath: string,
		): Promise<null | PhotonResolvedPage> => {
			try {
				const resolved = await pageService.resolvePage(targetPath, {
					locale,
					workspace,
					releaseId,
				});

				return {
					...resolved,
					workspace: resolved.workspace ?? undefined,
					capabilities: resolved.capabilities ?? undefined,
				};
			} catch {
				return null;
			}
		};

		const directResolution = await tryResolve(path);

		if (directResolution !== null) {
			return {
				requestedPath: path,
				resolvedPath: path,
				resolvedPage: directResolution,
			};
		}

		if (workspace?.profileId && path !== "/") {
			const rootResolution = await tryResolve("/");

			if (rootResolution !== null) {
				return {
					requestedPath: path,
					resolvedPath:
						rootResolution.page.navigationRoute ??
						rootResolution.page.route ??
						"/",
					resolvedPage: rootResolution,
				};
			}
		}

		if (path !== "/" || workspace?.profileId) {
			return {
				requestedPath: path,
				resolvedPath: path,
				resolvedPage: null,
			};
		}

		try {
			return {
				requestedPath: path,
				resolvedPath: path,
				resolvedPage: createPhotonFallbackResolvedPage(
					await pageService
						.listPages({ locale, workspace })
						.then((response) => response.pages)
						.catch(() => []),
					locale,
				),
			};
		} catch {
			return {
				requestedPath: path,
				resolvedPath: path,
				resolvedPage: null,
			};
		}
	};
