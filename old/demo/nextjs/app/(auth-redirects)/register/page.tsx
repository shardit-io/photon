import {
	generateRootAuthRouteMetadata,
	type RootAuthRouteProps,
	renderRootAuthRoute,
} from "../auth-redirect";

export const generateMetadata = () => generateRootAuthRouteMetadata("register");

export default function RootRegisterPage({ searchParams }: RootAuthRouteProps) {
	return renderRootAuthRoute({ route: "register", searchParams });
}
