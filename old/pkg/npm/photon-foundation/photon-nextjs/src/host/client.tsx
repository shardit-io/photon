"use client";

import { PhotonHostPage as PhotonHostPageContent } from "./page";
import type {
	PhotonHostPageProps,
	PhotonHostWorkspaceDashboard,
} from "./types";

export const PhotonHostPage = <
	I18nValue,
	WorkspaceDashboard extends
		PhotonHostWorkspaceDashboard = PhotonHostWorkspaceDashboard,
	WorkspacePanel = unknown,
	WorkspaceActions = unknown,
>(
	props: PhotonHostPageProps<
		I18nValue,
		WorkspaceDashboard,
		WorkspacePanel,
		WorkspaceActions
	>,
) => <PhotonHostPageContent {...props} />;

export type { PhotonHostPageProps };
