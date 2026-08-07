import type { Metadata } from "next";
import {
	type AuthRoute,
	authRouteTitles,
	renderAuthRoutePage,
} from "@/src/application/auth/server";

type RootAuthRouteProps = {
	searchParams: Promise<Record<string, string | string[] | undefined>>;
};

export const generateRootAuthRouteMetadata = (route: AuthRoute): Metadata => ({
	title: `${authRouteTitles[route]} | Photon`,
});

export const renderRootAuthRoute = async ({
	route,
	searchParams,
}: {
	route: AuthRoute;
} & RootAuthRouteProps) => {
	return renderAuthRoutePage(route, await searchParams);
};

export type { RootAuthRouteProps };
