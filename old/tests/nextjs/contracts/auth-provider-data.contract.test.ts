import assert from "node:assert/strict";
import test from "node:test";
import * as authPackage from "@init/auth";
import { readSource } from "./support/source-paths";

/* package-api-coverage
[
	{
		"importPath": "@init/auth",
		"suite": "fast-contracts",
		"mode": "source-contract",
		"behavior": "auth provider data resolver is package-owned and app-wired",
		"assertions": [
			"createAuthProviderDataResolver",
			"resolveToken",
			"cache\\("
		]
	}
]
*/

test("auth provider data resolver lives in the auth package and is used by the app", () => {
	const packageSource = readSource(
		"pkg/npm/auth-foundation/auth/src/auth-provider-data.ts",
	);
	const appServerSource = readSource("nextjs/src/application/auth/server.tsx");

	assert.equal(typeof authPackage, "object");
	assert.match(packageSource, /createAuthProviderDataResolver/);
	assert.match(packageSource, /resolveToken/);
	assert.match(appServerSource, /createAuthProviderDataResolver/);
	assert.match(appServerSource, /cache\(/);
	assert.match(appServerSource, /readCookieValue/);
});

test("admin Photon access is resolved by the framework adapter", () => {
	const adminRouteSource = readSource(
		"nextjs/src/application/photon/routes/admin-route.tsx",
	);
	const packageSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/server/admin-auth-access.ts",
	);

	assert.match(adminRouteSource, /createAdminRoute/);
	assert.match(packageSource, /resolvePhotonAdminAuthAccess/);
	assert.doesNotMatch(adminRouteSource, /src\/modules\/auth/);
});

test("auth axios transport does not force credentialed CORS for token APIs", () => {
	const packageSource = readSource(
		"pkg/npm/auth-foundation/auth/src/axios-client.ts",
	);

	assert.match(packageSource, /withCredentials\?: boolean/);
	assert.match(packageSource, /withCredentials = false/);
	assert.doesNotMatch(packageSource, /withCredentials: true/);
});

test("auth UI sibling links preserve locale namespace and redirect intent", () => {
	const packageSource = readSource(
		"pkg/npm/auth-foundation/auth-ui/src/index.tsx",
	);

	assert.match(packageSource, /const buildSiblingAuthHref/);
	assert.match(packageSource, /new URLSearchParams\(\{ redirectTo \}\)/);
	assert.match(packageSource, /buildSiblingAuthHref\("register", redirectTo\)/);
	assert.match(packageSource, /buildSiblingAuthHref\("login", redirectTo\)/);
	assert.match(
		packageSource,
		/buildSiblingAuthHref\("forgot-password", redirectTo\)/,
	);
	assert.doesNotMatch(packageSource, /href="\/register"/);
	assert.doesNotMatch(packageSource, /href="\/login"/);
	assert.doesNotMatch(packageSource, /href="\/forgot-password"/);
});
