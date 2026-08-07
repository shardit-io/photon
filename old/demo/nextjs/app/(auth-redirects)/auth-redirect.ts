import type { AuthRoute } from "@/src/application/auth/server";
import {
	generatePublicPhotonRouteMetadata,
	renderPublicPhotonRoute,
} from "@/src/application/photon/routes/public-route";

type RootAuthRouteProps = {
	searchParams: Promise<Record<string, string | string[] | undefined>>;
};

export const generateRootAuthRouteMetadata = (route: AuthRoute) =>
	generatePublicPhotonRouteMetadata({
		params: Promise.resolve({ locale: "", path: [route] }),
		searchParams: Promise.resolve({}),
	});

export const renderRootAuthRoute = async ({
	route,
	searchParams,
}: {
	route: AuthRoute;
} & RootAuthRouteProps) => {
	return renderPublicPhotonRoute({
		params: Promise.resolve({ locale: "", path: [route] }),
		searchParams,
	});
};

export type { RootAuthRouteProps };
