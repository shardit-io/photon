export const PROJECT_DEMO_PRESET_ID = "project-demo-starter";
export const PROJECT_DEMO_TEMPLATE_ID = "project-demo-template";

export const projectDemoProfileStarterPresets = [
	{
		id: PROJECT_DEMO_PRESET_ID,
		label: "Project Demo Starter",
		description:
			"App-level starter preset defined directly inside nextjs instead of a shared pkg.",
	},
] as const;

export const projectDemoDesignTemplates = [
	{
		id: PROJECT_DEMO_TEMPLATE_ID,
		label: "Project Demo Template",
		description:
			"Immutable app-level template example registered directly inside nextjs.",
		sourcePresetId: PROJECT_DEMO_PRESET_ID,
		previewRoute: "/template/project-demo",
	},
] as const;
