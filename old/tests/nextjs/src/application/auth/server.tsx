import { type AuthState, createNextAuthUseCases } from "@init/auth";
import {
	createAuthProviderDataResolver,
	resolveServerAuthRedirectTo,
} from "@init/auth/server";
import { headers } from "next/headers";
import { cache } from "react";
import { api, getApiUrl } from "@/src/application/api/backend-api";
import {
	ForgotPasswordPage,
	LoginPage,
	RegisterPage,
	ResetPasswordPage,
	VerifyEmailPage,
} from "./client";

type SearchParams = Record<string, string | string[] | undefined>;

const readCookieValue = (cookieHeader: null | string, name: string) => {
	if (!cookieHeader) {
		return null;
	}

	for (const segment of cookieHeader.split(";")) {
		const [rawKey, ...rawValueParts] = segment.trim().split("=");

		if (rawKey === name) {
			const rawValue = rawValueParts.join("=");

			return rawValue ? decodeURIComponent(rawValue) : "";
		}
	}

	return null;
};

const { authActionsUseCase } = createNextAuthUseCases({
	api,
	getApiUrl,
});

export const getAuthProviderData = cache(
	createAuthProviderDataResolver<AuthState>({
		resolveSession: async () => ({
			user: await authActionsUseCase.me(),
		}),
		resolveToken: async () =>
			readCookieValue((await headers()).get("cookie"), "token"),
	}),
);

export const authRouteTitles = {
	"forgot-password": "Forgot password",
	login: "Sign in",
	register: "Register",
	"reset-password": "Reset password",
	"verify-email": "Verify email",
} as const;

export type AuthRoute = keyof typeof authRouteTitles;

const readSearchParamValue = (value: string | string[] | undefined) =>
	Array.isArray(value) ? value[0] : value;

export const resolveAuthRoute = (path?: string[]): AuthRoute | null => {
	if (!path || path.length !== 1) {
		return null;
	}

	const [route] = path;

	return route in authRouteTitles ? (route as AuthRoute) : null;
};

export const readSanitizedAuthRedirectTo = (searchParams: SearchParams) =>
	resolveServerAuthRedirectTo(
		readSearchParamValue(searchParams.redirectTo),
		"/",
	);

export const renderAuthRoutePage = (
	authRoute: AuthRoute,
	searchParams: SearchParams,
) => {
	const redirectTo = readSanitizedAuthRedirectTo(searchParams);

	switch (authRoute) {
		case "forgot-password":
			return <ForgotPasswordPage redirectTo={redirectTo} />;
		case "login":
			return <LoginPage redirectTo={redirectTo} />;
		case "register":
			return <RegisterPage redirectTo={redirectTo} />;
		case "reset-password":
			return (
				<ResetPasswordPage
					redirectTo={redirectTo}
					token={readSearchParamValue(searchParams.token)}
					email={readSearchParamValue(searchParams.email)}
				/>
			);
		case "verify-email":
			return <VerifyEmailPage />;
	}
};
