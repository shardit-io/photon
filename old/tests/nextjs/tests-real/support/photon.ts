import type { Page } from "@playwright/test";
import { expect } from "./test";

const saveButtonName =
	/Draft pending|Sync pending|Saved|Synced|Builder synced|Saving/;
export const editingModeTrigger = (page: Page) =>
	page.getByTestId("photon-editor-dock").getByRole("button", {
		name: "Editing mode",
	});

export const gotoWebsite = async (
	page: Page,
	path = "/en",
	searchParams?: URLSearchParams,
) => {
	const query = new URLSearchParams(searchParams?.toString() ?? "");
	query.set("e2e", String(Date.now()));
	const href = query.toString() ? `${path}?${query}` : path;

	await page.goto(href, { waitUntil: "domcontentloaded" });
};

export const switchModeViaTopPanel = async (
	page: Page,
	mode: "Preview" | "Content" | "Builder",
) => {
	const trigger = editingModeTrigger(page);
	const modes = ["Preview", "Content", "Builder"] as const;
	const menuItem = page
		.locator('[role="menuitemradio"]')
		.filter({
			hasText: new RegExp(`^\\s*${mode}\\s*$`, "i"),
		})
		.first();
	const resolveActiveModeLabel = async () => {
		for (const currentMode of modes) {
			if (
				await trigger
					.getByText(currentMode, { exact: true })
					.isVisible()
					.catch(() => false)
			) {
				return currentMode;
			}
		}

		return "Preview";
	};
	await page.waitForTimeout(2500);

	for (let attempt = 0; attempt < 3; attempt += 1) {
		await expect(trigger).toBeVisible();
		await page.keyboard.press("Escape").catch(() => {});
		await trigger.click({ force: true });
		await expect(page.locator('[role="menuitemradio"]')).toHaveCount(3);
		await expect(menuItem).toBeVisible();
		await menuItem.click({ force: true });

		if (
			await expect
				.poll(resolveActiveModeLabel, {
					timeout: 5_000,
					message: `active editing mode should become ${mode}`,
				})
				.toBe(mode)
				.then(() => true)
				.catch(() => false)
		) {
			return;
		}

		if (attempt === 2) {
			throw new Error(`Unable to switch editing mode to ${mode}`);
		}
	}
};

export const expectModeQuery = async (
	page: Page,
	mode: null | "preview" | "content" | "builder",
) => {
	await expect
		.poll(() => new URL(page.url()).searchParams.get("mode"))
		.toBe(mode);
};

export const dispatchModeShortcut = async (
	page: Page,
	key: "1" | "2" | "3",
) => {
	await page.evaluate(() => {
		if (document.activeElement instanceof HTMLElement) {
			document.activeElement.blur();
		}
		document.body.focus();
	});
	await page.keyboard.press(`Control+Shift+${key}`);
	await page.evaluate((shortcutKey) => {
		const code = `Digit${shortcutKey}`;
		const shifted = shortcutKey === "1" ? "!" : shortcutKey === "2" ? "@" : "#";
		window.dispatchEvent(
			new KeyboardEvent("keydown", {
				key: shortcutKey,
				code,
				ctrlKey: true,
				shiftKey: true,
				bubbles: true,
			}),
		);
		window.dispatchEvent(
			new KeyboardEvent("keydown", {
				key: shifted,
				code,
				ctrlKey: true,
				shiftKey: true,
				bubbles: true,
			}),
		);
	}, key);
};

export const dispatchWorkspaceShortcut = async (page: Page) => {
	await page.evaluate(() => {
		if (document.activeElement instanceof HTMLElement) {
			document.activeElement.blur();
		}
		document.body.focus();
	});
	await page.keyboard.press("Control+Shift+.");
};

const seedBuilderSurfacePreference = async (
	page: Page,
	mode: "canvas" | "settings" | "surfaces",
) => {
	await page.evaluate(async (nextMode) => {
		const locale =
			document.documentElement.lang.trim().toLowerCase() ||
			window.location.pathname.split("/").filter(Boolean)[0] ||
			"default";
		const candidates = new Set<string>(
			Object.keys(window.localStorage).filter((key) =>
				key.endsWith(":builder-surface"),
			),
		);
		const indexedDbKeys = await new Promise<string[]>((resolve) => {
			const request = window.indexedDB.open("photon-studio", 1);

			request.onerror = () => resolve([]);
			request.onsuccess = () => {
				const database = request.result;

				if (!database.objectStoreNames.contains("values")) {
					database.close();
					resolve([]);
					return;
				}

				const transaction = database.transaction("values", "readonly");
				const store = transaction.objectStore("values");
				const getKeys = store.getAllKeys();

				getKeys.onerror = () => {
					database.close();
					resolve([]);
				};
				getKeys.onsuccess = () => {
					database.close();
					resolve(
						getKeys.result.filter(
							(key): key is string =>
								typeof key === "string" && key.endsWith(":builder-surface"),
						),
					);
				};
			};
		});

		for (const key of indexedDbKeys) {
			candidates.add(key);
		}

		const registerPath = (candidatePath: string) => {
			const normalizedPath = candidatePath.trim();

			if (!normalizedPath || normalizedPath === "/") {
				candidates.add(`photon:draft:${locale}:home:builder-surface`);
				return;
			}

			candidates.add(
				`photon:draft:${locale}:${normalizedPath
					.replace(/^\/+/, "")
					.replace(/\/+$/, "")
					.replace(/[^a-zA-Z0-9/-]+/g, "-")}:builder-surface`,
			);
		};

		if (candidates.size === 0) {
			registerPath(window.location.pathname);

			const pathSegments = window.location.pathname.split("/").filter(Boolean);

			if (pathSegments[0]?.toLowerCase() === locale) {
				registerPath(`/${pathSegments.slice(1).join("/")}`);
			}
		}

		for (const key of candidates) {
			window.localStorage.setItem(key, nextMode);
		}

		await new Promise<void>((resolve, reject) => {
			const request = window.indexedDB.open("photon-studio", 1);

			request.onupgradeneeded = () => {
				const database = request.result;

				if (!database.objectStoreNames.contains("values")) {
					database.createObjectStore("values");
				}
			};
			request.onerror = () => reject(request.error);
			request.onsuccess = () => {
				const database = request.result;
				const transaction = database.transaction("values", "readwrite");
				const store = transaction.objectStore("values");

				for (const key of candidates) {
					store.put(nextMode, key);
				}

				transaction.oncomplete = () => {
					database.close();
					resolve();
				};
				transaction.onerror = () => reject(transaction.error);
				transaction.onabort = () => reject(transaction.error);
			};
		});
	}, mode);
};

export const enableAutosave = async (page: Page) => {
	await page.evaluate(() => {
		window.localStorage.setItem("photon:autosave-enabled", "true");
	});
};

export const waitForAutosaveSync = async (page: Page) => {
	const saveButton = page.getByRole("button", {
		name: saveButtonName,
	});
	await expect(saveButton).toBeVisible();
	await page.mouse.click(24, 200);
	await expect(saveButton).toHaveText(/Synced|Builder synced/, {
		timeout: 15000,
	});
};

export const editableField = (page: Page, path: string) =>
	page.locator(`[data-photon-search-target="${path}"]`);

	export const activateEditableTextInput = async (
	page: Page,
	path: string | string[],
) => {
	const paths = Array.isArray(path) ? path : [path];
	let field = editableField(page, paths[0]).first();

	for (const candidatePath of paths) {
		const candidateField = editableField(page, candidatePath).first();
		if (await candidateField.isVisible().catch(() => false)) {
			field = candidateField;
			break;
		}
	}

	await expect(field).toBeVisible();

	const input = field
		.locator(
			"input, textarea, [contenteditable='true'], [contenteditable=''], [role='textbox']",
		)
		.first();

	for (let attempt = 0; attempt < 4; attempt += 1) {
		await field.click({ noWaitAfter: true });

		if (await input.isVisible({ timeout: 3_000 }).catch(() => false)) {
			return input;
		}

		await page.waitForTimeout(250);
	}

	await expect(input).toBeVisible();

	return input;
};

export const saveDocument = async (page: Page) => {
	const saveButton = page.getByRole("button", {
		name: saveButtonName,
	});
	await expect(saveButton).toBeVisible();

	// Commit any active inline field before saving, otherwise the blur can
	// enqueue one more draft change after the manual save has already started.
	await page.mouse.click(24, 200);

	for (let attempt = 0; attempt < 2; attempt += 1) {
		await saveButton.click();

		try {
			await expect(saveButton).toHaveText(/Saved|Synced|Builder synced/, {
				timeout: 7000,
			});
			return;
		} catch (error) {
			if (attempt === 1) {
				throw error;
			}

			await page.mouse.click(24, 200);
		}
	}
};

export const openWorkspacePanel = async (page: Page) => {
	const panel = page.locator('[data-testid="photon-workspace-panel"]');
	const toggle = page.getByTestId("photon-workspace-toggle");

	if (await panel.isVisible().catch(() => false)) {
		return panel;
	}

	for (const trigger of [
		async () => {
			if (await toggle.isVisible().catch(() => false)) {
				await toggle.click({ force: true });
			}
		},
		async () => {
			if (await toggle.isVisible().catch(() => false)) {
				await toggle.focus();
				await toggle.press("Enter");
			}
		},
		() => dispatchWorkspaceShortcut(page),
	]) {
		await trigger();

		if (await panel.isVisible({ timeout: 5_000 }).catch(() => false)) {
			return panel;
		}
	}

	await expect(panel).toBeVisible();

	return panel;
};

export const openBuilderSettingsSurface = async (page: Page) => {
	const settingsSurface = page.getByTestId("photon-page-settings-surface");

	if (await settingsSurface.isVisible().catch(() => false)) {
		return settingsSurface;
	}

	const settingsToggle = page
		.getByTestId("photon-canvas-surface-mode-settings")
		.first();
	await expect(settingsToggle).toBeVisible();

	for (const trigger of [
		() => settingsToggle.click({ force: true }),
		() =>
			settingsToggle.evaluate((element) => {
				if (element instanceof HTMLElement) {
					element.click();
				}
			}),
	]) {
		await trigger();

		if (await settingsSurface.isVisible().catch(() => false)) {
			return settingsSurface;
		}
	}

	await seedBuilderSurfacePreference(page, "settings");
	await page.reload({ waitUntil: "domcontentloaded" });

	if (await settingsSurface.isVisible().catch(() => false)) {
		return settingsSurface;
	}

	await expect(settingsSurface).toBeVisible();

	return settingsSurface;
};

export const openBuilderSurfacesSurface = async (page: Page) => {
	const surfacesSurface = page.getByTestId("photon-interaction-surfaces-surface");

	if (await surfacesSurface.isVisible().catch(() => false)) {
		return surfacesSurface;
	}

	const surfacesToggle = page
		.getByTestId("photon-canvas-surface-mode-interactions")
		.first();
	await expect(surfacesToggle).toBeVisible();

	for (const trigger of [
		() => surfacesToggle.click({ force: true }),
		() =>
			surfacesToggle.evaluate((element) => {
				if (element instanceof HTMLElement) {
					element.click();
				}
			}),
	]) {
		await trigger();

		if (await surfacesSurface.isVisible().catch(() => false)) {
			return surfacesSurface;
		}
	}

	await seedBuilderSurfacePreference(page, "interactions");
	await page.reload({ waitUntil: "domcontentloaded" });

	if (await surfacesSurface.isVisible().catch(() => false)) {
		return surfacesSurface;
	}

	await expect(surfacesSurface).toBeVisible();

	return surfacesSurface;
};

export const openSiteWorkspaceSettingsTab = async (page: Page) => {
	await openBuilderSettingsSurface(page);
	await page.getByTestId("photon-settings-tab-site").click();
	const workspaceSubtab = page.getByTestId(
		"photon-site-settings-subtab-workspace",
	);
	await expect(workspaceSubtab).toBeVisible();
	await workspaceSubtab.click();
	const workspacePanel = page.getByTestId(
		"photon-site-settings-panel-workspace",
	);
	await expect(workspacePanel).toBeVisible();

	return workspacePanel;
};

export const closeWorkspacePanel = async (page: Page) => {
	const panel = page.locator('[data-testid="photon-workspace-panel"]');

	if (!(await panel.isVisible().catch(() => false))) {
		return;
	}

	const toggle = page.getByTestId("photon-workspace-toggle");
	if (await toggle.isVisible().catch(() => false)) {
		await toggle.click({ force: true });
		await expect(panel).toBeHidden();
		return;
	}

	const closeButton = page.getByRole("button", {
		name: "Close workspace panel",
	});
	if (await closeButton.isVisible().catch(() => false)) {
		await closeButton.click({ force: true });
		await expect(panel).toBeHidden();
		return;
	}
};
