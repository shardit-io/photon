import type { PhotonVersionedStateCommandDefinition } from "@init/photon";
import { toast } from "sonner";
import type {
	PhotonVersionedStateAggregateRef,
	PhotonVersionedStateConflictState,
	PhotonVersionedStateHistoryEntry,
	PhotonVersionedStateHistoryPage,
	PhotonVersionedStateTransport,
} from "./types";

export type PhotonHistoryPaginationMode = "replace" | "append";

export const mergePhotonHistoryPageEntries = (
	currentEntries: readonly PhotonVersionedStateHistoryEntry[],
	page: PhotonVersionedStateHistoryPage,
	mode: PhotonHistoryPaginationMode,
): PhotonVersionedStateHistoryEntry[] =>
	mode === "append" ? [...currentEntries, ...page.entries] : [...page.entries];

export const canLoadPhotonHistoryNextPage = (
	nextCursor?: string | null,
): boolean => typeof nextCursor === "string" && nextCursor.trim() !== "";

export type PhotonVersionedStateActionGuardReason =
	| "readonly"
	| "unsupported"
	| "missing-command";

export type PhotonVersionedStateActionGuard = {
	allowed: boolean;
	reason: PhotonVersionedStateActionGuardReason | null;
	message: string | null;
};

export const resolvePhotonVersionedStateActionGuard = ({
	readonly,
	capability,
	command,
	readonlyMessage = "This lens is read-only",
	unsupportedMessage = "This action is not available for this document",
	missingCommandMessage = "This action is not available for this document",
}: {
	readonly?: boolean;
	capability?: boolean;
	command?: PhotonVersionedStateCommandDefinition | null;
	readonlyMessage?: string;
	unsupportedMessage?: string;
	missingCommandMessage?: string;
}): PhotonVersionedStateActionGuard => {
	if (readonly) {
		return {
			allowed: false,
			reason: "readonly",
			message: readonlyMessage,
		};
	}

	if (capability === false) {
		return {
			allowed: false,
			reason: "unsupported",
			message: unsupportedMessage,
		};
	}

	if (!command) {
		return {
			allowed: false,
			reason: "missing-command",
			message: missingCommandMessage,
		};
	}

	return {
		allowed: true,
		reason: null,
		message: null,
	};
};

export type PhotonExecuteConfiguredCommandOptions = {
	command: PhotonVersionedStateCommandDefinition | null;
	successMessage: string;
	transport: PhotonVersionedStateTransport;
	aggregate: PhotonVersionedStateAggregateRef;
	readonly?: boolean;
	capability?: boolean;
	expectedAggregateVersion?: number | null;
	/** Extra request body merged into the command (e.g. `{ releaseId }` for add-to-release). */
	payload?: Record<string, unknown>;
	/** Cleared at the start of every run, then set again only if the command conflicts. */
	onConflict: (conflict: PhotonVersionedStateConflictState | null) => void;
	onSuccess?: () => void | Promise<void>;
	onRefresh?: () => void;
};

/**
 * Shared executor for configured versioned-state commands. Applies the readonly /
 * capability / missing-command guard, dispatches the command through the transport,
 * surfaces concurrency conflicts via `onConflict`, and toasts + refreshes on success.
 *
 * Extracted from the subtab studio panel so the panel and a future top-bar share one
 * implementation with identical behavior.
 */
export const executeConfiguredCommand = async ({
	command,
	successMessage,
	transport,
	aggregate,
	readonly,
	capability,
	expectedAggregateVersion,
	payload,
	onConflict,
	onSuccess,
	onRefresh,
}: PhotonExecuteConfiguredCommandOptions): Promise<void> => {
	const guard = resolvePhotonVersionedStateActionGuard({
		readonly,
		capability,
		command,
	});

	if (!guard.allowed) {
		toast.error(
			guard.message ?? "This action is not available for this document",
		);
		return;
	}

	onConflict(null);
	const result = await transport.executeCommand({
		...aggregate,
		command: command?.id ?? "",
		endpoint: command?.endpoint,
		method: command?.method,
		expectedAggregateVersion,
		...(payload ? { payload } : {}),
	});

	if (result.conflict) {
		onConflict(result.conflict);
		return;
	}

	toast.success(successMessage);
	await onSuccess?.();
	onRefresh?.();
};
