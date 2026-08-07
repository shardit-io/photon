import assert from "node:assert/strict";
import fs from "node:fs";
import test from "node:test";
import { readSource, resolveSourcePath } from "./support/source-paths";

test("password recovery UI is provided by auth-ui and wired in the app adapter", () => {
	const clientSource = readSource("nextjs/src/application/auth/client.tsx");
	const serverSource = readSource("nextjs/src/application/auth/server.tsx");

	assert.match(clientSource, /AuthForgotPasswordForm/);
	assert.match(clientSource, /AuthResetPasswordForm/);
	assert.match(clientSource, /createNextAuthUseCases\(\{\s*api,/);
	assert.match(serverSource, /resolveAuthRoute/);
	assert.match(serverSource, /readSanitizedAuthRedirectTo/);
});

test("legacy auth session API route was removed from the consumer app", () => {
	assert.equal(
		fs.existsSync(
			resolveSourcePath("nextjs/app/api/auth/session/[action]/route.ts"),
		),
		false,
	);

	const authPackageSource = readSource(
		"pkg/npm/auth-foundation/auth/src/next-client.ts",
	);
	assert.match(authPackageSource, /createNextAuthUseCases/);
	assert.match(authPackageSource, /createNextCredentialsService/);
});
