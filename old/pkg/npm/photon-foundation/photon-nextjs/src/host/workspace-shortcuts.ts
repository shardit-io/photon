import type { PhotonMode } from "@init/photon";

export const PHOTON_WORKSPACE_SHORTCUT_LABEL = "Ctrl/Cmd+Shift+.";
export const PHOTON_MODE_SHORTCUT_LABEL = "Ctrl/Cmd+Shift+1/2/3";

export type PhotonShortcutAction =
	| {
			kind: "toggle-workspace";
	  }
	| {
			kind: "set-mode";
			mode: PhotonMode;
	  };

const isEditableTarget = (target: EventTarget | null) => {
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

	if (target.isContentEditable) {
		return true;
	}

	const tagName = target.tagName.toLowerCase();

	return (
		tagName === "input" ||
		tagName === "textarea" ||
		tagName === "select" ||
		Boolean(target.closest("[contenteditable='true']"))
	);
};

export const shouldHandleWorkspaceShortcut = (event: KeyboardEvent) =>
	(event.metaKey || event.ctrlKey) &&
	event.shiftKey &&
	!event.altKey &&
	!isEditableTarget(event.target);

export const resolveWorkspaceShortcutAction = (
	event: KeyboardEvent,
): null | PhotonShortcutAction => {
	if (!shouldHandleWorkspaceShortcut(event)) {
		return null;
	}

	const normalizedKey =
		typeof event.key === "string" ? event.key.toLowerCase() : "";
	const normalizedCode =
		typeof event.code === "string" ? event.code.toLowerCase() : "";

	switch (normalizedKey) {
		case ".":
		case ">":
			return { kind: "toggle-workspace" };
		case "1":
		case "!":
			return { kind: "set-mode", mode: "preview" };
		case "2":
		case "@":
			return { kind: "set-mode", mode: "content" };
		case "3":
		case "#":
			return { kind: "set-mode", mode: "builder" };
		default:
			switch (normalizedCode) {
				case "digit1":
					return { kind: "set-mode", mode: "preview" };
				case "digit2":
					return { kind: "set-mode", mode: "content" };
				case "digit3":
					return { kind: "set-mode", mode: "builder" };
				case "period":
					return { kind: "toggle-workspace" };
				default:
					return null;
			}
	}
};
