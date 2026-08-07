import { createCommercePhotonServerModule } from "@init/commerce-photon/nextjs";
import { createPhotonStarterProfileTree } from "@init/photon-nextjs";
import { createPhotonServerApp } from "@init/photon-nextjs/server";
import {
	type AuthRoute,
	authRouteTitles,
	getAuthProviderData,
	renderAuthRoutePage,
	resolveAuthRoute,
} from "@/src/application/auth/server";
import { setPhotonRequestLocale } from "@/src/application/api/backend-api";
import { photonApp as basePhotonApp } from "@/src/application/photon/runtime/app";
import { photonProfileCatalog } from "@/src/application/photon/runtime/catalog";

type ProfileTreeArgs = Parameters<typeof createPhotonStarterProfileTree>;
const photonApp = {
	...basePhotonApp,
	createProfileTree: (locale: ProfileTreeArgs[0], source: ProfileTreeArgs[1]) => {
		const resolver = basePhotonApp.config.profileTreeResolvers.find((entry) =>
			entry.match(source),
		);
		const built = resolver
			? resolver.createTree(locale, source)
			: createPhotonStarterProfileTree(locale, source, {
					catalog: photonProfileCatalog,
				});
		return basePhotonApp.packagedDocuments.withPackagedDocumentPages(built);
	},
};

type AuthProviderData = Awaited<ReturnType<typeof getAuthProviderData>>;

const toAdminInitialAuthState = (authState: AuthProviderData | null | undefined) =>
	authState?.user
		? {
				user: authState.user,
				token: null,
			}
		: null;

const toPublicInitialAuthState = (
	authState: AuthProviderData | null | undefined,
) =>
	authState?.user
		? {
				user: authState.user,
			}
		: null;

export const photonServerApp = createPhotonServerApp(photonApp, {
	locale: {
		setRequestLocale: setPhotonRequestLocale,
	},
	auth: {
		resolveSession: getAuthProviderData,
		demoAccessAllowed: process.env.NEXT_PUBLIC_PHOTON_DEMO_ACCESS === "true",
		toAdminInitialAuthState: (authState) =>
			toAdminInitialAuthState(authState as AuthProviderData | null | undefined),
		toPublicInitialAuthState: (authState) =>
			toPublicInitialAuthState(authState as AuthProviderData | null | undefined),
		publicRoutes: {
			resolve: resolveAuthRoute,
			render: (route, searchParams) =>
				renderAuthRoutePage(route as AuthRoute, searchParams),
			getTitle: (route) => authRouteTitles[route as AuthRoute],
		},
	},
	modules: [createCommercePhotonServerModule()],
});
