export type CoverageMode =
	| "contract"
	| "real-flow"
	| "state"
	| "storybook"
	| "unit";

export type CoverageRow = {
	id: string;
	kind: "laravel" | "nextjs" | "package";
	source: string;
	test: string;
	mode: CoverageMode;
};

export type CoverageTarget = Pick<CoverageRow, "test" | "mode">;
