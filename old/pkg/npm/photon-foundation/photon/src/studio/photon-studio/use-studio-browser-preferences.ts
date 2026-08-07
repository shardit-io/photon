"use client";

import { useEffect, useState } from "react";
import type { PhotonMode, PhotonStudioSurfaceMode } from "../../types";
import { parsePhotonStudioUrlState } from "../../helpers/studio-url-state";
import {
	getStudioStorageItem,
	setStudioStorageItem,
} from "./studio-browser-storage";
import { writePhotonStudioUiStateCookiePatch } from "./studio-ui-state";

export type StudioSurfaceMode = PhotonStudioSurfaceMode;

type UseStudioBrowserPreferencesInput = {
	isAdmin: boolean;
	mode: PhotonMode;
	setMode: (mode: PhotonMode) => void;
	preferenceScopeKey: string;
	hydrateModePreference: boolean;
	initialBuilderSurfaceMode?: StudioSurfaceMode;
	onManualSave: () => void;
};

const isPersistedMode = (value: string | null): value is PhotonMode =>
	value === "preview" || value === "content" || value === "builder";

export const resolveStudioBrowserPreferenceStorageKeys = (
	preferenceScopeKey: string,
) => ({
	modeStorageKey: `${preferenceScopeKey}:mode`,
	builderSurfaceStorageKey: `${preferenceScopeKey}:builder-surface`,
});

export const loadStudioModePreference = async ({
	isAdmin,
	hydrateModePreference,
	mode,
	search,
	storageKey,
	readStorage = getStudioStorageItem,
}: {
	isAdmin: boolean;
	hydrateModePreference: boolean;
	mode: PhotonMode;
	search: string;
	storageKey: string;
	readStorage?: typeof getStudioStorageItem;
}) => {
	if (!hydrateModePreference) {
		return {
			preferredMode: null,
		};
	}

	const queryMode = new URLSearchParams(search).get("mode");
	const storedMode = await readStorage<PhotonMode>(storageKey, {
		parseLegacy: (rawValue) => (isPersistedMode(rawValue) ? rawValue : null),
		serializeLegacy: (persistedMode) => persistedMode,
	});
	const preferredMode = isPersistedMode(queryMode) ? queryMode : storedMode;

	return {
		preferredMode:
			isAdmin && isPersistedMode(preferredMode) && preferredMode !== mode
				? preferredMode
				: null,
	};
};

export const persistStudioModePreference = async ({
	isAdmin,
	hydrated,
	mode,
	storageKey,
	writeStorage = setStudioStorageItem,
}: {
	isAdmin: boolean;
	hydrated: boolean;
	mode: PhotonMode;
	storageKey: string;
	writeStorage?: typeof setStudioStorageItem;
}) => {
	if (!isAdmin || !hydrated) {
		return;
	}

	await writeStorage(storageKey, mode, {
		serializeLegacy: (persistedMode) => persistedMode,
	});
};

export const loadStudioBuilderSurfacePreference = async ({
	isAdmin,
	builderSurfaceMode,
	search = "",
}: {
	isAdmin: boolean;
	builderSurfaceMode: StudioSurfaceMode;
	search?: string;
}) => {
	const querySurfaceMode = parsePhotonStudioUrlState(search).builderSurface;
	const preferredSurfaceMode = querySurfaceMode ?? builderSurfaceMode;

	return {
		builderSurfaceMode:
			isAdmin && preferredSurfaceMode !== builderSurfaceMode
				? preferredSurfaceMode
				: builderSurfaceMode,
	};
};

export const persistStudioBuilderSurfacePreference = async ({
	isAdmin,
	hydrated,
	builderSurfaceMode,
	storageKey,
	writeStorage = setStudioStorageItem,
}: {
	isAdmin: boolean;
	hydrated: boolean;
	builderSurfaceMode: StudioSurfaceMode;
	storageKey: string;
	writeStorage?: typeof setStudioStorageItem;
}) => {
	if (!isAdmin || !hydrated) {
		return;
	}

	await writeStorage(storageKey, builderSurfaceMode, {
		serializeLegacy: (persistedMode) => persistedMode,
	});
};

type StudioManualSaveShortcutEvent = Pick<
	KeyboardEvent,
	| "key"
	| "code"
	| "ctrlKey"
	| "metaKey"
	| "altKey"
	| "shiftKey"
	| "preventDefault"
>;

export const isStudioManualSaveShortcut = (
	event: StudioManualSaveShortcutEvent,
) => {
	const key = typeof event.key === "string" ? event.key.toLowerCase() : "";
	const code = typeof event.code === "string" ? event.code : "";

	return (
		(code === "KeyS" || key === "s") &&
		(event.ctrlKey || event.metaKey) &&
		!event.altKey &&
		!event.shiftKey
	);
};

type StudioManualSaveShortcutTarget = Pick<
	Window,
	"addEventListener" | "removeEventListener"
>;

export const registerStudioManualSaveShortcut = ({
	isAdmin,
	target,
	onManualSave,
}: {
	isAdmin: boolean;
	target: StudioManualSaveShortcutTarget;
	onManualSave: () => void;
}) => {
	if (!isAdmin) {
		return () => undefined;
	}

	const handleKeyDown = (event: Event) => {
		const keyboardEvent = event as KeyboardEvent;

		if (!isStudioManualSaveShortcut(keyboardEvent)) {
			return;
		}

		keyboardEvent.preventDefault();
		onManualSave();
	};

	target.addEventListener("keydown", handleKeyDown);
	return () => target.removeEventListener("keydown", handleKeyDown);
};

export const useStudioBrowserPreferences = ({
	isAdmin,
	mode,
	setMode,
	preferenceScopeKey,
	hydrateModePreference,
	initialBuilderSurfaceMode = "canvas",
	onManualSave,
}: UseStudioBrowserPreferencesInput) => {
	const [modePreferenceHydrated, setModePreferenceHydrated] = useState(false);
	const [builderSurfaceMode, setBuilderSurfaceMode] =
		useState<StudioSurfaceMode>(initialBuilderSurfaceMode);
	const [
		builderSurfacePreferenceHydrated,
		setBuilderSurfacePreferenceHydrated,
	] = useState(false);
	const { modeStorageKey, builderSurfaceStorageKey } =
		resolveStudioBrowserPreferenceStorageKeys(preferenceScopeKey);

	useEffect(() => {
		if (typeof window === "undefined") {
			return;
		}

		let cancelled = false;

		void (async () => {
			const { preferredMode } = await loadStudioModePreference({
				isAdmin,
				hydrateModePreference,
				mode,
				search: window.location.search,
				storageKey: modeStorageKey,
			});

			if (!cancelled && preferredMode) {
				setMode(preferredMode);
			}

			if (!cancelled) {
				setModePreferenceHydrated(true);
			}
		})();

		return () => {
			cancelled = true;
		};
	}, [hydrateModePreference, isAdmin, modeStorageKey, setMode]);

	useEffect(() => {
		if (typeof window === "undefined" || !isAdmin || !modePreferenceHydrated) {
			return;
		}

		void persistStudioModePreference({
			isAdmin,
			hydrated: modePreferenceHydrated,
			mode,
			storageKey: modeStorageKey,
		});
	}, [isAdmin, mode, modePreferenceHydrated, modeStorageKey]);

	useEffect(() => {
		if (typeof window === "undefined") {
			return;
		}

		const preferredBuilderSurfaceMode = parsePhotonStudioUrlState(
			window.location.search,
		).builderSurface;

		if (
			preferredBuilderSurfaceMode &&
			preferredBuilderSurfaceMode !== builderSurfaceMode
		) {
			setBuilderSurfaceMode(preferredBuilderSurfaceMode);
		}

		setBuilderSurfacePreferenceHydrated(true);
	}, [builderSurfaceMode, isAdmin]);

	useEffect(() => {
		if (
			typeof window === "undefined" ||
			!isAdmin ||
			!builderSurfacePreferenceHydrated
		) {
			return;
		}

		void persistStudioBuilderSurfacePreference({
			isAdmin,
			hydrated: builderSurfacePreferenceHydrated,
			builderSurfaceMode,
			storageKey: builderSurfaceStorageKey,
		});

		document.cookie = writePhotonStudioUiStateCookiePatch({
			scopeKey: preferenceScopeKey,
			cookieHeader: document.cookie,
			patch: {
				builderSurfaceMode,
			},
		});
	}, [
		builderSurfaceMode,
		builderSurfacePreferenceHydrated,
		builderSurfaceStorageKey,
		isAdmin,
		preferenceScopeKey,
	]);

	useEffect(() => {
		if (typeof window === "undefined" || !isAdmin) {
			return;
		}

		return registerStudioManualSaveShortcut({
			isAdmin,
			target: window,
			onManualSave,
		});
	}, [isAdmin, onManualSave]);

	return {
		builderSurfaceMode,
		setBuilderSurfaceMode,
	};
};
