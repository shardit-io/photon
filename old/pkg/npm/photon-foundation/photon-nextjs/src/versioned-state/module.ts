import {
	createPhotonAppModule,
	type PhotonAppModule,
} from "../app-config";
import { photonDocumentVersionedStateModule } from "./document-module";
import type { PhotonVersionedStateStudioModuleOptions } from "./types";

export const createPhotonVersionedStateStudioModule = (
	options: PhotonVersionedStateStudioModuleOptions = {},
): PhotonAppModule =>
	createPhotonAppModule({
		name: "photon-versioned-state-studio",
		services: {
			http: "inherit",
			[options.serviceKey ?? "versionedState"]: "inherit",
		},
		versionedState: [
			photonDocumentVersionedStateModule,
			...(options.modules ?? []),
		],
	});
