import "server-only";

import {
	loadPhotonProfileCatalog,
	photonBaseProfileCatalogFallback,
} from "@init/photon-base-kit";
import type { PhotonProfileCatalog } from "@init/photon/sdk";
import { getBackendOriginUrl } from "@/src/application/api/backend-api";

const backendUrl = getBackendOriginUrl() ?? "";

export const photonProfileCatalog: PhotonProfileCatalog = backendUrl
	? await loadPhotonProfileCatalog({ backendUrl })
	: photonBaseProfileCatalogFallback;

export const getPhotonProfileCatalog = (): PhotonProfileCatalog =>
	photonProfileCatalog;
