import assert from "node:assert/strict";
import fs from "node:fs";
import test from "node:test";
import { preservePhotonSearchParams } from "@init/photon-nextjs/public-client";
import { readSource, resolveSourcePath } from "./support/source-paths";

/* package-api-coverage
[
	{
		"importPath": "@init/photon-nextjs/public-client",
		"suite": "fast-contracts",
		"mode": "source-contract",
		"behavior": "public Next adapter preserves checkout and Photon query state through package helpers",
		"assertions": [
			"preservePhotonSearchParams(currentParams, \"/checkout\")",
			"createPhotonApiSearchHandler"
		]
	}
]
*/

test("route entrypoints are thin wrappers around application route adapters", () => {
	const publicEntry = readSource("nextjs/app/[locale]/[[...path]]/page.tsx");
	const adminEntry = readSource(
		"nextjs/app/[locale]/photon-admin/[[...path]]/page.tsx",
	);

	assert.match(publicEntry, /renderPublicPhotonRoute/);
	assert.match(adminEntry, /renderPhotonAdminRoute/);
	assert.equal(
		fs.existsSync(
			resolveSourcePath(
				"nextjs/app/[locale]/__photon-admin/[[...path]]/page.tsx",
			),
		),
		false,
	);
});

test("public route delegates auth routes locally and Photon route policy to package", () => {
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
	assert.match(serverAppSource, /resolveAuthRoute/);
	assert.match(serverAppSource, /renderAuthRoutePage/);
	assert.match(routeSource, /createPublicRoute/);
	assert.match(packageSource, /PhotonPublicRouteAction/);
	assert.match(packageSource, /publicRuntimeProjection:\s*true/);
});

test("public runtime search uses injected app API instead of a Next.js search route", () => {
	const clientAppSource = readSource(
		"nextjs/src/application/photon/runtime/client-app.tsx",
	);
	const packageClientSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/client-app.tsx",
	);

	assert.equal(
		fs.existsSync(resolveSourcePath("nextjs/app/api/photon/search/route.ts")),
		false,
	);
	assert.match(clientAppSource, /photonClientApp\.PublicPage!/);
	assert.match(packageClientSource, /createPhotonApiSearchHandler/);
});

test("public Next link adapter preserves checkout step only for checkout links", () => {
	const currentParams = new URLSearchParams(
		"mode=content&photonProfile=profile-a&checkoutStep=shipping&utm=drop",
	);

	assert.equal(
		preservePhotonSearchParams(currentParams, "/checkout").toString(),
		"mode=content&photonProfile=profile-a&checkoutStep=shipping",
	);
	assert.equal(
		preservePhotonSearchParams(currentParams, "/catalog").toString(),
		"mode=content&photonProfile=profile-a",
	);
});
