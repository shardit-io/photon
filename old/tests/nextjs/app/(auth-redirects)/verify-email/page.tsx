import {
	generateRootAuthRouteMetadata,
	type RootAuthRouteProps,
	renderRootAuthRoute,
} from "../auth-redirect";

export const generateMetadata = () =>
	generateRootAuthRouteMetadata("verify-email");

export default function RootVerifyEmailPage({
	searchParams,
}: RootAuthRouteProps) {
	return renderRootAuthRoute({ route: "verify-email", searchParams });
}
