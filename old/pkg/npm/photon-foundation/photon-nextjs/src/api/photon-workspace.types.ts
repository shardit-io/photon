export type PhotonWorkspaceProfileSourceInput =
	| { type: "blank" }
	| {
			type: "preset";
			sourceId: string;
			sourceRevisionId?: string;
	  }
	| {
			type: "template";
			sourceId: string;
			sourceRevisionId?: string;
	  }
	| {
			type: "clone-profile";
			sourceId: string;
			sourceRevisionId?: string;
	  };

export type PhotonWorkspaceCreateProfileInput = {
	name: string;
	activate: boolean;
	source: PhotonWorkspaceProfileSourceInput;
};

export type PhotonWorkspaceMergeStrategy =
	| "take_source_branch"
	| "take_newest_change"
	| "manual";

export type PhotonWorkspaceMergeHeadExpectation = {
	expectedSourceHeadRevisionId?: string;
	expectedTargetHeadRevisionId?: string;
};
