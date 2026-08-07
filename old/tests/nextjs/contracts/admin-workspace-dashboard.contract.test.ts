import assert from "node:assert/strict";
import test from "node:test";
import { readSource } from "./support/source-paths";

test("admin workspace dashboard resolution lives in photon-nextjs", () => {
	const packageSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/server/admin-workspace-dashboard.ts",
	);
	const serverAppSource = readSource(
		"nextjs/src/application/photon/runtime/server-app.ts",
	);

	assert.match(packageSource, /resolveAdminWorkspaceDashboard/);
	assert.match(packageSource, /resolveDashboard/);
	assert.match(
		readSource("nextjs/src/application/photon/routes/admin-route.tsx"),
		/createAdminRoute/,
	);
	assert.match(serverAppSource, /photonServerApp/);
});
