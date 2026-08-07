"use client";

import {
	Dialog,
	DialogContent,
	DialogDescription,
	DialogFooter,
	DialogHeader,
	DialogTitle,
} from "../../components/ui/dialog";

type EditorRecoveredDraftDialogProps = {
	open: boolean;
	onOpenChange: (open: boolean) => void;
	onKeepServerVersion: () => void;
	onRestoreDraft: () => void;
	onDiscardDraft: () => void;
};

export const EditorRecoveredDraftDialog = ({
	open,
	onOpenChange,
	onKeepServerVersion,
	onRestoreDraft,
	onDiscardDraft,
}: EditorRecoveredDraftDialogProps) => {
	return (
		<Dialog open={open} onOpenChange={onOpenChange}>
			<DialogContent data-testid="photon-recovered-draft-dialog">
				<DialogHeader>
					<DialogTitle>Browser draft available</DialogTitle>
					<DialogDescription>
						Photon found an unsaved browser-local draft for this workspace. The
						page is still showing the latest Laravel version. Restore the local
						draft explicitly or discard it.
					</DialogDescription>
				</DialogHeader>
				<DialogFooter>
					<button
						type="button"
						onClick={onKeepServerVersion}
						data-testid="photon-recovered-draft-keep"
						className="inline-flex h-11 items-center justify-center rounded-full border px-4 text-sm font-semibold transition border-[color:var(--photon-builder-border)] bg-[color:var(--photon-builder-panel-muted)] text-[color:var(--photon-builder-text-muted)] hover:border-[color:var(--photon-builder-border-strong)] hover:bg-[color:var(--photon-builder-field)] hover:text-[color:var(--photon-builder-text)]"
					>
						Keep server version
					</button>
					<button
						type="button"
						onClick={onDiscardDraft}
						data-testid="photon-recovered-draft-discard"
						className="inline-flex h-11 items-center justify-center rounded-full border border-rose-400/18 bg-rose-400/10 px-4 text-sm font-semibold text-rose-100 transition hover:border-rose-300/28 hover:bg-rose-400/16 hover:text-white"
					>
						Discard draft
					</button>
					<button
						type="button"
						onClick={onRestoreDraft}
						data-testid="photon-recovered-draft-restore"
						className="inline-flex h-11 items-center justify-center rounded-full border border-[color:var(--photon-builder-border-strong)] bg-[color:var(--photon-builder-accent-strong)] px-4 text-sm font-semibold text-[color:var(--photon-builder-accent)] transition hover:bg-[color:var(--photon-builder-accent-soft)] hover:text-[color:var(--photon-builder-accent-text)]"
					>
						Restore local draft
					</button>
				</DialogFooter>
			</DialogContent>
		</Dialog>
	);
};
