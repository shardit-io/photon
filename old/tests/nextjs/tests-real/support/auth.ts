import type { APIRequestContext, Locator, Page } from "@playwright/test";
import { editingModeTrigger } from "./photon";
import { getApiBaseUrl, getAppBaseUrl } from "./stack";
import { expect } from "./test";

export type CredentialsUser = {
	name?: string;
	email: string;
	password: string;
};

const authDialog = (page: Page) => page.getByRole("dialog");
const signInAction = (page: Page) =>
	page.getByRole("button", { name: /^(Admin )?Sign in$/ });

export const completeAuthFlow = async (page: Page) => {
	await expect
		.poll(async () => getTokenCookie(page), {
			timeout: 15_000,
		})
		.not.toBeNull();

	const dialog = authDialog(page);

	if (await dialog.isVisible().catch(() => false)) {
		const closeButton = dialog.getByRole("button", { name: "Close" });

		await page.keyboard.press("Escape").catch(() => {});

		if (await dialog.isVisible().catch(() => false)) {
			if (await closeButton.isVisible().catch(() => false)) {
				await closeButton.click({ force: true }).catch(() => {});
			}
		}

		await dialog.waitFor({ state: "hidden", timeout: 3_000 }).catch(() => {});
	}
};

const getTokenCookie = async (page: Page) => {
	const cookies = await page.context().cookies();
	const token =
		cookies.find((cookie) => cookie.name === "token")?.value ?? null;

	if (!token) {
		return null;
	}

	try {
		return decodeURIComponent(token);
	} catch {
		return token;
	}
};

const seedAuthCookie = async (page: Page, user: CredentialsUser) => {
	const response = await fetch(`${getApiBaseUrl()}/auth/v1/login`, {
		method: "POST",
		headers: {
			"content-type": "application/json",
		},
		body: JSON.stringify({
			email: user.email,
			password: user.password,
		}),
	});

	expect(response.ok).toBe(true);
	const payload = (await response.json()) as { token?: string };
	expect(payload.token).toBeTruthy();

	await page.context().addCookies([
		{
			name: "token",
			value: payload.token ?? "",
			url: getAppBaseUrl(),
			httpOnly: true,
			sameSite: "Lax",
		},
	]);
	await page.reload({ waitUntil: "domcontentloaded" }).catch(() => {});
};

const authHeadersForPage = async (page: Page) => {
	const token = await getTokenCookie(page);

	if (!token) {
		throw new Error("Expected auth token cookie to be present");
	}

	return {
		Authorization: `Bearer ${token}`,
	};
};

export const openAuthDialog = async (page: Page) => {
	await signInAction(page).click();
	await expect(authDialog(page)).toBeVisible();
};

export const switchAuthDialogToRegister = async (page: Page) => {
	await authDialog(page).getByRole("button", { name: "Создать" }).click();
	await expect(
		authDialog(page).getByRole("heading", { name: "Создайте аккаунт" }),
	).toBeVisible();
};

export const switchAuthDialogToLogin = async (page: Page) => {
	await authDialog(page).getByRole("button", { name: "Войти" }).click();
	await expect(
		authDialog(page).getByRole("heading", { name: "Добро пожаловать" }),
	).toBeVisible();
};

export const registerViaDialog = async (page: Page, user: CredentialsUser) => {
	await signInAction(page).click();
	const dialog = authDialog(page);
	const dialogOpened = await dialog
		.isVisible({ timeout: 2_000 })
		.catch(() => false);
	const authSurface = dialogOpened ? dialog : page;

	if (dialogOpened) {
		await switchAuthDialogToRegister(page);
	} else {
		await expect(page).toHaveURL(/\/login(?:\?|$)/);
		await expect(page.getByText("Application state")).toHaveCount(0);
		await expect(
			page.getByRole("heading", { name: "This route does not exist" }),
		).toHaveCount(0);
		await page.getByRole("link", { name: "Создать" }).click();
		await expect(page).toHaveURL(/\/register(?:\?|$)/);
	}

	await authSurface.getByLabel("Имя").fill(user.name ?? "E2E User");
	await authSurface.getByLabel("Электронная почта").fill(user.email);
	await authSurface.getByLabel("Пароль", { exact: true }).fill(user.password);
	await authSurface.getByLabel("Подтверждение пароля").fill(user.password);
	await authSurface.getByRole("button", { name: "Создать аккаунт" }).click();
	await completeAuthFlow(page);
};

export const loginViaDialog = async (page: Page, user: CredentialsUser) => {
	if (
		(await getTokenCookie(page)) &&
		(await page
			.getByRole("button", { name: "Log out", exact: true })
			.isVisible()
			.catch(() => false))
	) {
		return;
	}

	const signInButton = signInAction(page);
	const currentPath = new URL(page.url()).pathname;

	if (!(await signInButton.isVisible({ timeout: 5_000 }).catch(() => false))) {
		if (!/\/login$/.test(currentPath)) {
			throw new Error("Expected the real sign-in UI to be visible");
		}
		await expect(page.getByText("Application state")).toHaveCount(0);
		await expect(
			page.getByRole("heading", { name: "This route does not exist" }),
		).toHaveCount(0);
		await page.getByLabel("Электронная почта").fill(user.email);
		await page.getByLabel("Пароль").fill(user.password);
		await page.getByRole("button", { name: "Войти" }).click();
		await completeAuthFlow(page);
		return;
	}

	await signInButton.click();
	const dialog = authDialog(page);
	const dialogOpened = await dialog
		.isVisible({ timeout: 2_000 })
		.catch(() => false);

	if (dialogOpened) {
		await dialog.getByLabel("Электронная почта").fill(user.email);
		await dialog.getByLabel("Пароль").fill(user.password);
		await dialog.getByRole("button", { name: "Войти" }).click();
	} else {
		await expect(page).toHaveURL(/\/login(?:\?|$)/);
		await expect(page.getByText("Application state")).toHaveCount(0);
		await expect(
			page.getByRole("heading", { name: "This route does not exist" }),
		).toHaveCount(0);
		await page.getByLabel("Электронная почта").fill(user.email);
		await page.getByLabel("Пароль").fill(user.password);
		await page.getByRole("button", { name: "Войти" }).click();
	}

	await completeAuthFlow(page);
};

export const loginAsSeededAdminViaDialog = async (page: Page) => {
	const currentUrl = new URL(page.url());
	const currentSegments = currentUrl.pathname.split("/").filter(Boolean);
	const locale =
		currentSegments[0] === "en" || currentSegments[0] === "ru"
			? currentSegments[0]
			: "en";

	if (currentSegments[1] !== "photon-admin") {
		const publicPathSegments =
			currentSegments[0] === locale
				? currentSegments.slice(1)
				: currentSegments;
		const adminPath = `/${locale}/photon-admin${
			publicPathSegments.length > 0 ? `/${publicPathSegments.join("/")}` : ""
		}`;

		await page.goto(`${adminPath}${currentUrl.search}`, {
			waitUntil: "domcontentloaded",
		});
		await expect(page).toHaveURL(new RegExp(`/${locale}/login\\?`));
	}

	await loginViaDialog(page, {
		email: "admin@init.kz",
		password: "Admin123!",
	});
	await expect(page).toHaveURL(
		new RegExp(`/${locale}/photon-admin(?:/|\\?|$)`),
	);
	await expect(editingModeTrigger(page)).toBeVisible();
	await expect(
		page.getByRole("button", { name: "Log out", exact: true }),
	).toBeVisible();
};

export const logoutViaTopPanel = async (page: Page) => {
	await page.getByRole("button", { name: "Log out", exact: true }).click();
	await expect(signInAction(page)).toBeVisible();
};

export const expectAuthenticatedUserEmail = async (
	page: Page,
	request: APIRequestContext,
	email: string,
) => {
	const headers = await authHeadersForPage(page);
	const response = await request.get(`${getApiBaseUrl()}/auth/v1/me`, {
		headers,
	});
	const payload = response.ok()
		? ((await response.json()) as { email?: string })
		: await page.evaluate(async () => {
				const sessionResponse = await fetch("/api/auth/session/me", {
					credentials: "include",
				});

				if (!sessionResponse.ok) {
					return null;
				}

				return (await sessionResponse.json()) as { email?: string };
			});

	expect(payload).not.toBeNull();
	expect(payload.email ?? null).toBe(email);
};

export const getAuthenticatedApiHeaders = async (page: Page) =>
	authHeadersForPage(page);

export const loginAsSeededAdminByCookie = async ({
	baseURL,
	page,
	request,
}: {
	baseURL: null | string | undefined;
	page: Page;
	request: APIRequestContext;
}) => {
	if (!baseURL) {
		throw new Error("Playwright baseURL is required for cookie-based auth");
	}

	const response = await request.post(`${getApiBaseUrl()}/auth/v1/login`, {
		data: {
			email: "admin@init.kz",
			password: "Admin123!",
		},
	});
	expect(response.ok()).toBe(true);

	const payload = (await response.json()) as { token: string };

	await page.context().addCookies([
		{
			name: "token",
			value: payload.token,
			url: baseURL,
			httpOnly: true,
			sameSite: "Lax",
		},
	]);

	return payload.token;
};

export const registerByApiAndCookie = async ({
	baseURL,
	page,
	request,
	user,
}: {
	baseURL: null | string | undefined;
	page: Page;
	request: APIRequestContext;
	user: CredentialsUser;
}) => {
	if (!baseURL) {
		throw new Error("Playwright baseURL is required for cookie-based auth");
	}

	const response = await request.post(`${getApiBaseUrl()}/auth/v1/register`, {
		data: {
			name: user.name ?? "E2E User",
			email: user.email,
			password: user.password,
			password_confirmation: user.password,
		},
	});
	expect(response.ok()).toBe(true);

	const payload = (await response.json()) as { token: string };
	expect(payload.token).toBeTruthy();

	await page.context().addCookies([
		{
			name: "token",
			value: payload.token,
			url: baseURL,
			httpOnly: true,
			sameSite: "Lax",
		},
	]);

	return payload.token;
};

export const firstEnabledOptionValue = async (select: Locator) => {
	const options = await select.locator("option").evaluateAll((nodes) =>
		nodes.map((node) => ({
			value: node.getAttribute("value") ?? "",
			disabled: node.hasAttribute("disabled"),
		})),
	);
	const firstEnabled = options.find(
		(option) => option.value.trim() !== "" && option.disabled === false,
	);

	if (!firstEnabled) {
		throw new Error("Expected at least one enabled option");
	}

	return firstEnabled.value;
};
