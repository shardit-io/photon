import "server-only";

import type { PhotonProfileCatalog } from "@init/photon/sdk";
import {
	loadPhotonProfileCatalog,
	photonBaseProfileCatalogFallback,
} from "@init/photon-base-kit";
import { getBackendOriginUrl } from "@/src/application/api/backend-api";

/**
 * Server-only profile catalog primed once per process. The PHP backend
 * is the source-of-truth for profile templates, families, color schemes
 * and design presets; the loader degrades to
 * `photonBaseProfileCatalogFallback` when the network is unreachable
 * (logging via `console.warn`), so SSR never throws.
 *
 * Top-level await means the module's importers see a resolved catalog
 * and can pass it directly into the synchronous starter-profile factory
 * exposed by photon-nextjs.
 */
const backendUrl = getBackendOriginUrl() ?? "";

export const photonProfileCatalog: PhotonProfileCatalog = backendUrl
	? await loadPhotonProfileCatalog({ backendUrl })
	: photonBaseProfileCatalogFallback;

export const getPhotonProfileCatalog = (): PhotonProfileCatalog =>
	photonProfileCatalog;
