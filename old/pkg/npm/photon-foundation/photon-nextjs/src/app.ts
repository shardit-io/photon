import { createPhotonStarterProfileTree } from "./helpers/default-profile-tree";
import {
	createPackagedPhotonDocuments,
	type PhotonPackagedDocuments,
} from "./server/packaged-documents";
import type {
	PhotonSdkProfileSources,
	PhotonSdkStarterProfileTreeFactory,
} from "./sdk-types";
import {
	resolvePhotonAppConfig,
	type PhotonAppConfig,
	type ResolvedPhotonAppConfig,
} from "./app-config";

export type PhotonApp = {
	config: ResolvedPhotonAppConfig;
	packagedDocuments: PhotonPackagedDocuments;
	profileSources?: PhotonSdkProfileSources;
	createProfileTree?: PhotonSdkStarterProfileTreeFactory;
};

const resolvePhotonProfileTreeFactory = (
	config: ResolvedPhotonAppConfig,
	packagedDocuments: PhotonPackagedDocuments,
) => {
	const profileTreeResolvers = config.profileTreeResolvers;
	const defaultCreateProfileTree =
		config.createProfileTree ?? createPhotonStarterProfileTree;

	if (
		profileTreeResolvers.length === 0 &&
		config.createProfileTree === undefined &&
		Object.keys(packagedDocuments.documents).length === 0
	) {
		return undefined;
	}

	return (locale: string, source: Parameters<
		PhotonSdkStarterProfileTreeFactory
	>[1]) => {
		const resolvedProfileTreeFactory =
			profileTreeResolvers.find((resolver) => resolver.match(source))
				?.createTree ?? defaultCreateProfileTree;

		return packagedDocuments.withPackagedDocumentPages(
			resolvedProfileTreeFactory(locale, source),
		);
	};
};

export const createPhotonApp = (config: PhotonAppConfig = {}): PhotonApp => {
	const resolvedConfig = resolvePhotonAppConfig(config);
	const packagedDocuments = createPackagedPhotonDocuments(
		resolvedConfig.packagedDocuments,
	);
	const createProfileTree = resolvePhotonProfileTreeFactory(
		resolvedConfig,
		packagedDocuments,
	);

	return {
		config: resolvedConfig,
		packagedDocuments,
		...(resolvedConfig.profileSources
			? { profileSources: resolvedConfig.profileSources }
			: {}),
		...(createProfileTree ? { createProfileTree } : {}),
	};
};
