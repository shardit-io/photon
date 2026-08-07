import { createCommercePhotonServerModule } from "@init/commerce-photon/nextjs";
import { createPhotonStarterProfileTree } from "@init/photon-nextjs";
import { createPhotonServerApp } from "@init/photon-nextjs/server";
import { setPhotonRequestLocale } from "@/src/application/api/backend-api";
import { getAuthProviderData } from "@/src/application/auth/server";
import { photonApp as basePhotonApp } from "@/src/application/photon/runtime/app";
import { photonProfileCatalog } from "@/src/application/photon/runtime/catalog";

/**
 * Server-side photon app: replaces the base app's createProfileTree with a
 * closure that threads the live PHP profile catalog into every starter
 * profile creation, so newly-created profiles inherit slug/name/family/
 * color-scheme/design-preset metadata from the backend rather than from
 * in-package marketing-demo fixtures.
 *
 * The resolver chain (project-demo template, etc.) still wins for matched
 * sources; the catalog-aware factory is only the default fallback.
 */
type ProfileTreeArgs = Parameters<typeof createPhotonStarterProfileTree>;
const photonApp = {
	...basePhotonApp,
	createProfileTree: (
		locale: ProfileTreeArgs[0],
		source: ProfileTreeArgs[1],
	) => {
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

const toAdminInitialAuthState = (
	authState: AuthProviderData | null | undefined,
) =>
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
			toPublicInitialAuthState(
				authState as AuthProviderData | null | undefined,
			),
	},
	modules: [createCommercePhotonServerModule()],
});
