import { PhotonPublicPage } from "@/src/application/photon/pages/photon-public-page";
import { photonServerApp } from "@/src/application/photon/runtime/server-app";

const photonPublicRoute = photonServerApp.createPublicRoute({
	renderPage: (props) => (
		<PhotonPublicPage {...(props as Parameters<typeof PhotonPublicPage>[0])} />
	),
});

export const generatePublicPhotonRouteMetadata =
	photonPublicRoute.generateMetadata;
export const renderPublicPhotonRoute = photonPublicRoute.render;
