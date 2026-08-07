import assert from "node:assert/strict";
import test from "node:test";
import {
	DEFAULT_PHOTON_STUDIO_SIDEBARS_STATE,
	parsePhotonStudioUiStateCookie,
	resolvePhotonStudioInitialUiState,
	writePhotonStudioUiStateCookiePatch,
} from "./studio-ui-state";

test("studio ui cookie is ignored when the scope key does not match", () => {
	const cookieHeader = [
		"other=value",
		`photon_studio_ui=${encodeURIComponent(
			JSON.stringify({
				scopeKey: "other-scope",
				builderSurfaceMode: "settings",
			}),
		)}`,
	].join("; ");

	assert.equal(
		parsePhotonStudioUiStateCookie({
			cookieHeader,
			scopeKey: "expected-scope",
		}),
		null,
	);
});

test("studio ui cookie returns normalized builder surface and sidebar state", () => {
	const cookieHeader = `photon_studio_ui=${encodeURIComponent(
		JSON.stringify({
			scopeKey: "expected-scope",
			builderSurfaceMode: "surfaces",
			sidebars: {
				leftWidth: 120,
				rightWidth: 999,
				leftCollapsed: true,
				rightCollapsed: false,
			},
		}),
	)}`;

	assert.deepEqual(
		parsePhotonStudioUiStateCookie({
			cookieHeader,
			scopeKey: "expected-scope",
		}),
		{
			builderSurfaceMode: "interactions",
			sidebars: {
				leftWidth: 264,
				rightWidth: 560,
				leftCollapsed: true,
				rightCollapsed: false,
			},
		},
	);
});

test("studio ui cookie patch merges with the current cookie payload", () => {
	const existingCookie = `photon_studio_ui=${encodeURIComponent(
		JSON.stringify({
			scopeKey: "scope-a",
			builderSurfaceMode: "canvas",
			sidebars: {
				leftWidth: 320,
				rightWidth: 380,
				leftCollapsed: false,
				rightCollapsed: true,
			},
		}),
	)}`;

	const cookie = writePhotonStudioUiStateCookiePatch({
		scopeKey: "scope-a",
		cookieHeader: existingCookie,
		patch: {
			builderSurfaceMode: "settings",
		},
	});
	const value = decodeURIComponent(
		cookie.slice("photon_studio_ui=".length, cookie.indexOf("; Path=/")),
	);

	assert.deepEqual(JSON.parse(value), {
		scopeKey: "scope-a",
		builderSurfaceMode: "settings",
		sidebars: {
			leftWidth: 320,
			rightWidth: 380,
			leftCollapsed: false,
			rightCollapsed: true,
		},
	});
});

test("initial studio ui state falls back to the server-stable defaults", () => {
	assert.deepEqual(resolvePhotonStudioInitialUiState({}), {
		builderSurfaceMode: "canvas",
		sidebars: DEFAULT_PHOTON_STUDIO_SIDEBARS_STATE,
	});
});
