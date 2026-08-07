export type WorkspacePanelViewport = {
	width: number;
	height: number;
};

export type WorkspacePanelRect = {
	x: number;
	y: number;
	width: number;
	height: number;
};

export type WorkspacePanelResizeHandle =
	| "n"
	| "e"
	| "s"
	| "w"
	| "ne"
	| "nw"
	| "se"
	| "sw";

const PANEL_MARGIN = 16;
const PANEL_MIN_WIDTH = 320;
const PANEL_MIN_HEIGHT = 360;

const clamp = (value: number, min: number, max: number) =>
	Math.min(Math.max(value, min), max);

export const getWorkspacePanelViewport = (): WorkspacePanelViewport => ({
	width:
		typeof document === "undefined"
			? 1440
			: document.documentElement.clientWidth,
	height:
		typeof document === "undefined"
			? 960
			: document.documentElement.clientHeight,
});

export const createDefaultWorkspacePanelRect = (
	viewport: WorkspacePanelViewport,
): WorkspacePanelRect => {
	const width = Math.min(420, viewport.width - PANEL_MARGIN * 2);
	const height = Math.min(680, viewport.height - 176);

	return {
		x: Math.max(PANEL_MARGIN, viewport.width - width - 24),
		y: Math.max(88, Math.min(112, viewport.height - height - PANEL_MARGIN)),
		width,
		height,
	};
};

export const clampWorkspacePanelRect = (
	rect: WorkspacePanelRect,
	viewport: WorkspacePanelViewport,
): WorkspacePanelRect => {
	const width = clamp(
		rect.width,
		PANEL_MIN_WIDTH,
		Math.max(PANEL_MIN_WIDTH, viewport.width - PANEL_MARGIN * 2),
	);
	const height = clamp(
		rect.height,
		PANEL_MIN_HEIGHT,
		Math.max(PANEL_MIN_HEIGHT, viewport.height - PANEL_MARGIN * 2),
	);
	const maxX = Math.max(PANEL_MARGIN, viewport.width - width - PANEL_MARGIN);
	const maxY = Math.max(PANEL_MARGIN, viewport.height - height - PANEL_MARGIN);

	return {
		x: clamp(rect.x, PANEL_MARGIN, maxX),
		y: clamp(rect.y, PANEL_MARGIN, maxY),
		width,
		height,
	};
};

export const moveWorkspacePanelRect = (
	rect: WorkspacePanelRect,
	viewport: WorkspacePanelViewport,
	deltaX: number,
	deltaY: number,
) =>
	clampWorkspacePanelRect(
		{
			...rect,
			x: rect.x + deltaX,
			y: rect.y + deltaY,
		},
		viewport,
	);

export const resizeWorkspacePanelRect = (
	rect: WorkspacePanelRect,
	viewport: WorkspacePanelViewport,
	handle: WorkspacePanelResizeHandle,
	deltaX: number,
	deltaY: number,
) => {
	const nextRect = { ...rect };

	if (handle.includes("e")) {
		nextRect.width = rect.width + deltaX;
	}

	if (handle.includes("s")) {
		nextRect.height = rect.height + deltaY;
	}

	if (handle.includes("w")) {
		nextRect.width = rect.width - deltaX;
		nextRect.x = rect.x + deltaX;
	}

	if (handle.includes("n")) {
		nextRect.height = rect.height - deltaY;
		nextRect.y = rect.y + deltaY;
	}

	const clamped = clampWorkspacePanelRect(nextRect, viewport);

	if (handle.includes("w")) {
		const rightEdge = rect.x + rect.width;
		clamped.x = clamp(
			rightEdge - clamped.width,
			PANEL_MARGIN,
			viewport.width - clamped.width - PANEL_MARGIN,
		);
	}

	if (handle.includes("n")) {
		const bottomEdge = rect.y + rect.height;
		clamped.y = clamp(
			bottomEdge - clamped.height,
			PANEL_MARGIN,
			viewport.height - clamped.height - PANEL_MARGIN,
		);
	}

	return clamped;
};
