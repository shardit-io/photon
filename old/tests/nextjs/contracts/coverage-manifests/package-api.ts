export const highRiskPackageExportCoverage: ReadonlyArray<{
	behaviors: ReadonlyArray<string>;
	importPath: string;
}> = [
	{
		importPath: "@init/auth",
		behaviors: [
			"auth provider data resolver is package-owned and app-wired",
			"credential registration and login use real API, database, cookies, and auth UI",
		],
	},
	{
		importPath: "@init/auth-ui",
		behaviors: [
			"credential registration and login render the packaged auth dialog through real browser flows",
		],
	},
	{
		importPath: "@init/photon",
		behaviors: [
			"mode, selection, and public link helpers execute through package source",
			"public runtime renders nonblank Photon HTML through real browser payloads",
		],
	},
	{
		importPath: "@init/photon/public",
		behaviors: [
			"public runtime payload excludes editor/admin state in real browser HTML",
			"public rich text sanitizer rejects executable HTML through the package export",
		],
	},
	{
		importPath: "@init/photon-nextjs/server",
		behaviors: [
			"public runtime resolves server resources through real API-backed browser payloads",
			"selected profile content is present in SSR HTML before hydration",
			"mode switching stays synchronized through real browser navigation",
			"init landing preset creates a real profile and SSR header through API and browser flow",
		],
	},
	{
		importPath: "@init/photon-nextjs/client",
		behaviors: [
			"workspace mode controls stay synchronized through real browser client navigation",
		],
	},
	{
		importPath: "@init/photon-nextjs/public-client",
		behaviors: [
			"public Next adapter preserves checkout and Photon query state through package helpers",
		],
	},
	{
		importPath: "@init/photon-base-kit/documents",
		behaviors: [
			"base kit document factories expose template and profile source behavior",
		],
	},
	{
		importPath: "@init/photon-marketplaces-kit/documents",
		behaviors: [
			"marketplaces kit registers families, presets, and a normalized document tree",
		],
	},
	{
		importPath: "@init/commerce/client",
		behaviors: [
			"commerce client runtime data flow receives the app-owned API transport",
			"public commerce page serializes SSR commerce resources through real browser payloads",
		],
	},
	{
		importPath: "@init/settings-photon/server",
		behaviors: [
			"public runtime graph includes generated settings package surfaces",
		],
	},
] as const;
