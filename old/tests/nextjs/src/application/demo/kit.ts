import {
	createPhotonKit,
	type PhotonInstallableKit,
	type PhotonModule,
} from "@init/photon";
import { photonDocumentVersionedStateModule } from "@init/photon-nextjs/versioned-state";
import { projectStoryCalloutDefinition } from "./blocks/project-story-callout";

export const projectDemoPhotonModule: PhotonModule = {
	module: "project-demo",
	label: "Project Demo Kit",
	version: "0.1.0",
	blocks: [projectStoryCalloutDefinition],
};

export const projectDemoPhotonKit: PhotonInstallableKit =
	createPhotonKit({
		key: "project-demo-kit",
		label: "Project Demo Kit",
		modules: [projectDemoPhotonModule],
		versionedState: [photonDocumentVersionedStateModule],
	});
