import { normalizePhotonStudioSurfaceMode } from "../../helpers/studio-url-state";
import type {
	PhotonStudioSidebarsState,
	PhotonStudioSurfaceMode,
	PhotonStudioUiState,
} from "../../types";

export const PHOTON_STUDIO_UI_COOKIE_NAME = "photon_studio_ui";

export const DEFAULT_PHOTON_STUDIO_SIDEBARS_STATE: PhotonStudioSidebarsState = {
	leftWidth: 304,
	rightWidth: 368,
	leftCollapsed: false,
	rightCollapsed: false,
};

export const PHOTON_STUDIO_SIDEBARS_MIN_LEFT_WIDTH = 264;
export const PHOTON_STUDIO_SIDEBARS_MAX_LEFT_WIDTH = 480;
export const PHOTON_STUDIO_SIDEBARS_MIN_RIGHT_WIDTH = 320;
export const PHOTON_STUDIO_SIDEBARS_MAX_RIGHT_WIDTH = 560;

type PersistedPhotonStudioUiCookie = {
	scopeKey?: string;
	builderSurfaceMode?: PhotonStudioSurfaceMode;
	sidebars?: Partial<PhotonStudioSidebarsState> | null;
};

const clamp = (value: number, min: number, max: number) =>
	Math.min(Math.max(value, min), max);

const readCookieValue = (
	cookieHeader: null | string | undefined,
	name: string,
) => {
	if (!cookieHeader) {
		return null;
	}

	for (const segment of cookieHeader.split(";")) {
		const [rawKey, ...rawValueParts] = segment.trim().split("=");

		if (rawKey === name) {
			const rawValue = rawValueParts.join("=");

			return rawValue ? decodeURIComponent(rawValue) : "";
		}
	}

	return null;
};

const normalizePhotonStudioSidebarsState = (
	value?: Partial<PhotonStudioSidebarsState> | null,
): PhotonStudioSidebarsState => ({
	leftWidth: clamp(
		typeof value?.leftWidth === "number"
			? value.leftWidth
			: DEFAULT_PHOTON_STUDIO_SIDEBARS_STATE.leftWidth,
		PHOTON_STUDIO_SIDEBARS_MIN_LEFT_WIDTH,
		PHOTON_STUDIO_SIDEBARS_MAX_LEFT_WIDTH,
	),
	rightWidth: clamp(
		typeof value?.rightWidth === "number"
			? value.rightWidth
			: DEFAULT_PHOTON_STUDIO_SIDEBARS_STATE.rightWidth,
		PHOTON_STUDIO_SIDEBARS_MIN_RIGHT_WIDTH,
		PHOTON_STUDIO_SIDEBARS_MAX_RIGHT_WIDTH,
	),
	leftCollapsed:
		typeof value?.leftCollapsed === "boolean"
			? value.leftCollapsed
			: DEFAULT_PHOTON_STUDIO_SIDEBARS_STATE.leftCollapsed,
	rightCollapsed:
		typeof value?.rightCollapsed === "boolean"
			? value.rightCollapsed
			: DEFAULT_PHOTON_STUDIO_SIDEBARS_STATE.rightCollapsed,
});

export const resolvePhotonStudioInitialUiState = ({
	initialUiState,
	initialBuilderSurfaceMode,
}: {
	initialUiState?: PhotonStudioUiState | null;
	initialBuilderSurfaceMode?: PhotonStudioSurfaceMode;
}): {
	builderSurfaceMode: PhotonStudioSurfaceMode;
	sidebars: PhotonStudioSidebarsState;
} => ({
	builderSurfaceMode:
		initialBuilderSurfaceMode ??
		initialUiState?.builderSurfaceMode ??
		"canvas",
	sidebars: normalizePhotonStudioSidebarsState(initialUiState?.sidebars),
});

export const parsePhotonStudioUiStateCookie = ({
	cookieHeader,
	scopeKey,
}: {
	cookieHeader?: null | string;
	scopeKey: string;
}): PhotonStudioUiState | null => {
	const rawValue = readCookieValue(cookieHeader, PHOTON_STUDIO_UI_COOKIE_NAME);

	if (!rawValue) {
		return null;
	}

	try {
		const parsed = JSON.parse(rawValue) as PersistedPhotonStudioUiCookie;

		if (parsed.scopeKey !== scopeKey) {
			return null;
		}

		const builderSurfaceMode = normalizePhotonStudioSurfaceMode(
			parsed.builderSurfaceMode,
		);

		return {
			...(builderSurfaceMode ? { builderSurfaceMode } : {}),
			sidebars: normalizePhotonStudioSidebarsState(parsed.sidebars),
		};
	} catch {
		return null;
	}
};

export const writePhotonStudioUiStateCookiePatch = ({
	scopeKey,
	patch,
	cookieHeader,
}: {
	scopeKey: string;
	patch: PhotonStudioUiState;
	cookieHeader?: null | string;
}) => {
	const existing = parsePhotonStudioUiStateCookie({
		cookieHeader,
		scopeKey,
	});

	const nextValue = {
		scopeKey,
		builderSurfaceMode:
			patch.builderSurfaceMode ??
			existing?.builderSurfaceMode ??
			"canvas",
		sidebars: normalizePhotonStudioSidebarsState(
			patch.sidebars ?? existing?.sidebars,
		),
	};

	return `${PHOTON_STUDIO_UI_COOKIE_NAME}=${encodeURIComponent(
		JSON.stringify(nextValue),
	)}; Path=/; SameSite=Lax`;
};
