import {
	generateRootAuthRouteMetadata,
	type RootAuthRouteProps,
	renderRootAuthRoute,
} from "../auth-redirect";

export const generateMetadata = () =>
	generateRootAuthRouteMetadata("reset-password");

export default function RootResetPasswordPage({
	searchParams,
}: RootAuthRouteProps) {
	return renderRootAuthRoute({ route: "reset-password", searchParams });
}
