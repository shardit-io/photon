"use client";

import {
	type AuthFlowCompletionOptions,
	type AuthState,
	createAuthRuntime,
	createAuthRuntimeHooks,
	createNextAuthUseCases,
	type User,
	type UserRole,
} from "@init/auth";
import {
	AuthForgotPasswordForm,
	AuthLoginForm,
	AuthNoticePage,
	AuthRegisterForm,
	AuthResetPasswordForm,
	AuthDialog as AuthUiDialog,
} from "@init/auth-ui";
import { usePathname, useRouter } from "next/navigation";
import { api, getApiUrl } from "@/src/application/api/backend-api";

const authUseCases = createNextAuthUseCases({
	api,
	getApiUrl,
});

const authRuntime = createAuthRuntime<AuthState, User, UserRole>();

export const AuthProvider = authRuntime.AuthProvider;
export const useAuthContext = authRuntime.useAuthContext;
export const authRuntimeHooks = createAuthRuntimeHooks<
	AuthState,
	User,
	UserRole
>({
	...authUseCases,
	useNavigation: () => {
		const router = useRouter();
		const pathname = usePathname();

		return {
			pathname,
			push: router.push,
			refresh: router.refresh,
		};
	},
});

const useAuthUiRuntime = () => {
	const auth = useAuthContext();
	const completeAuthFlow = authRuntimeHooks.useAuthFlowCompletion();

	return {
		...auth,
		completeAuthFlow,
	};
};

export const AuthDialog = (
	props: AuthFlowCompletionOptions & {
		open: boolean;
		onOpenChange: (open: boolean) => void;
		defaultMode?: "login" | "register";
		title?: string;
		description?: string;
	},
) => <AuthUiDialog {...props} auth={useAuthUiRuntime()} />;

export const LoginPage = ({ redirectTo }: { redirectTo?: string | null }) => (
	<AuthLoginForm auth={useAuthUiRuntime()} redirectTo={redirectTo} />
);

export const RegisterPage = ({
	redirectTo,
}: {
	redirectTo?: string | null;
}) => <AuthRegisterForm auth={useAuthUiRuntime()} redirectTo={redirectTo} />;

export const ForgotPasswordPage = ({
	redirectTo,
}: {
	redirectTo?: string | null;
}) => (
	<AuthForgotPasswordForm auth={useAuthUiRuntime()} redirectTo={redirectTo} />
);

export const ResetPasswordPage = ({
	redirectTo,
	token,
	email,
}: {
	redirectTo?: string | null;
	token?: string | null;
	email?: string | null;
}) => (
	<AuthResetPasswordForm
		auth={useAuthUiRuntime()}
		redirectTo={redirectTo}
		token={token}
		email={email}
	/>
);

export const VerifyEmailPage = () => (
	<AuthNoticePage
		title="Verify your email"
		description="Email verification is handled by the packaged auth backend. Continue to sign in when your email is verified."
		actionHref="/login"
		actionLabel="Open sign in"
	/>
);
