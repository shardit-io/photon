"use client";

import type { PointerEvent as ReactPointerEvent } from "react";
import { useEffect, useMemo, useState } from "react";
import {
	clampWorkspacePanelRect,
	createDefaultWorkspacePanelRect,
	getWorkspacePanelViewport,
	moveWorkspacePanelRect,
	resizeWorkspacePanelRect,
	type WorkspacePanelRect,
	type WorkspacePanelResizeHandle,
} from "./workspace-panel-layout";

export * from "./workspace-panel-layout";

type UseFloatingWorkspacePanelInput = {
	storageKey: string;
	enabled: boolean;
	defaultOpen: boolean;
};

type PointerSnapshot = {
	pointerId: number;
	startX: number;
	startY: number;
	startRect: WorkspacePanelRect;
	mode: "drag" | "resize";
	handle?: WorkspacePanelResizeHandle;
};

const parseStoredBoolean = (rawValue: string | null, fallback: boolean) =>
	rawValue === "true" ? true : rawValue === "false" ? false : fallback;

const parseStoredRect = (
	rawValue: string | null,
): null | WorkspacePanelRect => {
	if (!rawValue) {
		return null;
	}

	try {
		const parsed = JSON.parse(rawValue) as Partial<WorkspacePanelRect>;

		if (
			typeof parsed.x !== "number" ||
			typeof parsed.y !== "number" ||
			typeof parsed.width !== "number" ||
			typeof parsed.height !== "number"
		) {
			return null;
		}

		return parsed as WorkspacePanelRect;
	} catch {
		return null;
	}
};

export const useFloatingWorkspacePanel = ({
	storageKey,
	enabled,
	defaultOpen,
}: UseFloatingWorkspacePanelInput) => {
	const layoutStorageKey = `${storageKey}:rect`;
	const openStorageKey = `${storageKey}:open`;
	const [isHydrated, setIsHydrated] = useState(false);
	const [isOpen, setIsOpen] = useState(defaultOpen);
	const [rect, setRect] = useState<WorkspacePanelRect>(() =>
		createDefaultWorkspacePanelRect(getWorkspacePanelViewport()),
	);
	const [pointerSnapshot, setPointerSnapshot] =
		useState<null | PointerSnapshot>(null);

	useEffect(() => {
		if (typeof window === "undefined") {
			return;
		}

		const viewport = getWorkspacePanelViewport();
		const storedRect = parseStoredRect(
			window.localStorage.getItem(layoutStorageKey),
		);
		const storedOpen = parseStoredBoolean(
			window.localStorage.getItem(openStorageKey),
			defaultOpen,
		);

		setRect(
			clampWorkspacePanelRect(
				storedRect ?? createDefaultWorkspacePanelRect(viewport),
				viewport,
			),
		);
		setIsOpen(storedOpen);
		setIsHydrated(true);
	}, [defaultOpen, enabled, layoutStorageKey, openStorageKey]);

	useEffect(() => {
		if (typeof window === "undefined" || !isHydrated) {
			return;
		}

		window.localStorage.setItem(layoutStorageKey, JSON.stringify(rect));
	}, [isHydrated, layoutStorageKey, rect]);

	useEffect(() => {
		if (typeof window === "undefined" || !isHydrated) {
			return;
		}

		window.localStorage.setItem(openStorageKey, String(isOpen));
	}, [isHydrated, isOpen, openStorageKey]);

	useEffect(() => {
		if (typeof window === "undefined") {
			return;
		}

		const handleResize = () =>
			setRect((current) =>
				clampWorkspacePanelRect(current, getWorkspacePanelViewport()),
			);

		window.addEventListener("resize", handleResize);
		return () => window.removeEventListener("resize", handleResize);
	}, []);

	useEffect(() => {
		if (!pointerSnapshot || typeof window === "undefined") {
			return;
		}

		const handlePointerMove = (event: PointerEvent) => {
			if (event.pointerId !== pointerSnapshot.pointerId) {
				return;
			}

			const deltaX = event.clientX - pointerSnapshot.startX;
			const deltaY = event.clientY - pointerSnapshot.startY;
			const viewport = getWorkspacePanelViewport();

			setRect(
				pointerSnapshot.mode === "drag"
					? moveWorkspacePanelRect(
							pointerSnapshot.startRect,
							viewport,
							deltaX,
							deltaY,
						)
					: resizeWorkspacePanelRect(
							pointerSnapshot.startRect,
							viewport,
							pointerSnapshot.handle ?? "se",
							deltaX,
							deltaY,
						),
			);
		};

		const handlePointerUp = (event: PointerEvent) => {
			if (event.pointerId === pointerSnapshot.pointerId) {
				setPointerSnapshot(null);
			}
		};

		window.addEventListener("pointermove", handlePointerMove);
		window.addEventListener("pointerup", handlePointerUp);
		window.addEventListener("pointercancel", handlePointerUp);

		return () => {
			window.removeEventListener("pointermove", handlePointerMove);
			window.removeEventListener("pointerup", handlePointerUp);
			window.removeEventListener("pointercancel", handlePointerUp);
		};
	}, [pointerSnapshot]);

	const beginDrag = (event: ReactPointerEvent<HTMLElement>) => {
		event.preventDefault();

		setPointerSnapshot({
			pointerId: event.pointerId,
			startX: event.clientX,
			startY: event.clientY,
			startRect: rect,
			mode: "drag",
		});
	};

	const beginResize =
		(handle: WorkspacePanelResizeHandle) =>
		(event: ReactPointerEvent<HTMLElement>) => {
			event.preventDefault();
			event.stopPropagation();

			setPointerSnapshot({
				pointerId: event.pointerId,
				startX: event.clientX,
				startY: event.clientY,
				startRect: rect,
				mode: "resize",
				handle,
			});
		};

	return useMemo(
		() => ({
			isHydrated,
			isOpen: enabled && isHydrated && isOpen,
			rect,
			isDragging: pointerSnapshot?.mode === "drag",
			isResizing: pointerSnapshot?.mode === "resize",
			open: () => setIsOpen(true),
			close: () => setIsOpen(false),
			toggle: () => setIsOpen((current) => !current),
			beginDrag,
			beginResize,
		}),
		[enabled, isHydrated, isOpen, pointerSnapshot?.mode, rect],
	);
};

type UsePhotonWorkspacePanelInput = {
	canManage: boolean;
	hasDashboard: boolean;
};

export const usePhotonWorkspacePanel = ({
	canManage,
	hasDashboard,
}: UsePhotonWorkspacePanelInput) =>
	useFloatingWorkspacePanel({
		storageKey: "photon:workspace-panel:v2",
		enabled: canManage && hasDashboard,
		defaultOpen: true,
	});
