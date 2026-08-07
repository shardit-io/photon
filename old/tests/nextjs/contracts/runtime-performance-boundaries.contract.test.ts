import assert from "node:assert/strict";
import test from "node:test";
import { readSource } from "./support/source-paths";

test("public website route uses public projection without admin workspace state", () => {
	const routeSource = readSource(
		"nextjs/src/application/photon/routes/public-route.tsx",
	);
	const serverAppSource = readSource(
		"nextjs/src/application/photon/runtime/server-app.ts",
	);
	const packageSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/server/public-route-context.ts",
	);

	assert.match(routeSource, /renderPublicPhotonRoute/);
	assert.match(routeSource, /createPublicRoute/);
	assert.match(packageSource, /publicRuntimeProjection:\s*true/);
});

test("public page uses package public runtime shell instead of editor host", () => {
	const pageSource = readSource(
		"nextjs/src/application/photon/pages/photon-public-page.tsx",
	);
	const source = readSource(
		"nextjs/src/application/photon/runtime/client-app.tsx",
	);

	assert.match(pageSource, /runtime\/client-app/);
	assert.match(source, /photonClientApp\.PublicPage!/);
	assert.doesNotMatch(source, /createPhotonPublicI18nValue/);
	assert.doesNotMatch(source, /renderAuthDialog:/);
});

test("admin page delegates client page service composition to package helpers", () => {
	const source = readSource(
		"nextjs/src/application/photon/runtime/client-app.tsx",
	);
	const packageSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/components/runtime-page-service.ts",
	);

	assert.match(source, /photonClientApp\.AdminPage!/);
	assert.doesNotMatch(source, /createPhotonClientRuntimePageService/);
	assert.match(packageSource, /createPhotonClientRuntimePageService/);
	assert.match(packageSource, /composePhotonRuntimePageDecorators/);
});
