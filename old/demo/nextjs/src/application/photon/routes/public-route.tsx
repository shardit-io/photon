import { PhotonPublicPage } from "@/src/application/photon/pages/photon-public-page";
import { photonServerApp } from "@/src/application/photon/runtime/server-app";

// The PHP profile catalog is primed at module init by
// `@/src/application/photon/runtime/catalog` (transitively imported via
// server-app); the server-side photonApp's createProfileTree threads it
// into starter-profile creation, so this route file stays free of the
// catalog wiring concern.
const photonPublicRoute = photonServerApp.createPublicRoute({
	renderPage: (props) => (
		<PhotonPublicPage {...(props as Parameters<typeof PhotonPublicPage>[0])} />
	),
});

export const generatePublicPhotonRouteMetadata =
	photonPublicRoute.generateMetadata;
export const renderPublicPhotonRoute = photonPublicRoute.render;
