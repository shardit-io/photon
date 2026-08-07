import assert from "node:assert/strict";
import test from "node:test";
import { resolvePhotonPublicRouteAction } from "./public-route-context";

const renderableContext = {
	currentPath: "/",
	resolvedPath: "/",
	contentLocale: "en",
	authState: null,
	isAuthenticated: false,
	access: { canManage: false } as ReturnType<
		typeof import("@init/photon/sdk").resolvePhotonAccess
	>,
	resolvedPage: {
		page: { route: "/", isDynamic: false, navigationRoute: "/" },
		site: {
			settings: {
				locales: {
					items: [
						{ code: "ru", status: "active" },
						{ code: "en", status: "inactive" },
						{ code: "kk", status: "draft" },
					],
				},
			},
		},
	} as unknown as NonNullable<unknown>,
};

const baseInput = {
	path: undefined,
	searchParams: {},
};

test("inactive locale is rendered as not-found for public visitors", () => {
	const action = resolvePhotonPublicRouteAction({
		...baseInput,
		routeLocale: "en",
		context: renderableContext as never,
	});

	assert.equal(action.type, "render");
	assert.equal(
		(action as { type: "render"; context: { isNotFound?: boolean } }).context
			.isNotFound,
		true,
	);
});

test("draft locale is rendered as not-found for public visitors", () => {
	const action = resolvePhotonPublicRouteAction({
		...baseInput,
		routeLocale: "kk",
		context: renderableContext as never,
	});

	assert.equal(action.type, "render");
	assert.equal(
		(action as { type: "render"; context: { isNotFound?: boolean } }).context
			.isNotFound,
		true,
	);
});

test("active locale renders normally for public visitors", () => {
	const action = resolvePhotonPublicRouteAction({
		...baseInput,
		routeLocale: "ru",
		context: renderableContext as never,
	});

	assert.equal(action.type, "render");
	assert.equal(
		(action as { type: "render"; context: { isNotFound?: boolean } }).context
			.isNotFound,
		undefined,
	);
});

test("admins bypass inactive-locale guard", () => {
	const adminContext = {
		...renderableContext,
		isAuthenticated: true,
		access: { canManage: true } as never,
	};

	const action = resolvePhotonPublicRouteAction({
		...baseInput,
		routeLocale: "en",
		context: adminContext as never,
	});

	assert.equal(action.type, "render");
	assert.equal(
		(action as { type: "render"; context: { isNotFound?: boolean } }).context
			.isNotFound,
		undefined,
	);
});

test("missing locale list defaults to all-allowed", () => {
	const looseContext = {
		...renderableContext,
		resolvedPage: {
			...renderableContext.resolvedPage,
			site: { settings: {} },
		},
	};

	const action = resolvePhotonPublicRouteAction({
		...baseInput,
		routeLocale: "en",
		context: looseContext as never,
	});

	assert.equal(action.type, "render");
	assert.equal(
		(action as { type: "render"; context: { isNotFound?: boolean } }).context
			.isNotFound,
		undefined,
	);
});

test("not-found context (synthesised) is rendered with site shell", () => {
	const notFoundContext = {
		...renderableContext,
		isNotFound: true,
		currentPath: "/missing-path",
		resolvedPath: "/missing-path",
	};

	const action = resolvePhotonPublicRouteAction({
		...baseInput,
		routeLocale: "ru",
		context: notFoundContext as never,
	});

	assert.equal(action.type, "render");
	assert.equal(
		(action as { type: "render"; context: { isNotFound?: boolean } }).context
			.isNotFound,
		true,
	);
});

test("null resolvedPage falls through to not-found", () => {
	const nullContext = {
		...renderableContext,
		resolvedPage: null,
	};

	const action = resolvePhotonPublicRouteAction({
		...baseInput,
		routeLocale: "ru",
		context: nullContext as never,
	});

	assert.equal(action.type, "not-found");
});
