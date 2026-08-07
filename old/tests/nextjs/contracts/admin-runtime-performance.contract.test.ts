import assert from "node:assert/strict";
import test from "node:test";
import { readSource } from "./support/source-paths";

test("auth resolution is cached in the application auth boundary", () => {
	const source = readSource("nextjs/src/application/auth/server.tsx");

	assert.match(source, /export const getAuthProviderData = cache\(/);
	assert.match(source, /createAuthProviderDataResolver/);
	assert.match(source, /resolveToken/);
});

test("commerce SSR resources moved out of the Next.js app layer", () => {
	const serverAppSource = readSource(
		"nextjs/src/application/photon/runtime/server-app.ts",
	);
	const commerceSource = readSource(
		"pkg/npm/commerce-foundation/commerce-photon/src/nextjs.ts",
	);

	assert.match(serverAppSource, /createCommercePhotonServerModule/);
	assert.doesNotMatch(serverAppSource, /configureCommercePhotonServer/);
	assert.doesNotMatch(serverAppSource, /withCommerceResources/);
	assert.doesNotMatch(serverAppSource, /searchCommerceCatalogItems/);
	assert.match(commerceSource, /export const createCommercePhotonServerModule/);
	assert.match(commerceSource, /export const withCommerceResources/);
	assert.match(commerceSource, /export const searchCommerceCatalogItems/);
});

test("studio drafts live in IDB only — no background autosave-to-server", () => {
	const persistenceSource = readSource(
		"pkg/npm/photon-foundation/photon/src/studio/photon-studio/use-studio-persistence.ts",
	);

	// Drafts persist to IDB on a 180ms debounce (kept), but the network is
	// only contacted from the manual Save button (`saveDocument("manual")`).
	assert.doesNotMatch(persistenceSource, /saveDocument\(\s*["']autosave["']/);
	assert.match(persistenceSource, /setStudioStorageItem\(draftStorageScopeKey/);
	assert.match(
		persistenceSource,
		/Drafts live entirely in IndexedDB/,
		"the autosave-to-server removal must be documented in source",
	);
});

test("componentLibraryUsageProvider has stable identity across studio re-renders", () => {
	const surfaceSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/components/photon-studio-surface.tsx",
	);

	// The provider's useCallback must depend only on `pageService` so that
	// store mutations (blur/save) do not invalidate its identity and trigger
	// the palette panel to re-fan-out resolves to every catalog route.
	assert.match(
		surfaceSource,
		/useCallback<PhotonComponentLibraryUsageProvider>\([\s\S]+?\},\s*\[pageService\],?\s*\);/,
		"componentLibraryUsageProvider must close only over pageService",
	);
	assert.match(surfaceSource, /usageRouteCacheRef/);
	assert.match(surfaceSource, /usageProviderInputsRef/);
});

test("host page.tsx skips redundant pages/resolve when key has not changed", () => {
	const hostPageSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/host/page.tsx",
	);

	assert.match(hostPageSource, /lastHydratedKeyRef/);
	assert.match(
		hostPageSource,
		/lastHydratedKeyRef\.current === hydrationKey/,
		"host page must early-return when the resolved page is already current",
	);
});

test("navigationSnapshotKey does not include resolvedPage content fingerprint", () => {
	const hostPageSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/host/page.tsx",
	);

	// `navigationSnapshotKey` is used as a React `key` on the Studio root.
	// If it incorporates the resolved page payload, every fresh resolve
	// remounts the entire Studio — cancelling all in-flight requests and
	// producing a flood of `(canceled)` `pages/resolve` calls on load.
	assert.doesNotMatch(
		hostPageSource,
		/navigationSnapshotKey\s*=[^;]*resolvedPageFingerprint/,
		"navigationSnapshotKey must not include resolvedPage content (would force full Studio remount on every resolve)",
	);
	assert.doesNotMatch(
		hostPageSource,
		/const\s+resolvedPageFingerprint\s*=/,
		"the resolvedPageFingerprint memo must not exist — it has no other consumers",
	);
});

test("public and admin routes delegate reusable decisions to photon-nextjs", () => {
	const publicRouteSource = readSource(
		"nextjs/src/application/photon/routes/public-route.tsx",
	);
	const adminRouteSource = readSource(
		"nextjs/src/application/photon/routes/admin-route.tsx",
	);
	const serverAppSource = readSource(
		"nextjs/src/application/photon/runtime/server-app.ts",
	);
	const publicActionSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/server/public-route-context.ts",
	);
	const adminActionSource = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/server/admin-route-context.ts",
	);

	assert.match(publicRouteSource, /renderPublicPhotonRoute/);
	assert.match(adminRouteSource, /renderPhotonAdminRoute/);
	assert.match(publicRouteSource, /createPublicRoute/);
	assert.match(adminRouteSource, /createAdminRoute/);
	assert.match(publicActionSource, /shouldRouteToPhotonAdminIntent/);
	assert.match(adminActionSource, /login-required/);
});
