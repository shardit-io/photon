import assert from "node:assert/strict";
import path from "node:path";
import test from "node:test";
import { fileURLToPath, pathToFileURL } from "node:url";

const currentDir = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(currentDir, "../..");
const modulePath = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon-nextjs/src/host/workspace-shortcuts.ts",
);
const publicAdminShortcutModulePath = path.resolve(
	repoRoot,
	"nextjs/node_modules/@init/photon-nextjs/src/components/public-admin-shortcut.ts",
);

type WorkspaceShortcutsModule =
	typeof import("../../nextjs/node_modules/@init/photon-nextjs/src/host/workspace-shortcuts.ts");
type PublicAdminShortcutModule =
	typeof import("../../nextjs/node_modules/@init/photon-nextjs/src/components/public-admin-shortcut.ts");

const loadModule = async () =>
	import(pathToFileURL(modulePath).href) as Promise<WorkspaceShortcutsModule>;
const loadPublicAdminShortcutModule = async () =>
	import(
		pathToFileURL(publicAdminShortcutModulePath).href
	) as Promise<PublicAdminShortcutModule>;

const createKeyboardEvent = (
	key: string,
	init?: Partial<KeyboardEvent> & { target?: EventTarget | null },
) =>
	({
		key,
		ctrlKey: false,
		metaKey: false,
		shiftKey: false,
		altKey: false,
		target: null,
		...init,
	}) as KeyboardEvent;

test("shortcut resolver maps workspace toggle and mode changes", async () => {
	const { resolveWorkspaceShortcutAction } = await loadModule();

	assert.deepEqual(
		resolveWorkspaceShortcutAction(
			createKeyboardEvent(".", { ctrlKey: true, shiftKey: true }),
		),
		{ kind: "toggle-workspace" },
	);
	assert.deepEqual(
		resolveWorkspaceShortcutAction(
			createKeyboardEvent("2", { metaKey: true, shiftKey: true }),
		),
		{ kind: "set-mode", mode: "content" },
	);
	assert.deepEqual(
		resolveWorkspaceShortcutAction(
			createKeyboardEvent("3", { ctrlKey: true, shiftKey: true }),
		),
		{ kind: "set-mode", mode: "builder" },
	);
	assert.equal(
		resolveWorkspaceShortcutAction(
			createKeyboardEvent("w", { ctrlKey: true, shiftKey: true }),
		),
		null,
	);
});

test("shortcut resolver ignores editable targets and incomplete modifiers", async () => {
	const { resolveWorkspaceShortcutAction } = await loadModule();
	const input = {
		tagName: "INPUT",
		isContentEditable: false,
		closest: () => null,
	};

	assert.equal(
		resolveWorkspaceShortcutAction(
			createKeyboardEvent("w", {
				ctrlKey: true,
				shiftKey: true,
				target: input,
			}),
		),
		null,
	);
	assert.equal(
		resolveWorkspaceShortcutAction(createKeyboardEvent("w", { ctrlKey: true })),
		null,
	);
});

test("public admin shortcut helper maps Alt+A to current admin route", async () => {
	const { buildPhotonPublicAdminHref, shouldOpenPhotonAdminFromShortcut } =
		await loadPublicAdminShortcutModule();

	assert.equal(
		buildPhotonPublicAdminHref({
			currentPath: "/news/current-news-entry",
			search: "?photonProfile=profile-1&photonBranch=main",
		}),
		"/photon-admin/news/current-news-entry?photonProfile=profile-1&photonBranch=main&mode=builder",
	);
	assert.equal(
		buildPhotonPublicAdminHref({
			currentPath: "/",
			search: "?mode=preview",
		}),
		"/photon-admin?mode=builder",
	);
	assert.equal(
		buildPhotonPublicAdminHref({
			currentPath: "/catalog",
			search: "?workspace=summer-2026",
			adminPathPrefix: "/photon",
			modeQueryKey: "surfaceMode",
		}),
		"/photon/catalog?workspace=summer-2026&surfaceMode=builder",
	);
	assert.equal(
		shouldOpenPhotonAdminFromShortcut(
			createKeyboardEvent("a", { altKey: true }),
		),
		true,
	);
	assert.equal(
		shouldOpenPhotonAdminFromShortcut(
			createKeyboardEvent("a", {
				altKey: true,
				target: {
					tagName: "INPUT",
					isContentEditable: false,
					closest: () => null,
				},
			}),
		),
		false,
	);
});
