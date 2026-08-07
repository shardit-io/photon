import assert from "node:assert/strict";
import fs from "node:fs";
import { pathToFileURL } from "node:url";
import test from "node:test";
import { readSource, resolveSourcePath } from "./support/source-paths";

/* package-api-coverage
[
	{
		"importPath": "@init/photon/public",
		"suite": "fast-contracts",
		"mode": "source-contract",
		"behavior": "public rich text sanitizer rejects executable HTML through the package export",
		"assertions": [
			"await import(",
			"@init/photon/public",
			"sanitizePhotonRichTextHtml("
		]
	}
]
*/

test("auth runtime is package-provided and concrete transport stays app-owned", () => {
	const clientSource = readSource("nextjs/src/application/auth/client.tsx");
	const apiSource = readSource("nextjs/src/application/api/backend-api.ts");
	const authPackageSource = readSource(
		"pkg/npm/auth-foundation/auth/src/axios-client.ts",
	);

	assert.match(clientSource, /createAuthRuntime/);
	assert.match(clientSource, /createNextAuthUseCases/);
	assert.match(apiSource, /createAuthAxiosClient/);
	assert.match(authPackageSource, /axios/);
});

test("backend origin helper strips exactly one trailing /api segment", async () => {
	const modulePath = resolveSourcePath("nextjs/src/application/api/backend-api.ts");
	const { resolveBackendOriginUrl } = await import(pathToFileURL(modulePath).href);

	assert.equal(
		resolveBackendOriginUrl("http://host.docker.internal:8100/api"),
		"http://host.docker.internal:8100",
	);
	assert.equal(
		resolveBackendOriginUrl("http://host.docker.internal:8100/api/"),
		"http://host.docker.internal:8100",
	);
	assert.equal(
		resolveBackendOriginUrl("http://host.docker.internal:8100/api/v1"),
		"http://host.docker.internal:8100/api/v1",
	);
});

test("server-side profile catalog resolves backend origin through the app helper", () => {
	const runtimeCatalogSource = readSource(
		"nextjs/src/application/photon/runtime/catalog.ts",
	);

	assert.match(runtimeCatalogSource, /getBackendOriginUrl/);
	assert.match(runtimeCatalogSource, /loadPhotonProfileCatalog\(\{ backendUrl \}\)/);
	assert.doesNotMatch(runtimeCatalogSource, /getApiBaseUrl/);
});

test("anonymous visitor session fallback remains backend-compatible UUID", () => {
	const visitorSessionSource = readSource(
		"pkg/npm/auth-foundation/auth/src/visitor-session.ts",
	);

	assert.match(visitorSessionSource, /formatUuidV4/);
	assert.match(visitorSessionSource, /0x40/);
	assert.match(visitorSessionSource, /0x80/);
	assert.doesNotMatch(visitorSessionSource, /Date\.now\(\).*Math\.random/);
});

test("Google OAuth callback is the only auth API route left in the app", () => {
	assert.equal(
		fs.existsSync(
			resolveSourcePath("nextjs/app/auth/google/callback/route.ts"),
		),
		true,
	);
	assert.equal(
		fs.existsSync(
			resolveSourcePath("nextjs/app/api/auth/google/start/route.ts"),
		),
		false,
	);
	assert.equal(
		fs.existsSync(
			resolveSourcePath("nextjs/app/api/auth/session/[action]/route.ts"),
		),
		false,
	);
});

test("framework packages do not own concrete app auth interceptors", () => {
	const photonNextSource = [
		readSource(
			"pkg/npm/photon-foundation/photon-nextjs/src/components/photon-public-next-page.tsx",
		),
		readSource(
			"pkg/npm/photon-foundation/photon-nextjs/src/server/public-route-context.ts",
		),
	].join("\n");

	assert.doesNotMatch(
		photonNextSource,
		/createAuthAxiosClient|VISITOR_SESSION_COOKIE|NEXT_PUBLIC_API_ENDPOINT/,
	);
});

test("public runtime imports only public Photon and Next adapter surfaces", () => {
	const publicPageSource = readSource(
		"nextjs/src/application/photon/pages/photon-public-page.tsx",
	);
	const publicPackageSource = readSource(
		"pkg/npm/photon-foundation/photon/src/public.tsx",
	);
	const publicClientSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/public-client.tsx",
	);
	const publicNextPageSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/components/photon-public-next-page.tsx",
	);
	const fullClientSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/client.tsx",
	);

	assert.match(publicPageSource, /runtime\/client-app/);
	assert.doesNotMatch(publicPageSource, /@init\/photon-nextjs\/client/);
	assert.doesNotMatch(
		publicPackageSource,
		/site-design-presets|aurora-current/,
	);
	assert.match(publicClientSource, /photon-public-next-page/);
	assert.match(publicClientSource, /photon-next-link/);
	assert.doesNotMatch(publicClientSource, /client-app/);
	assert.doesNotMatch(publicClientSource, /photon-page/);
	assert.match(publicNextPageSource, /@init\/photon\/public/);
	assert.doesNotMatch(publicClientSource, /host\/client/);
	assert.doesNotMatch(publicClientSource, /host\//);
	assert.doesNotMatch(publicNextPageSource, /host\/client/);
	assert.doesNotMatch(publicNextPageSource, /host\//);
	assert.match(fullClientSource, /host\/client/);
});

test("public rich text rendering strips executable HTML", async () => {
	const { sanitizePhotonRichTextHtml } = await import("@init/photon/public");

	assert.equal(
		sanitizePhotonRichTextHtml(
			'<img src=x onerror="alert(1)"><a href="javascript:alert(1)">x</a>',
		),
		'<a rel="noopener noreferrer">x</a>',
	);
});
