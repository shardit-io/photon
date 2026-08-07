import {
	completeAuthFlow,
	expectAuthenticatedUserEmail,
	loginAsSeededAdminViaDialog,
	logoutViaTopPanel,
	registerViaDialog,
} from "../support/auth";
import { gotoWebsite } from "../support/photon";
import { expect, test } from "../support/test";

/* package-api-coverage
[
	{
		"importPath": "@init/auth",
		"suite": "real-stack",
		"mode": "real-browser-api-db",
		"behavior": "credential registration and login use real API, database, cookies, and auth UI",
		"assertions": [
			"registerViaDialog",
			"loginAsSeededAdminViaDialog",
			"expectAuthenticatedUserEmail"
		]
	},
	{
		"importPath": "@init/auth-ui",
		"suite": "real-stack",
		"mode": "real-browser-ui",
		"behavior": "credential registration and login render the packaged auth dialog through real browser flows",
		"assertions": [
			"page.getByRole(\"dialog\")",
			"page.getByRole(\"heading\", { name: \"Добро пожаловать\" })",
			"page.getByLabel(\"Электронная почта\")"
		]
	}
]
*/

test("credentials registration authenticates a new user through the real auth dialog", async ({
	page,
	request,
}) => {
	const email = `e2e-${Date.now()}@init.kz`;
	const password = "Admin123!";

	await gotoWebsite(page, "/en");
	await registerViaDialog(page, {
		name: "E2E Registered User",
		email,
		password,
	});
	await expectAuthenticatedUserEmail(page, request, email);
	await expect(
		page.getByRole("link", { name: "Account", exact: true }),
	).toBeVisible();
});

test("credentials login and logout work for a seeded admin session through the real UI", async ({
	page,
	request,
}) => {
	await gotoWebsite(page, "/en");
	await loginAsSeededAdminViaDialog(page);
	await expectAuthenticatedUserEmail(page, request, "admin@init.kz");
	await logoutViaTopPanel(page);
});

test("public admin sign in route renders the auth page instead of website not found", async ({
	page,
}) => {
	await gotoWebsite(page, "/en");
	await page.getByRole("button", { name: /^(Admin )?Sign in$/ }).click();

	const authDialog = page.getByRole("dialog");
	const dialogOpened = await authDialog
		.isVisible({ timeout: 2_000 })
		.catch(() => false);

	if (dialogOpened) {
		await expect(
			authDialog.getByRole("heading", { name: "Добро пожаловать" }),
		).toBeVisible();
	} else {
		await expect(page).toHaveURL(/\/en\/login\?redirectTo=%2Fen/);
		await expect(
			page.getByRole("heading", { name: "Добро пожаловать" }),
		).toBeVisible();
	}

	await expect(page.getByText("Application state")).toHaveCount(0);
	await expect(
		page.getByRole("heading", { name: "This route does not exist" }),
	).toHaveCount(0);
});

test("root sign in route authenticates and follows sanitized redirect", async ({
	page,
	request,
}) => {
	await page.goto("/login?redirectTo=%2F", { waitUntil: "domcontentloaded" });

	await expect(page).toHaveURL(/\/login\?redirectTo=%2F/);
	await expect(
		page.getByRole("heading", { name: "Добро пожаловать" }),
	).toBeVisible();
	await expect(page.getByText("Application state")).toHaveCount(0);
	await expect(
		page.getByRole("heading", { name: "This route does not exist" }),
	).toHaveCount(0);
	await page.getByLabel("Электронная почта").fill("admin@init.kz");
	await page.getByLabel("Пароль").fill("Admin123!");
	await page.getByRole("button", { name: "Войти" }).click();
	await completeAuthFlow(page);

	await expectAuthenticatedUserEmail(page, request, "admin@init.kz");
	await expect(page).toHaveURL(/\/$/);
	await expect(page).not.toHaveURL(/\/login(?:\?|$)/);
});

test("root register route authenticates a new user and follows sanitized redirect", async ({
	page,
	request,
}) => {
	const email = `root-e2e-${Date.now()}@init.kz`;
	const password = "Admin123!";

	await page.goto("/register?redirectTo=%2F", {
		waitUntil: "domcontentloaded",
	});

	await expect(page).toHaveURL(/\/register\?redirectTo=%2F/);
	await expect(
		page.getByRole("heading", { name: "Создайте аккаунт" }),
	).toBeVisible();
	await expect(page.getByText("Application state")).toHaveCount(0);
	await expect(
		page.getByRole("heading", { name: "This route does not exist" }),
	).toHaveCount(0);
	await page.getByLabel("Имя").fill("Root E2E Registered User");
	await page.getByLabel("Электронная почта").fill(email);
	await page.getByLabel("Пароль", { exact: true }).fill(password);
	await page.getByLabel("Подтверждение пароля").fill(password);
	await page.getByRole("button", { name: "Создать аккаунт" }).click();
	await completeAuthFlow(page);

	await expectAuthenticatedUserEmail(page, request, email);
	await expect(page).toHaveURL(/\/$/);
	await expect(page).not.toHaveURL(/\/register(?:\?|$)/);
});

test("root login page preserves redirect intent when switching to register", async ({
	page,
}) => {
	await page.goto("/login?redirectTo=%2Fen%2Fphoton-admin", {
		waitUntil: "domcontentloaded",
	});

	await page.getByRole("link", { name: "Создать" }).click();

	await expect(page).toHaveURL(/\/register\?redirectTo=%2Fen%2Fphoton-admin$/);
	await expect(
		page.getByRole("heading", { name: "Создайте аккаунт" }),
	).toBeVisible();
});

test("root register page preserves redirect intent when switching to login", async ({
	page,
}) => {
	await page.goto("/register?redirectTo=%2Fen%2Fphoton-admin", {
		waitUntil: "domcontentloaded",
	});

	await page.getByRole("link", { name: "Войти" }).click();

	await expect(page).toHaveURL(/\/login\?redirectTo=%2Fen%2Fphoton-admin$/);
	await expect(
		page.getByRole("heading", { name: "Добро пожаловать" }),
	).toBeVisible();
});

test("root forgot-password flow preserves redirect intent when returning to login", async ({
	page,
}) => {
	await page.goto("/login?redirectTo=%2Fen%2Fphoton-admin", {
		waitUntil: "domcontentloaded",
	});

	await page.getByRole("link", { name: "Забыли пароль?" }).click();
	await expect(page).toHaveURL(
		/\/forgot-password\?redirectTo=%2Fen%2Fphoton-admin$/,
	);

	await page.getByRole("link", { name: "Войти" }).click();

	await expect(page).toHaveURL(/\/login\?redirectTo=%2Fen%2Fphoton-admin$/);
});

test("localized login page keeps auth links inside the locale namespace", async ({
	page,
}) => {
	await page.goto("/en/login?redirectTo=%2Fen%2Fphoton-admin", {
		waitUntil: "domcontentloaded",
	});

	await page.getByRole("link", { name: "Создать" }).click();
	await expect(page).toHaveURL(
		/\/en\/register\?redirectTo=%2Fen%2Fphoton-admin$/,
	);
	await expect(
		page.getByRole("heading", { name: "Создайте аккаунт" }),
	).toBeVisible();

	await page.getByRole("link", { name: "Войти" }).click();
	await expect(page).toHaveURL(/\/en\/login\?redirectTo=%2Fen%2Fphoton-admin$/);
	await expect(
		page.getByRole("heading", { name: "Добро пожаловать" }),
	).toBeVisible();

	await page.getByRole("link", { name: "Забыли пароль?" }).click();
	await expect(page).toHaveURL(
		/\/en\/forgot-password\?redirectTo=%2Fen%2Fphoton-admin$/,
	);

	await page.getByRole("link", { name: "Войти" }).click();
	await expect(page).toHaveURL(/\/en\/login\?redirectTo=%2Fen%2Fphoton-admin$/);
});

test("forgot-password form submits a reset request without dashboard fallback", async ({
	page,
}) => {
	let submittedPayload: unknown = null;

	await page.route("**/api/auth/v1/restore-send", async (route) => {
		submittedPayload = route.request().postDataJSON();
		await route.fulfill({
			status: 200,
			contentType: "application/json",
			body: JSON.stringify({
				message: "Password reset link has been sent to your email",
			}),
		});
	});
	await page.goto("/en/forgot-password?redirectTo=%2Fen%2Fphoton-admin", {
		waitUntil: "domcontentloaded",
	});

	await page.getByLabel("Электронная почта").fill("admin@init.kz");
	await page.getByRole("button", { name: "Отправить ссылку" }).click();

	await expect(
		page.getByText("Password reset link has been sent to your email"),
	).toBeVisible();
	await expect(page).toHaveURL(/\/en\/forgot-password\?redirectTo=/);
	expect(submittedPayload).toMatchObject({
		email: "admin@init.kz",
		url: expect.stringMatching(/\/en\/reset-password$/),
	});
});

test("reset-password form consumes token and redirects to localized login", async ({
	page,
}) => {
	let submittedPayload: unknown = null;

	await page.route("**/api/auth/v1/restore-password", async (route) => {
		submittedPayload = route.request().postDataJSON();
		await route.fulfill({
			status: 200,
			contentType: "application/json",
			body: JSON.stringify({
				message: "Password reset successfully",
				status: "passwords.reset",
			}),
		});
	});
	await page.goto(
		"/en/reset-password?redirectTo=%2Fen%2Fphoton-admin&token=token-a&email=admin%40init.kz",
		{ waitUntil: "domcontentloaded" },
	);

	await page.getByLabel("Пароль", { exact: true }).fill("Admin123!");
	await page.getByLabel("Подтвердите пароль").fill("Admin123!");
	await page.getByRole("button", { name: "Сбросить пароль" }).click();

	await expect(page).toHaveURL(/\/en\/login\?redirectTo=%2Fen%2Fphoton-admin$/);
	expect(submittedPayload).toMatchObject({
		email: "admin@init.kz",
		token: "token-a",
		password: "Admin123!",
		password_confirmation: "Admin123!",
	});
});

test("reset-password form shows invalid token errors without dashboard fallback", async ({
	page,
}) => {
	await page.route("**/api/auth/v1/restore-password", async (route) => {
		await route.fulfill({
			status: 401,
			contentType: "application/json",
			body: JSON.stringify({
				message: "Invalid token",
				status: "passwords.token",
			}),
		});
	});
	await page.goto(
		"/en/reset-password?redirectTo=%2Fen%2Fphoton-admin&token=expired&email=admin%40init.kz",
		{ waitUntil: "domcontentloaded" },
	);

	await page.getByLabel("Пароль", { exact: true }).fill("Admin123!");
	await page.getByLabel("Подтвердите пароль").fill("Admin123!");
	await page.getByRole("button", { name: "Сбросить пароль" }).click();

	await expect(page.getByText("Invalid token")).toBeVisible();
	await expect(page).toHaveURL(/\/en\/reset-password\?/);
	await expect(page).not.toHaveURL(/\/dashboard/);
});
