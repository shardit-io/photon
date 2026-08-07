import { createAuthPhotonAppModule } from "@init/auth-photon/app";
import { createCommercePhotonAppModule } from "@init/commerce-photon/app";
import { createPublicationPhotonAppModule } from "@init/publication-photon/app";
import {
	createPhotonApp,
	createPhotonAppModule,
	createPhotonSourceIdProfileTreeResolver,
} from "@init/photon-nextjs";
import {
	createLaravelPhotonVersionedStateTransport,
	createPhotonVersionedStateStudioModule,
} from "@init/photon-nextjs/versioned-state";
import { api, getBackendOriginUrl } from "@/src/application/api/backend-api";
import {
	PROJECT_DEMO_PRESET_ID,
	PROJECT_DEMO_TEMPLATE_ID,
	projectDemoDesignTemplates,
	projectDemoProfileStarterPresets,
} from "@/src/application/demo/catalog";
import { createProjectDemoStarterProfileTree } from "@/src/application/demo/profile-tree";
import { routing } from "@/src/i18n/routing";
import enMessages from "@/src/messages/en.json";
import ruMessages from "@/src/messages/ru.json";

const projectDemoPhotonModule = createPhotonAppModule({
	profileSources: {
		presets: projectDemoProfileStarterPresets,
		templates: projectDemoDesignTemplates,
	},
	profileTreeResolvers: [
		createPhotonSourceIdProfileTreeResolver(
			[PROJECT_DEMO_PRESET_ID, PROJECT_DEMO_TEMPLATE_ID],
			createProjectDemoStarterProfileTree,
		),
	],
});

export const photonApp = createPhotonApp({
	api: {
		apiOrigin: getBackendOriginUrl(),
	},
	services: {
		http: api,
		versionedState: createLaravelPhotonVersionedStateTransport(api),
	},
	i18n: {
		routeLocales: routing.locales,
		defaultRouteLocale: routing.defaultLocale,
		interfaceLocales: [
			{ code: "en", label: "EN" },
			{ code: "ru", label: "RU" },
		],
		defaultInterfaceLocale: routing.defaultLocale === "ru" ? "ru" : "en",
		messages: {
			en: enMessages,
			ru: ruMessages,
		},
	},
	modules: [
		createAuthPhotonAppModule(),
		createCommercePhotonAppModule(),
		createPhotonVersionedStateStudioModule(),
		createPublicationPhotonAppModule(),
		projectDemoPhotonModule,
	],
});
