"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import {
	type AuthDialogBodyRenderProps,
	AuthDialogFrame,
	type AuthFlowCompletionOptions,
	type AuthRuntimeBaseState,
	type AuthRuntimeContextValue,
	getAuthActionErrorMessage,
} from "@init/auth";
import {
	Dialog,
	DialogContent,
	DialogDescription,
	DialogHeader,
	DialogTitle,
} from "@init/ui";
import clsx from "clsx";
import type React from "react";
import { useState } from "react";
import { FormProvider, useForm, useFormContext } from "react-hook-form";
import z from "zod";

export type AuthUiFormVariant = "page" | "dialog";

export type AuthUiRuntime<
	State extends AuthRuntimeBaseState<User>,
	User = unknown,
	Role = string,
> = AuthRuntimeContextValue<State, User, Role> & {
	completeAuthFlow: (
		options?: AuthFlowCompletionOptions<Role>,
	) => Promise<void>;
};

type AuthUiCommonProps<Role = string> = AuthFlowCompletionOptions<Role> & {
	className?: string;
	variant?: AuthUiFormVariant;
};

export type AuthDialogProps<
	State extends AuthRuntimeBaseState<User>,
	User = unknown,
	Role = string,
> = AuthFlowCompletionOptions<Role> & {
	auth: AuthUiRuntime<State, User, Role>;
	open: boolean;
	onOpenChange: (open: boolean) => void;
	defaultMode?: "login" | "register";
	title?: string;
	description?: string;
};

const loginSchema = z.object({
	email: z.email({ message: "Введите корректный адрес электронной почты" }),
	password: z.string().min(1, { message: "Пожалуйста, укажите пароль" }),
});

const registerSchema = z
	.object({
		name: z.string().min(1, { message: "Пожалуйста, укажите имя" }),
		email: z.email({ message: "Введите корректный адрес электронной почты" }),
		password: z
			.string()
			.min(8, { message: "Пароль должен содержать минимум 8 символов" }),
		password_confirmation: z.string(),
	})
	.refine((data) => data.password === data.password_confirmation, {
		message: "Пароли не совпадают",
		path: ["password_confirmation"],
	});

type LoginFormData = z.infer<typeof loginSchema>;
type RegisterFormData = z.infer<typeof registerSchema>;

const forgotPasswordSchema = z.object({
	email: z.email({ message: "Введите корректный адрес электронной почты" }),
});

const resetPasswordSchema = z
	.object({
		email: z.email({ message: "Введите корректный адрес электронной почты" }),
		token: z.string().min(1, { message: "Токен сброса обязателен" }),
		password: z
			.string()
			.min(8, { message: "Пароль должен содержать минимум 8 символов" }),
		password_confirmation: z.string(),
	})
	.refine((data) => data.password === data.password_confirmation, {
		message: "Пароли не совпадают",
		path: ["password_confirmation"],
	});

type ForgotPasswordFormData = z.infer<typeof forgotPasswordSchema>;
type ResetPasswordFormData = z.infer<typeof resetPasswordSchema>;

const GoogleIcon = ({ className }: { className?: string }) => (
	<svg viewBox="0 0 24 24" aria-hidden="true" className={className}>
		<path
			fill="#4285F4"
			d="M21.6 12.23c0-.78-.07-1.53-.2-2.23H12v4.26h5.38a4.6 4.6 0 0 1-2 3.02v2.5h3.24c1.9-1.75 2.98-4.33 2.98-7.55Z"
		/>
		<path
			fill="#34A853"
			d="M12 22c2.7 0 4.98-.9 6.64-2.42l-3.24-2.5c-.9.6-2.05.96-3.4.96-2.6 0-4.8-1.76-5.6-4.12H3.06v2.58A10 10 0 0 0 12 22Z"
		/>
		<path
			fill="#FBBC05"
			d="M6.4 13.92a6 6 0 0 1 0-3.84V7.5H3.06a10 10 0 0 0 0 9l3.34-2.58Z"
		/>
		<path
			fill="#EA4335"
			d="M12 5.96c1.47 0 2.8.5 3.84 1.5l2.88-2.88C16.98 2.96 14.7 2 12 2A10 10 0 0 0 3.06 7.5l3.34 2.58C7.2 7.72 9.4 5.96 12 5.96Z"
		/>
	</svg>
);

const Spinner = () => (
	<span className="inline-block h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" />
);

const inputClassName =
	"h-12 w-full rounded-[1rem] border border-white/14 bg-white/[0.05] px-4 text-sm text-white shadow-none outline-none placeholder:text-white/28 focus:border-cyan-300/28 focus:ring-[3px] focus:ring-cyan-300/12";

const errorClassName =
	"rounded-[1rem] border border-red-400/20 bg-red-400/8 px-4 py-3 text-sm text-red-100";

const FieldError = ({ message }: { message?: string }) =>
	message ? <p className="text-sm text-red-200">{message}</p> : null;

const buildSiblingAuthHref = (route: string, redirectTo?: string | null) => {
	const normalizedRoute = route.replace(/^\/+/, "");

	if (!redirectTo) {
		return normalizedRoute;
	}

	const params = new URLSearchParams({ redirectTo });

	return `${normalizedRoute}?${params.toString()}`;
};

const buildPasswordResetUrl = () => {
	const pathname = window.location.pathname.replace(
		/\/forgot-password\/?$/,
		"/reset-password",
	);

	return new URL(pathname, window.location.origin);
};

const buildCurrentAuthHref = (route: string, redirectTo?: string | null) => {
	const normalizedRoute = route.replace(/^\/+/, "");
	const pathname = window.location.pathname.replace(
		/\/[^/]*\/?$/,
		`/${normalizedRoute}`,
	);

	if (!redirectTo) {
		return pathname;
	}

	const params = new URLSearchParams({ redirectTo });

	return `${pathname}?${params.toString()}`;
};

const LoginInner = <State extends AuthRuntimeBaseState<User>, User, Role>({
	auth,
	variant = "page",
	redirectTo,
	fallbackRedirectTo,
	refreshOnSuccess,
	onSuccess,
	role,
	onSwitchToRegister,
}: AuthUiCommonProps<Role> & {
	auth: AuthUiRuntime<State, User, Role>;
	onSwitchToRegister?: () => void;
}) => {
	const {
		register,
		formState: { errors, isSubmitting },
		setError,
		clearErrors,
		handleSubmit,
	} = useFormContext<LoginFormData>();
	const isDialog = variant === "dialog";
	const dashboardRedirect =
		redirectTo === undefined ? "/dashboard" : redirectTo;

	const onSubmit = handleSubmit(async (data) => {
		clearErrors("root");

		try {
			await auth.login({
				...data,
				role: role ?? undefined,
			});
			await auth.completeAuthFlow({
				redirectTo: dashboardRedirect,
				refreshOnSuccess,
				onSuccess,
			});
		} catch (error) {
			setError("root", {
				message: getAuthActionErrorMessage(error, "login"),
			});
		}
	});

	return (
		<form
			onSubmit={onSubmit}
			className={clsx(
				"flex w-full flex-col gap-5",
				isDialog ? "px-6 py-5" : "mx-auto max-w-md px-4 py-12",
			)}
		>
			<div className="flex flex-col items-center gap-2 text-center">
				<h1 className="text-[1.95rem] font-semibold leading-none tracking-[-0.05em] text-white">
					Добро пожаловать
				</h1>
				<p className="max-w-[20rem] text-sm leading-6 text-white/54">
					Авторизуйтесь для доступа к вашему профилю
				</p>
			</div>

			<button
				type="button"
				onClick={() =>
					void auth.loginWithGoogle({
						redirectTo: dashboardRedirect,
						fallbackRedirectTo:
							fallbackRedirectTo === undefined
								? dashboardRedirect
								: fallbackRedirectTo,
						refreshOnSuccess,
						onSuccess,
						role: role ?? undefined,
					})
				}
				disabled={auth.isGoogleLoginRunning || isSubmitting}
				className="inline-flex h-11 cursor-pointer items-center justify-center gap-3 rounded-[1rem] border border-white/16 bg-white/[0.02] px-4 text-sm font-semibold text-white transition hover:bg-white/[0.05] disabled:cursor-not-allowed disabled:opacity-60"
			>
				<GoogleIcon className="h-4 w-4" />
				{auth.isGoogleLoginRunning ? (
					<>
						<Spinner />
						Подключаем Google...
					</>
				) : (
					"Продолжить с Google"
				)}
			</button>
			{auth.googleLoginError ? (
				<p className={errorClassName}>{auth.googleLoginError}</p>
			) : null}
			<div className="flex items-center gap-3 text-xs uppercase tracking-[0.18em] text-white/34">
				<span className="h-px flex-1 bg-white/12" />
				Или продолжите через
				<span className="h-px flex-1 bg-white/12" />
			</div>
			{errors.root?.message ? (
				<p className={errorClassName}>{errors.root.message}</p>
			) : null}
			<label className="grid gap-2 text-sm font-semibold text-white/88">
				Электронная почта
				<input
					type="email"
					placeholder="email@example.com"
					className={inputClassName}
					{...register("email")}
				/>
				<FieldError message={errors.email?.message} />
			</label>
			<label className="grid gap-2 text-sm font-semibold text-white/88">
				<span className="flex items-center justify-between gap-3">
					Пароль
					<a
						href={buildSiblingAuthHref("forgot-password", redirectTo)}
						className="text-xs font-normal text-white/62 decoration-white/24 hover:text-white hover:underline"
					>
						Забыли пароль?
					</a>
				</span>
				<input
					type="password"
					placeholder="Пароль"
					className={inputClassName}
					{...register("password")}
				/>
				<FieldError message={errors.password?.message} />
			</label>
			<button
				type="submit"
				disabled={isSubmitting}
				className="inline-flex h-11 cursor-pointer items-center justify-center gap-2 rounded-[1rem] bg-white/10 text-sm font-semibold text-white transition hover:bg-white/16 disabled:cursor-not-allowed disabled:opacity-60"
			>
				{isSubmitting ? (
					<>
						<Spinner />
						Сверяем данные...
					</>
				) : (
					"Войти"
				)}
			</button>
			<p className="px-2 text-center text-xs leading-5 text-white/42">
				Продолжая, вы принимаете <a href="#">Условия использования</a> и{" "}
				<a href="#">Политику конфиденциальности</a>.
			</p>
			<p className="px-2 text-center text-sm text-white/48">
				Ещё нет аккаунта?{" "}
				{onSwitchToRegister ? (
					<button
						type="button"
						onClick={onSwitchToRegister}
						className="cursor-pointer text-white/74 underline decoration-white/24 underline-offset-4 hover:text-white"
					>
						Создать
					</button>
				) : (
					<a href={buildSiblingAuthHref("register", redirectTo)}>Создать</a>
				)}
			</p>
		</form>
	);
};

export const AuthLoginForm = <
	State extends AuthRuntimeBaseState<User>,
	User,
	Role,
>({
	auth,
	...props
}: AuthUiCommonProps<Role> & {
	auth: AuthUiRuntime<State, User, Role>;
	onSwitchToRegister?: () => void;
}) => {
	const methods = useForm<LoginFormData>({
		resolver: zodResolver(loginSchema),
	});

	return (
		<FormProvider {...methods}>
			<LoginInner auth={auth} {...props} />
		</FormProvider>
	);
};

const RegisterInner = <State extends AuthRuntimeBaseState<User>, User, Role>({
	auth,
	variant = "page",
	redirectTo,
	fallbackRedirectTo,
	refreshOnSuccess,
	onSuccess,
	role,
	onSwitchToLogin,
}: AuthUiCommonProps<Role> & {
	auth: AuthUiRuntime<State, User, Role>;
	onSwitchToLogin?: () => void;
}) => {
	const {
		register,
		formState: { errors, isSubmitting },
		setError,
		clearErrors,
		handleSubmit,
	} = useFormContext<RegisterFormData>();
	const isDialog = variant === "dialog";
	const dashboardRedirect =
		redirectTo === undefined ? "/dashboard" : redirectTo;

	const onSubmit = handleSubmit(async (data) => {
		clearErrors("root");

		try {
			await auth.register({
				...data,
				role: role ?? undefined,
			});
			await auth.completeAuthFlow({
				redirectTo: dashboardRedirect,
				refreshOnSuccess,
				onSuccess,
			});
		} catch (error) {
			setError("root", {
				message: getAuthActionErrorMessage(error, "register"),
			});
		}
	});

	return (
		<form
			onSubmit={onSubmit}
			className={clsx(
				"flex w-full flex-col gap-5",
				isDialog ? "px-6 py-5" : "mx-auto max-w-md px-4 py-12",
			)}
		>
			<div className="flex flex-col items-center gap-2 text-center">
				<h1 className="text-[1.9rem] font-semibold leading-none tracking-[-0.05em] text-white">
					Создайте аккаунт
				</h1>
				<p className="max-w-[20rem] text-sm leading-6 text-white/54">
					Заполните форму, чтобы зарегистрироваться
				</p>
			</div>
			<button
				type="button"
				onClick={() =>
					void auth.loginWithGoogle({
						redirectTo: dashboardRedirect,
						fallbackRedirectTo:
							fallbackRedirectTo === undefined
								? dashboardRedirect
								: fallbackRedirectTo,
						refreshOnSuccess,
						onSuccess,
						role: role ?? undefined,
					})
				}
				disabled={auth.isGoogleLoginRunning || isSubmitting}
				className="inline-flex h-11 items-center justify-center gap-3 rounded-[1rem] border border-white/16 bg-white/[0.02] px-4 text-sm font-semibold text-white transition hover:bg-white/[0.05] disabled:cursor-not-allowed disabled:opacity-60"
			>
				<GoogleIcon className="h-4 w-4" />
				{auth.isGoogleLoginRunning ? (
					<>
						<Spinner />
						Подключаем Google...
					</>
				) : (
					"Продолжить с Google"
				)}
			</button>
			<div className="flex items-center gap-3 text-xs uppercase tracking-[0.18em] text-white/34">
				<span className="h-px flex-1 bg-white/12" />
				Или продолжите через
				<span className="h-px flex-1 bg-white/12" />
			</div>
			{errors.root?.message ? (
				<p className={errorClassName}>{errors.root.message}</p>
			) : null}
			<label className="grid gap-2 text-sm font-semibold text-white/88">
				Имя
				<input
					type="text"
					placeholder="Введите ваше имя"
					className={inputClassName}
					{...register("name")}
				/>
				<FieldError message={errors.name?.message} />
			</label>
			<label className="grid gap-2 text-sm font-semibold text-white/88">
				Электронная почта
				<input
					type="email"
					placeholder="email@example.com"
					className={inputClassName}
					{...register("email")}
				/>
				<FieldError message={errors.email?.message} />
			</label>
			<label className="grid gap-2 text-sm font-semibold text-white/88">
				Пароль
				<input
					type="password"
					placeholder="Пароль"
					className={inputClassName}
					{...register("password")}
				/>
				<FieldError message={errors.password?.message} />
			</label>
			<label className="grid gap-2 text-sm font-semibold text-white/88">
				Подтверждение пароля
				<input
					type="password"
					placeholder="Подтверждение пароля"
					className={inputClassName}
					{...register("password_confirmation")}
				/>
				<FieldError message={errors.password_confirmation?.message} />
			</label>
			<button
				type="submit"
				disabled={isSubmitting}
				className="inline-flex h-11 cursor-pointer items-center justify-center gap-2 rounded-[1rem] bg-white/10 text-sm font-semibold text-white transition hover:bg-white/16 disabled:cursor-not-allowed disabled:opacity-60"
			>
				{isSubmitting ? (
					<>
						<Spinner />
						Создаём вам аккаунт...
					</>
				) : (
					"Создать аккаунт"
				)}
			</button>
			<p className="px-2 text-center text-sm text-white/48">
				Уже есть аккаунт?{" "}
				{onSwitchToLogin ? (
					<button
						type="button"
						onClick={onSwitchToLogin}
						className="cursor-pointer text-white/74 underline decoration-white/24 underline-offset-4 hover:text-white"
					>
						Войти
					</button>
				) : (
					<a href={buildSiblingAuthHref("login", redirectTo)}>Войти</a>
				)}
			</p>
		</form>
	);
};

export const AuthRegisterForm = <
	State extends AuthRuntimeBaseState<User>,
	User,
	Role,
>({
	auth,
	...props
}: AuthUiCommonProps<Role> & {
	auth: AuthUiRuntime<State, User, Role>;
	onSwitchToLogin?: () => void;
}) => {
	const methods = useForm<RegisterFormData>({
		resolver: zodResolver(registerSchema),
	});

	return (
		<FormProvider {...methods}>
			<RegisterInner auth={auth} {...props} />
		</FormProvider>
	);
};

export const AuthForgotPasswordForm = <
	State extends AuthRuntimeBaseState<User>,
	User,
	Role,
>({
	auth,
	variant = "page",
	redirectTo,
}: AuthUiCommonProps<Role> & {
	auth: AuthUiRuntime<State, User, Role>;
}) => {
	const methods = useForm<ForgotPasswordFormData>({
		resolver: zodResolver(forgotPasswordSchema),
	});
	const {
		register,
		formState: { errors, isSubmitting },
		setError,
		clearErrors,
		handleSubmit,
	} = methods;
	const isDialog = variant === "dialog";
	const [sentTo, setSentTo] = useState<string | null>(null);
	const onSubmit = handleSubmit(async (data) => {
		clearErrors("root");

			try {
				const resetUrl = buildPasswordResetUrl();
				const response = await auth.requestPasswordReset({
					email: data.email,
					url: resetUrl.toString(),
				});
				const message =
					typeof response === "object" &&
					response !== null &&
					"message" in response &&
					typeof response.message === "string"
						? response.message
						: data.email;
				setSentTo(message);
			} catch (error) {
			setError("root", {
				message: getAuthActionErrorMessage(error, "password-reset"),
			});
		}
	});

	return (
		<FormProvider {...methods}>
			<form
				onSubmit={onSubmit}
				className={clsx(
					"flex w-full flex-col gap-5",
					isDialog ? "px-6 py-5" : "mx-auto max-w-md px-4 py-12",
				)}
			>
				<div className="flex flex-col items-center gap-2 text-center">
					<h1 className="text-[1.9rem] font-semibold leading-none tracking-[-0.05em] text-white">
						Восстановление пароля
					</h1>
					<p className="max-w-[20rem] text-sm leading-6 text-white/54">
						Укажите почту, и мы отправим ссылку для сброса пароля
					</p>
				</div>
				{sentTo ? (
					<p className="rounded-[1rem] border border-emerald-300/20 bg-emerald-300/8 px-4 py-3 text-sm text-emerald-100">
						{sentTo}
					</p>
				) : null}
				{errors.root?.message ? (
					<p className={errorClassName}>{errors.root.message}</p>
				) : null}
				<label className="grid gap-2 text-sm font-semibold text-white/88">
					Электронная почта
					<input
						type="email"
						placeholder="email@example.com"
						className={inputClassName}
						{...register("email")}
					/>
					<FieldError message={errors.email?.message} />
				</label>
				<button
					type="submit"
					disabled={isSubmitting}
					className="inline-flex h-11 cursor-pointer items-center justify-center gap-2 rounded-[1rem] bg-white/10 text-sm font-semibold text-white transition hover:bg-white/16 disabled:cursor-not-allowed disabled:opacity-60"
				>
					{isSubmitting ? (
						<>
							<Spinner />
							Отправляем...
						</>
					) : (
						"Отправить ссылку"
					)}
				</button>
				<a
					href={buildSiblingAuthHref("login", redirectTo)}
					className="text-center text-sm text-white/48 underline decoration-white/20 underline-offset-4 hover:text-white"
				>
					Войти
				</a>
			</form>
		</FormProvider>
	);
};

export const AuthResetPasswordForm = <
	State extends AuthRuntimeBaseState<User>,
	User,
	Role,
>({
	auth,
	variant = "page",
	redirectTo,
	refreshOnSuccess,
	onSuccess,
	token,
	email,
}: AuthUiCommonProps<Role> & {
	auth: AuthUiRuntime<State, User, Role>;
	token?: string | null;
	email?: string | null;
}) => {
	const methods = useForm<ResetPasswordFormData>({
		resolver: zodResolver(resetPasswordSchema),
		defaultValues: {
			email: email ?? "",
			token: token ?? "",
			password: "",
			password_confirmation: "",
		},
	});
	const {
		register,
		formState: { errors, isSubmitting },
		setError,
		clearErrors,
		handleSubmit,
	} = methods;
	const isDialog = variant === "dialog";
	const onSubmit = handleSubmit(async (data) => {
		clearErrors("root");

		try {
			await auth.restorePassword(data);
			await auth.completeAuthFlow({
				redirectTo: buildCurrentAuthHref("login", redirectTo),
				refreshOnSuccess,
				onSuccess,
			});
		} catch (error) {
			setError("root", {
				message: getAuthActionErrorMessage(error, "password-reset"),
			});
		}
	});

	return (
		<FormProvider {...methods}>
			<form
				onSubmit={onSubmit}
				className={clsx(
					"flex w-full flex-col gap-5",
					isDialog ? "px-6 py-5" : "mx-auto max-w-md px-4 py-12",
				)}
			>
				<div className="flex flex-col items-center gap-2 text-center">
					<h1 className="text-[1.9rem] font-semibold leading-none tracking-[-0.05em] text-white">
						Новый пароль
					</h1>
					<p className="max-w-[20rem] text-sm leading-6 text-white/54">
						Введите данные из письма и задайте новый пароль
					</p>
				</div>
				{errors.root?.message ? (
					<p className={errorClassName}>{errors.root.message}</p>
				) : null}
				<label className="grid gap-2 text-sm font-semibold text-white/88">
					Электронная почта
					<input
						type="email"
						placeholder="email@example.com"
						className={inputClassName}
						{...register("email")}
					/>
					<FieldError message={errors.email?.message} />
				</label>
				<label className="grid gap-2 text-sm font-semibold text-white/88">
					Токен
					<input
						type="text"
						placeholder="Токен из письма"
						className={inputClassName}
						{...register("token")}
					/>
					<FieldError message={errors.token?.message} />
				</label>
				<label className="grid gap-2 text-sm font-semibold text-white/88">
					Пароль
					<input
						type="password"
						placeholder="Пароль"
						className={inputClassName}
						{...register("password")}
					/>
					<FieldError message={errors.password?.message} />
				</label>
				<label className="grid gap-2 text-sm font-semibold text-white/88">
					Подтвердите пароль
					<input
						type="password"
						placeholder="Подтвердите пароль"
						className={inputClassName}
						{...register("password_confirmation")}
					/>
					<FieldError message={errors.password_confirmation?.message} />
				</label>
				<button
					type="submit"
					disabled={isSubmitting}
					className="inline-flex h-11 cursor-pointer items-center justify-center gap-2 rounded-[1rem] bg-white/10 text-sm font-semibold text-white transition hover:bg-white/16 disabled:cursor-not-allowed disabled:opacity-60"
				>
					{isSubmitting ? (
						<>
							<Spinner />
							Сохраняем...
						</>
					) : (
						"Сбросить пароль"
					)}
				</button>
			</form>
		</FormProvider>
	);
};

export const AuthNoticePage = ({
	title,
	description,
	actionHref = "/login",
	actionLabel = "Войти",
}: {
	title: string;
	description: string;
	actionHref?: string;
	actionLabel?: string;
}) => (
	<main className="min-h-screen bg-[#050914] px-4 py-16 text-white">
		<section className="mx-auto flex min-h-[calc(100vh-8rem)] max-w-md flex-col justify-center">
			<div className="rounded-[1.5rem] border border-white/12 bg-white/[0.04] p-8">
				<h1 className="text-3xl font-semibold tracking-[-0.04em]">{title}</h1>
				<p className="mt-4 text-sm leading-6 text-white/58">{description}</p>
				<a
					href={actionHref}
					className="mt-6 inline-flex h-11 items-center justify-center rounded-[1rem] bg-white/10 px-5 text-sm font-semibold text-white transition hover:bg-white/16"
				>
					{actionLabel}
				</a>
			</div>
		</section>
	</main>
);

export const AuthDialog = <
	State extends AuthRuntimeBaseState<User>,
	User,
	Role,
>({
	auth,
	open,
	onOpenChange,
	defaultMode = "login",
	title,
	description,
	redirectTo,
	fallbackRedirectTo,
	refreshOnSuccess,
	onSuccess,
	role,
}: AuthDialogProps<State, User, Role>) => (
	<AuthDialogFrame
		open={open}
		onOpenChange={onOpenChange}
		defaultMode={defaultMode}
		title={title}
		description={description}
		redirectTo={redirectTo}
		fallbackRedirectTo={fallbackRedirectTo}
		refreshOnSuccess={refreshOnSuccess}
		onSuccess={onSuccess}
		role={role}
		renderFrame={({
			open,
			onOpenChange,
			title,
			description,
			children,
		}: {
			open: boolean;
			onOpenChange: (open: boolean) => void;
			title?: string;
			description?: string;
			children: React.ReactNode;
		}) => (
			<Dialog open={open} onOpenChange={onOpenChange}>
				<DialogContent
					className="overflow-hidden rounded-[1.45rem] border-white/12 bg-[linear-gradient(180deg,rgba(8,16,30,0.98),rgba(4,10,20,0.99))] p-0 text-white shadow-[0_32px_120px_rgba(0,0,0,0.5)] backdrop-blur-2xl"
					style={{
						maxWidth: "440px",
						width: "min(440px, calc(100vw - 1.5rem))",
					}}
				>
					{title || description ? (
						<DialogHeader className="border-b border-white/12 px-6 pb-4 pt-5 text-left">
							{title ? (
								<DialogTitle className="text-[1.15rem] font-semibold tracking-[-0.03em] text-white">
									{title}
								</DialogTitle>
							) : null}
							{description ? (
								<DialogDescription className="max-w-[25rem] text-sm leading-6 text-white/56">
									{description}
								</DialogDescription>
							) : null}
						</DialogHeader>
					) : null}
					{children}
				</DialogContent>
			</Dialog>
		)}
		renderLogin={(props: AuthDialogBodyRenderProps<Role>) => (
			<AuthLoginForm
				auth={auth}
				variant="dialog"
				redirectTo={props.redirectTo}
				fallbackRedirectTo={props.fallbackRedirectTo}
				refreshOnSuccess={props.refreshOnSuccess}
				onSuccess={props.onSuccess}
				role={props.role}
				onSwitchToRegister={props.onSwitch}
			/>
		)}
		renderRegister={(props: AuthDialogBodyRenderProps<Role>) => (
			<AuthRegisterForm
				auth={auth}
				variant="dialog"
				redirectTo={props.redirectTo}
				fallbackRedirectTo={props.fallbackRedirectTo}
				refreshOnSuccess={props.refreshOnSuccess}
				onSuccess={props.onSuccess}
				role={props.role}
				onSwitchToLogin={props.onSwitch}
			/>
		)}
	/>
);
