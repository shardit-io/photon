import {
	generateRootAuthRouteMetadata,
	type RootAuthRouteProps,
	renderRootAuthRoute,
} from "../auth-redirect";

export const generateMetadata = () => generateRootAuthRouteMetadata("login");

export default function RootLoginPage({ searchParams }: RootAuthRouteProps) {
	return renderRootAuthRoute({ route: "login", searchParams });
}
