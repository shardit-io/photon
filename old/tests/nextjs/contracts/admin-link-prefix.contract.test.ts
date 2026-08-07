import assert from "node:assert/strict";
import path from "node:path";
import test from "node:test";
import { fileURLToPath, pathToFileURL } from "node:url";

const currentDir = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(currentDir, "../..");
const modulePath = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon-nextjs/src/helpers/admin-link-prefix.ts",
);

type AdminLinkPrefixModule =
	typeof import("../../nextjs/node_modules/@init/photon-nextjs/src/helpers/admin-link-prefix.ts");

const loadModule = async () =>
	import(pathToFileURL(modulePath).href) as Promise<AdminLinkPrefixModule>;

test("admin preview internal links inherit photon-admin prefix from current route", async () => {
	const { applyPhotonInternalPathPrefix } = await loadModule();

	assert.equal(
		applyPhotonInternalPathPrefix({
			pathname: "/blog",
			currentPathname: "/en/photon-admin",
		}),
		"/photon-admin/blog",
	);
	assert.equal(
		applyPhotonInternalPathPrefix({
			pathname: "/en/blog",
			currentPathname: "/en/photon-admin",
		}),
		"/photon-admin/blog",
	);
	assert.equal(
		applyPhotonInternalPathPrefix({
			pathname: "/photon-admin/blog",
			currentPathname: "/en/photon-admin",
		}),
		"/photon-admin/blog",
	);
	assert.equal(
		applyPhotonInternalPathPrefix({
			pathname: "/blog",
			currentPathname: "/en/photon/news",
			adminPrefixes: ["/photon", "/photon-admin"],
		}),
		"/photon/blog",
	);
});

test("public runtime links are not promoted to admin links", async () => {
	const { applyPhotonInternalPathPrefix } = await loadModule();

	assert.equal(
		applyPhotonInternalPathPrefix({
			pathname: "/blog",
			currentPathname: "/en",
		}),
		"/blog",
	);
	assert.equal(
		applyPhotonInternalPathPrefix({
			pathname: "/blog",
			explicitPrefix: "/photon-admin",
			currentPathname: "/en",
		}),
		"/photon-admin/blog",
	);
});
