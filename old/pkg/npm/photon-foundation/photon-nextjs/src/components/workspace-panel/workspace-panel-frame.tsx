"use client";

import { Grip, PanelRightClose } from "lucide-react";
import type { PropsWithChildren, ReactNode } from "react";
import type { WorkspacePanelResizeHandle } from "./workspace-panel-layout";

type WorkspacePanelFrameProps = PropsWithChildren<{
	rect: {
		x: number;
		y: number;
		width: number;
		height: number;
	};
	isDragging: boolean;
	isResizing: boolean;
	title: string;
	description: ReactNode;
	badge?: ReactNode;
	onClose: () => void;
	onDragStart: (event: React.PointerEvent<HTMLElement>) => void;
	onResizeStart: (
		handle: WorkspacePanelResizeHandle,
	) => (event: React.PointerEvent<HTMLElement>) => void;
	topActions?: ReactNode;
}>;

const resizeHandleClassName = {
	n: "left-4 right-4 top-0 h-2 cursor-ns-resize",
	e: "right-0 top-4 bottom-4 w-2 cursor-ew-resize",
	s: "bottom-0 left-4 right-4 h-2 cursor-ns-resize",
	w: "left-0 top-4 bottom-4 w-2 cursor-ew-resize",
	ne: "right-0 top-0 h-4 w-4 cursor-nesw-resize",
	nw: "left-0 top-0 h-4 w-4 cursor-nwse-resize",
	se: "bottom-0 right-0 h-4 w-4 cursor-nwse-resize",
	sw: "bottom-0 left-0 h-4 w-4 cursor-nesw-resize",
} satisfies Record<WorkspacePanelResizeHandle, string>;

export const WorkspacePanelFrame = ({
	rect,
	isDragging,
	isResizing,
	title,
	description,
	badge,
	onClose,
	onDragStart,
	onResizeStart,
	topActions,
	children,
}: WorkspacePanelFrameProps) => (
	<div
		className="fixed z-[85] overflow-hidden rounded-[32px] border border-slate-200/85 bg-white/95 text-slate-900 shadow-[0_28px_90px_rgba(15,23,42,0.26)] backdrop-blur"
		style={{
			left: rect.x,
			top: rect.y,
			width: rect.width,
			height: rect.height,
			transition: isDragging || isResizing ? "none" : "box-shadow 180ms ease",
		}}
		data-testid="photon-workspace-panel"
	>
		<div
			className="flex h-full min-h-0 flex-col"
			style={{
				boxShadow: isDragging
					? "0 32px 120px rgba(15, 23, 42, 0.34)"
					: undefined,
			}}
		>
			<div
				className="cursor-grab border-b border-slate-200/80 bg-[linear-gradient(180deg,rgba(248,250,252,0.92),rgba(255,255,255,0.72))] px-4 py-4 active:cursor-grabbing"
				onPointerDown={onDragStart}
				data-testid="photon-workspace-panel-drag-handle"
			>
				<div className="flex items-start justify-between gap-3">
					<div className="min-w-0">
						<div className="flex items-center gap-2">
							<p className="text-[11px] font-semibold uppercase tracking-[0.28em] text-slate-500">
								Workspace
							</p>
							<Grip className="h-4 w-4 text-slate-400" />
							{badge}
						</div>
						<h2 className="mt-1 truncate text-lg font-semibold text-slate-950">
							{title}
						</h2>
						<div className="mt-1 text-sm text-slate-500">{description}</div>
					</div>
					<div className="flex shrink-0 items-center gap-2">
						{topActions}
						<button
							type="button"
							className="inline-flex h-10 w-10 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-600 transition hover:border-slate-300 hover:text-slate-900"
							onClick={onClose}
							aria-label="Close workspace panel"
							data-testid="photon-workspace-panel-close"
						>
							<PanelRightClose className="h-4 w-4" />
						</button>
					</div>
				</div>
			</div>
			<div className="min-h-0 flex-1 overflow-y-auto px-4 py-4">{children}</div>
		</div>
		{(["n", "e", "s", "w", "ne", "nw", "se", "sw"] as const).map((handle) => (
			<div
				key={handle}
				className={`absolute ${resizeHandleClassName[handle]}`}
				onPointerDown={onResizeStart(handle)}
				data-testid={`photon-workspace-panel-resize-${handle}`}
			/>
		))}
	</div>
);
