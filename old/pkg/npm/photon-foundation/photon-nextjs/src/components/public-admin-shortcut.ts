"use client";

import { useEffect } from "react";

export const PHOTON_PUBLIC_ADMIN_SHORTCUT_LABEL = "Alt+A";

export type PhotonPublicAdminShortcutMode = "preview" | "content" | "builder";

export type PhotonPublicAdminShortcutRouter = {
	push: (href: string, options: { locale: string }) => void;
};

export type BuildPhotonPublicAdminHrefInput = {
	currentPath: string;
	search?: string;
	mode?: PhotonPublicAdminShortcutMode;
	adminPathPrefix?: string;
	modeQueryKey?: string;
};

export type PhotonPublicAdminShortcutInput = {
	enabled?: boolean;
	currentPath: string;
	routeLocale: string;
	router: PhotonPublicAdminShortcutRouter;
	mode?: PhotonPublicAdminShortcutMode;
	getSearch?: () => string;
	adminPathPrefix?: string;
	modeQueryKey?: string;
};

const normalizeAbsolutePath = (path: string) => {
	const trimmed = path.trim();

	if (!trimmed || trimmed === "/") {
		return "/";
	}

	return trimmed.startsWith("/") ? trimmed : `/${trimmed}`;
};

const isEditableShortcutTarget = (target: EventTarget | null) => {
	if (typeof HTMLElement === "undefined") {
		if (!target || typeof target !== "object") {
			return false;
		}

		const candidate = target as {
			tagName?: string;
			isContentEditable?: boolean;
			closest?: (selector: string) => unknown;
		};

		if (candidate.isContentEditable) {
			return true;
		}

		const tagName = candidate.tagName?.toLowerCase();

		return (
			tagName === "input" ||
			tagName === "textarea" ||
			tagName === "select" ||
			Boolean(candidate.closest?.("[contenteditable='true']"))
		);
	}

	if (!(target instanceof HTMLElement)) {
		return false;
	}

	const tagName = target.tagName.toLowerCase();

	return (
		target.isContentEditable ||
		tagName === "input" ||
		tagName === "textarea" ||
		tagName === "select" ||
		Boolean(target.closest("[contenteditable='true']"))
	);
};

export const shouldOpenPhotonAdminFromShortcut = (event: KeyboardEvent) => {
	const key = typeof event.key === "string" ? event.key.toLowerCase() : "";
	const code = typeof event.code === "string" ? event.code.toLowerCase() : "";

	return (
		event.altKey &&
		!event.ctrlKey &&
		!event.metaKey &&
		!event.shiftKey &&
		!event.repeat &&
		!isEditableShortcutTarget(event.target) &&
		(key === "a" || code === "keya")
	);
};

export const buildPhotonPublicAdminHref = ({
	currentPath,
	search = "",
	mode = "builder",
	adminPathPrefix = "/photon-admin",
	modeQueryKey = "mode",
}: BuildPhotonPublicAdminHrefInput) => {
	const normalizedPath = normalizeAbsolutePath(currentPath);
	const normalizedPrefix = normalizeAbsolutePath(adminPathPrefix);
	const adminPath =
		normalizedPath === "/"
			? normalizedPrefix
			: `${normalizedPrefix}${normalizedPath}`;
	const params = new URLSearchParams(
		search.startsWith("?") ? search.slice(1) : search,
	);

	params.set(modeQueryKey, mode);

	const query = params.toString();

	return `${adminPath}${query ? `?${query}` : ""}`;
};

export const usePhotonPublicAdminShortcut = ({
	enabled = true,
	currentPath,
	routeLocale,
	router,
	mode = "builder",
	getSearch,
	adminPathPrefix,
	modeQueryKey,
}: PhotonPublicAdminShortcutInput) => {
	useEffect(() => {
		if (!enabled || typeof window === "undefined") {
			return;
		}

		const handleKeyDown = (event: KeyboardEvent) => {
			if (!shouldOpenPhotonAdminFromShortcut(event)) {
				return;
			}

			event.preventDefault();
			router.push(
				buildPhotonPublicAdminHref({
					currentPath,
					search: getSearch?.() ?? window.location.search,
					mode,
					adminPathPrefix,
					modeQueryKey,
				}),
				{ locale: routeLocale },
			);
		};

		window.addEventListener("keydown", handleKeyDown);
		return () => window.removeEventListener("keydown", handleKeyDown);
	}, [
		adminPathPrefix,
		currentPath,
		enabled,
		getSearch,
		mode,
		modeQueryKey,
		routeLocale,
		router,
	]);
};
