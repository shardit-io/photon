"use client";

import { createContext, type ReactNode, useContext } from "react";
import type { PhotonDocumentBodySnapshot } from "../types";

/**
 * A1/P4-profile body PRODUCER bridge.
 *
 * The studio editor owns the LIVE canvas body (a Y.Doc) and the body-upload
 * channel; the versioned-state Document Bar ("Save draft" / Publish) is an
 * INJECTED subtab with no direct access to either. This context lets the editor
 * expose an on-demand body-snapshot producer DOWN to that subtab, so a server /
 * branch draft can carry the actual page body — not just metadata — using the
 * same upload channel the immediate save uses.
 *
 * The value is null when no studio (or no canvas) is mounted; the consumer then
 * simply omits the body snapshot (a metadata-only draft), so the bridge is
 * strictly additive.
 */
export type PhotonStudioDraftBodyContextValue = {
	getDraftBodySnapshot: () => Promise<PhotonDocumentBodySnapshot | undefined>;
};

const PhotonStudioDraftBodyContext =
	createContext<PhotonStudioDraftBodyContextValue | null>(null);

export const PhotonStudioDraftBodyProvider = ({
	value,
	children,
}: {
	value: PhotonStudioDraftBodyContextValue;
	children: ReactNode;
}) => (
	<PhotonStudioDraftBodyContext.Provider value={value}>
		{children}
	</PhotonStudioDraftBodyContext.Provider>
);

/**
 * The studio's live body-snapshot producer, or null when no studio/canvas is
 * mounted (the consumer omits the body snapshot in that case).
 */
export const usePhotonStudioDraftBody =
	(): PhotonStudioDraftBodyContextValue | null =>
		useContext(PhotonStudioDraftBodyContext);
