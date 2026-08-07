"use client";

import { useEffect } from "react";
import { resolveWorkspaceShortcutAction } from "./workspace-shortcuts";

export * from "./workspace-shortcuts";

type UsePhotonHostShortcutsInput = {
	enabled: boolean;
	onToggleWorkspace: () => void;
	onModeChange: (mode: "preview" | "content" | "builder") => void;
};

export const usePhotonHostShortcuts = ({
	enabled,
	onToggleWorkspace,
	onModeChange,
}: UsePhotonHostShortcutsInput) => {
	useEffect(() => {
		if (!enabled || typeof window === "undefined") {
			return;
		}

		const handleKeyDown = (event: KeyboardEvent) => {
			const action = resolveWorkspaceShortcutAction(event);

			if (!action) {
				return;
			}

			event.preventDefault();

			if (action.kind === "toggle-workspace") {
				onToggleWorkspace();
				return;
			}

			onModeChange(action.mode);
		};

		window.addEventListener("keydown", handleKeyDown);
		return () => window.removeEventListener("keydown", handleKeyDown);
	}, [enabled, onModeChange, onToggleWorkspace]);
};
