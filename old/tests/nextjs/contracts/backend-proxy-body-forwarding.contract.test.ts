import assert from "node:assert/strict";
import fs from "node:fs";
import test from "node:test";
import { readSource, resolveSourcePath } from "./support/source-paths";

test("legacy Next.js backend proxy route is not part of the current test app", () => {
	assert.equal(
		fs.existsSync(
			resolveSourcePath("nextjs/app/api/backend/[...path]/route.ts"),
		),
		false,
	);

	const apiSource = readSource("nextjs/src/application/api/backend-api.ts");
	assert.match(apiSource, /createAuthAxiosClient/);
	assert.match(apiSource, /ensureVisitorSession/);
	assert.match(apiSource, /export const api = backendApi\.api/);
});

test("Photon client integration receives the app-owned API client", () => {
	const clientAppSource = readSource(
		"nextjs/src/application/photon/runtime/client-app.tsx",
	);

	assert.match(clientAppSource, /setPhotonRequestLocale/);
	assert.match(clientAppSource, /createCommercePhotonClientModule/);
	assert.doesNotMatch(clientAppSource, /"\/api\/backend|'\/api\/backend/);
});
