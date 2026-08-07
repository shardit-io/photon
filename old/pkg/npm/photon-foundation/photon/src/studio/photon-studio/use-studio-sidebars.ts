"use client";

import {
	type PointerEvent as ReactPointerEvent,
	useEffect,
	useRef,
	useState,
} from "react";
import type { PhotonStudioSidebarsState } from "../../types";
import { setStudioStorageItem } from "./studio-browser-storage";
import {
	DEFAULT_PHOTON_STUDIO_SIDEBARS_STATE,
	PHOTON_STUDIO_SIDEBARS_MAX_LEFT_WIDTH,
	PHOTON_STUDIO_SIDEBARS_MAX_RIGHT_WIDTH,
	PHOTON_STUDIO_SIDEBARS_MIN_LEFT_WIDTH,
	PHOTON_STUDIO_SIDEBARS_MIN_RIGHT_WIDTH,
	writePhotonStudioUiStateCookiePatch,
} from "./studio-ui-state";

type BuilderSidebarSide = "left" | "right";

type UseStudioSidebarsParams = {
	storageKey: string;
	preferenceScopeKey: string;
	initialState?: PhotonStudioSidebarsState;
};

const clamp = (value: number, min: number, max: number) =>
	Math.min(Math.max(value, min), max);

export const useStudioSidebars = ({
	storageKey,
	preferenceScopeKey,
	initialState = DEFAULT_PHOTON_STUDIO_SIDEBARS_STATE,
}: UseStudioSidebarsParams) => {
	const [leftWidth, setLeftWidth] = useState(initialState.leftWidth);
	const [rightWidth, setRightWidth] = useState(initialState.rightWidth);
	const [leftCollapsed, setLeftCollapsed] = useState(initialState.leftCollapsed);
	const [rightCollapsed, setRightCollapsed] = useState(
		initialState.rightCollapsed,
	);
	const [hasHydrated, setHasHydrated] = useState(false);
	const [isResizing, setIsResizing] = useState(false);
	const resizeFrameRef = useRef<number | null>(null);

	useEffect(() => {
		setHasHydrated(true);
	}, []);

	useEffect(() => {
		if (typeof window === "undefined" || !hasHydrated || isResizing) {
			return;
		}

		const persistedValue: PhotonStudioSidebarsState = {
			leftWidth,
			rightWidth,
			leftCollapsed,
			rightCollapsed,
		};

		void setStudioStorageItem(storageKey, persistedValue);
		document.cookie = writePhotonStudioUiStateCookiePatch({
			scopeKey: preferenceScopeKey,
			cookieHeader: document.cookie,
			patch: {
				sidebars: persistedValue,
			},
		});
	}, [
		hasHydrated,
		isResizing,
		leftCollapsed,
		leftWidth,
		preferenceScopeKey,
		rightCollapsed,
		rightWidth,
		storageKey,
	]);

	const toggleLeftCollapsed = () => {
		setLeftCollapsed((current) => !current);
	};

	const toggleRightCollapsed = () => {
		setRightCollapsed((current) => !current);
	};

	const expandLeft = () => {
		setLeftCollapsed(false);
	};

	const expandRight = () => {
		setRightCollapsed(false);
	};

	const startResize =
		(side: BuilderSidebarSide) =>
		(event: ReactPointerEvent<HTMLButtonElement>) => {
			event.preventDefault();
			event.stopPropagation();

			const startX = event.clientX;
			const startWidth = side === "left" ? leftWidth : rightWidth;
			const previousCursor = document.body.style.cursor;
			const previousUserSelect = document.body.style.userSelect;
			let latestWidth = startWidth;

			setIsResizing(true);

			document.body.style.cursor = "col-resize";
			document.body.style.userSelect = "none";

			const applyWidth = () => {
				const nextWidth = clamp(
					latestWidth,
					side === "left"
						? PHOTON_STUDIO_SIDEBARS_MIN_LEFT_WIDTH
						: PHOTON_STUDIO_SIDEBARS_MIN_RIGHT_WIDTH,
					side === "left"
						? PHOTON_STUDIO_SIDEBARS_MAX_LEFT_WIDTH
						: PHOTON_STUDIO_SIDEBARS_MAX_RIGHT_WIDTH,
				);

				if (side === "left") {
					setLeftWidth(nextWidth);
					return;
				}

				setRightWidth(nextWidth);
			};

			const scheduleWidthUpdate = () => {
				if (resizeFrameRef.current !== null) {
					return;
				}

				resizeFrameRef.current = window.requestAnimationFrame(() => {
					resizeFrameRef.current = null;
					applyWidth();
				});
			};

			const handlePointerMove = (moveEvent: PointerEvent) => {
				const delta =
					side === "left"
						? moveEvent.clientX - startX
						: startX - moveEvent.clientX;

				latestWidth = startWidth + delta;
				scheduleWidthUpdate();
			};

			const handlePointerUp = () => {
				if (resizeFrameRef.current !== null) {
					window.cancelAnimationFrame(resizeFrameRef.current);
					resizeFrameRef.current = null;
				}

				applyWidth();
				setIsResizing(false);
				document.body.style.cursor = previousCursor;
				document.body.style.userSelect = previousUserSelect;
				window.removeEventListener("pointermove", handlePointerMove);
				window.removeEventListener("pointerup", handlePointerUp);
			};

			window.addEventListener("pointermove", handlePointerMove);
			window.addEventListener("pointerup", handlePointerUp, { once: true });
		};

	return {
		leftWidth,
		rightWidth,
		leftCollapsed,
		rightCollapsed,
		toggleLeftCollapsed,
		toggleRightCollapsed,
		expandLeft,
		expandRight,
		isResizing,
		startResize,
	};
};
