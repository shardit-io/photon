import {
	applyPhotonSiteDesignPreset,
	type PhotonResolvedSiteDesignSettings,
} from "@init/photon/server";

export const PROJECT_DEMO_BLOCK_VARIANT_KEY =
	"project-demo/project-story-callout";

export const createProjectDemoSiteDesign =
	(): PhotonResolvedSiteDesignSettings => {
		const initLandingDesign = applyPhotonSiteDesignPreset({}, "init-landing");

		return {
			...initLandingDesign,
			componentVariants: {
				...initLandingDesign.componentVariants,
				"project-story-callout": "peach",
				[PROJECT_DEMO_BLOCK_VARIANT_KEY]: "peach",
			},
		};
	};
