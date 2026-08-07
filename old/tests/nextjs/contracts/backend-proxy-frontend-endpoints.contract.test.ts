import assert from "node:assert/strict";
import fs from "node:fs";
import test from "node:test";
import { readSource, resolveSourcePath } from "./support/source-paths";

test("Next.js app no longer owns backend proxy policy registries", () => {
	for (const path of [
		"nextjs/src/modules/core/api/backend-proxy-policy.ts",
		"nextjs/src/modules/app/backend-proxy-policies.ts",
		"nextjs/src/modules/commerce/backend-proxy-policy.ts",
		"nextjs/src/modules/photon/lib/backend-proxy-policy.ts",
	]) {
		assert.equal(fs.existsSync(resolveSourcePath(path)), false, path);
	}
});

test("browser-facing package helpers use injected transport instead of hardcoded proxy URLs", () => {
	const nextClientSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/components/photon-public-next-page.tsx",
	);
	const commerceClientSource = readSource(
		"pkg/npm/commerce-foundation/commerce-photon/src/client.tsx",
	);

	assert.match(nextClientSource, /\{\s*api,\s*contentLocale,\s*apiConfig,\s*\}/);
	assert.match(nextClientSource, /api:\s*PhotonSearchApiClient/);
	assert.match(nextClientSource, /api\.get/);
	assert.doesNotMatch(
		nextClientSource,
		/\/api\/backend|axios\.create|NEXT_PUBLIC_API_ENDPOINT/,
	);
	assert.match(commerceClientSource, /CommercePhotonDataFlowProvider/);
	assert.match(commerceClientSource, /createCommercePhotonClientModule/);
});
