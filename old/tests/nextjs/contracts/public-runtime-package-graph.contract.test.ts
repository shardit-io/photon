import assert from "node:assert/strict";
import test from "node:test";
import * as settingsPhotonServerPackage from "@init/settings-photon/server";
import { readSource } from "./support/source-paths";

/* package-api-coverage
[
	{
		"importPath": "@init/settings-photon/server",
		"suite": "fast-contracts",
		"mode": "source-contract",
		"behavior": "public runtime graph includes generated settings package surfaces",
		"assertions": [
			"createPhotonClientApp",
			"discoveredPublicPhotonKits",
			"public-installable-kits"
		]
	}
]
*/

test("public runtime graph starts from application public runtime and generated public kits", () => {
	const clientAppSource = readSource(
		"nextjs/src/application/photon/runtime/client-app.tsx",
	);
	const appSource = readSource("nextjs/src/application/photon/runtime/app.ts");
	const generatedSource = readSource(
		"nextjs/src/application/photon/generated/public-installable-kits.ts",
	);

	assert.equal(typeof settingsPhotonServerPackage, "object");
	assert.match(clientAppSource, /createPhotonClientApp/);
	assert.match(clientAppSource, /discoveredPublicPhotonKits/);
	assert.match(appSource, /createAuthPhotonAppModule/);
	assert.match(appSource, /createCommercePhotonAppModule/);
	assert.doesNotMatch(appSource, /discoveredPublicPhotonKits/);
	assert.match(generatedSource, /authPublicPhotonKit/);
	assert.match(generatedSource, /commercePublicPhotonKit/);
	assert.match(generatedSource, /basePublicPhotonKit/);
});

test("public page imports only public package surfaces", () => {
	const pageSource = readSource(
		"nextjs/src/application/photon/pages/photon-public-page.tsx",
	);
	const clientSource = readSource(
		"nextjs/src/application/photon/runtime/client-app.tsx",
	);

	assert.match(pageSource, /runtime\/client-app/);
	assert.match(clientSource, /photonClientApp\.PublicPage!/);
	assert.doesNotMatch(clientSource, /createPublicPage/);
	assert.doesNotMatch(clientSource, /createPhotonPublicI18nValue/);
	assert.doesNotMatch(clientSource, /host\/client/);
	assert.doesNotMatch(clientSource, /PhotonHostPage/);
});

test("application photon adapters keep client and server wiring in separate local entrypoints", () => {
	const clientSource = readSource(
		"nextjs/src/application/photon/runtime/client-app.tsx",
	);
	const serverSource = readSource(
		"nextjs/src/application/photon/runtime/server-app.ts",
	);
	const sharedSource = readSource(
		"nextjs/src/application/photon/runtime/app.ts",
	);

	assert.match(clientSource, /createPhotonClientApp/);
	assert.doesNotMatch(clientSource, /runtime\/server-app/);
	assert.match(serverSource, /@init\/photon-nextjs\/server/);
	assert.doesNotMatch(serverSource, /runtime\/client-app/);
	assert.match(sharedSource, /createPhotonApp/);
	assert.doesNotMatch(
		sharedSource,
		/@init\/photon-nextjs\/server|@init\/photon-nextjs\/public-client|@init\/commerce-photon\/client|@init\/commerce-photon\/nextjs/,
	);
});
