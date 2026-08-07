import {
	generateRootAuthRouteMetadata,
	type RootAuthRouteProps,
	renderRootAuthRoute,
} from "../auth-redirect";

export const generateMetadata = () =>
	generateRootAuthRouteMetadata("forgot-password");

export default function RootForgotPasswordPage({
	searchParams,
}: RootAuthRouteProps) {
	return renderRootAuthRoute({ route: "forgot-password", searchParams });
}
