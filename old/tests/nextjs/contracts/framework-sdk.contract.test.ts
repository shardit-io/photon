import assert from "node:assert/strict";
import { type ChildProcess, execFileSync, spawn } from "node:child_process";
import { once } from "node:events";
import fs from "node:fs";
import net from "node:net";
import os from "node:os";
import path from "node:path";
import test, { after } from "node:test";
import { resolveSourcePath } from "./support/source-paths";

const packageDirs = {
	auth: resolveSourcePath("pkg/npm/auth-foundation/auth"),
	settingsPhoton: resolveSourcePath(
		"pkg/npm/settings-foundation/settings-photon",
	),
	ui: resolveSourcePath("pkg/npm/ui-foundation/ui"),
	photon: resolveSourcePath("pkg/npm/photon-foundation/photon"),
	photonBaseKit: resolveSourcePath("pkg/npm/photon-foundation/photon-base-kit"),
	photonNextjs: resolveSourcePath("pkg/npm/photon-foundation/photon-nextjs"),
} as const;

const npmEntrypoint = process.env.npm_execpath;
type PackageTarballs = Record<keyof typeof packageDirs, string>;
let packageTarballs: PackageTarballs | null = null;
let packageTarballDir: string | null = null;

const runNpm = (
	args: string[],
	options: Parameters<typeof execFileSync>[2] = {},
) =>
	npmEntrypoint
		? execFileSync(process.execPath, [npmEntrypoint, ...args], options)
		: execFileSync("npm", args, options);

const getPackageTarballDir = () => {
	packageTarballDir ??= fs.mkdtempSync(
		path.join(os.tmpdir(), "photon-framework-packs-"),
	);

	return packageTarballDir;
};

const installPackageDependencies = (packageDir: string) => {
	runNpm(["install", "--frozen-lockfile"], {
		cwd: packageDir,
		env: {
			...process.env,
			PATH: [
				path.join(packageDir, "node_modules/.bin"),
				path.resolve(process.cwd(), "node_modules/.bin"),
				process.env.PATH ?? "",
			].join(path.delimiter),
		},
		encoding: "utf8",
		stdio: "pipe",
	});
};

const packPackage = (packageDir: string, destinationDir: string) => {
	const stagedRepoRoot = fs.mkdtempSync(
		path.join(os.tmpdir(), "photon-framework-pack-src-"),
	);
	const sourcePackageRoot = resolveSourcePath("pkg/npm");
	const stagedPackageRoot = path.join(stagedRepoRoot, "pkg/npm");
	const relativePackageDir = path.relative(sourcePackageRoot, packageDir);
	const stagedPackageDir = path.join(stagedPackageRoot, relativePackageDir);

	fs.mkdirSync(path.dirname(stagedPackageRoot), { recursive: true });
	fs.cpSync(sourcePackageRoot, stagedPackageRoot, {
		filter: (source) =>
			path.basename(source) !== "node_modules" &&
			!source.includes(`${path.sep}node_modules${path.sep}`),
		recursive: true,
	});

	try {
		installPackageDependencies(stagedPackageDir);

		const packOutput = runNpm(
			["pack", "--silent", "--pack-destination", destinationDir],
			{
				cwd: stagedPackageDir,
				encoding: "utf8",
			},
		);
		const tarballName = packOutput
			.split(/\r?\n/)
			.map((line) => line.trim())
			.filter(Boolean)
			.findLast((line) => line.endsWith(".tgz"));

		if (!tarballName) {
			throw new Error(`npm pack did not produce a tarball for ${packageDir}`);
		}

		return path.isAbsolute(tarballName)
			? tarballName
			: path.join(destinationDir, tarballName);
	} finally {
		fs.rmSync(stagedRepoRoot, { force: true, recursive: true });
	}
};

const getPackageTarballs = () => {
	if (packageTarballs) {
		return packageTarballs;
	}

	const destinationDir = getPackageTarballDir();

	packageTarballs = Object.fromEntries(
		Object.entries(packageDirs).map(([key, packageDir]) => [
			key,
			packPackage(packageDir, destinationDir),
		]),
	) as PackageTarballs;

	return packageTarballs;
};

const cleanupPackageTarballs = () => {
	if (packageTarballDir) {
		fs.rmSync(packageTarballDir, { force: true, recursive: true });
	}

	packageTarballs = null;
	packageTarballDir = null;
};

after(cleanupPackageTarballs);
process.once("exit", cleanupPackageTarballs);

const readPackedPackageJson = (tarballPath: string) =>
	JSON.parse(
		execFileSync("tar", ["-xOf", tarballPath, "package/package.json"], {
			encoding: "utf8",
		}),
	) as {
		scripts?: {
			build?: string;
		};
	};

const readPackedFile = (tarballPath: string, filePath: string) =>
	execFileSync("tar", ["-xOf", tarballPath, `package/${filePath}`], {
		encoding: "utf8",
	});

const createConsumerPackage = (
	consumerDir: string,
	input: {
		dependencies?: Record<string, string>;
		devDependencies?: Record<string, string>;
	},
) => {
	fs.writeFileSync(
		path.join(consumerDir, "package.json"),
		JSON.stringify(
			{
				name: "framework-sdk-contract-consumer",
				private: true,
				type: "module",
				...input,
			},
			null,
			2,
		),
	);
};

const installConsumerPackages = (consumerDir: string, tarballs: string[]) => {
	try {
		runNpm(["install", "--silent", ...tarballs], {
			cwd: consumerDir,
			stdio: "pipe",
		});
	} catch {
		runNpm(["install", ...tarballs], {
			cwd: consumerDir,
			stdio: "pipe",
		});
	}
};

const installConsumerRootDependencies = (consumerDir: string) => {
	try {
		runNpm(["install", "--silent"], {
			cwd: consumerDir,
			stdio: "pipe",
		});
	} catch {
		runNpm(["install"], {
			cwd: consumerDir,
			stdio: "pipe",
		});
	}
};

const writeConsumerAppFiles = (consumerDir: string) => {
	fs.mkdirSync(path.join(consumerDir, "app"), { recursive: true });
	fs.writeFileSync(
		path.join(consumerDir, "next.config.mjs"),
		"const nextConfig = {};\nexport default nextConfig;\n",
	);
	fs.writeFileSync(
		path.join(consumerDir, "tsconfig.json"),
		JSON.stringify(
			{
				compilerOptions: {
					target: "ES2022",
					lib: ["dom", "dom.iterable", "es2022"],
					allowJs: false,
					skipLibCheck: true,
					strict: true,
					noEmit: true,
					esModuleInterop: true,
					module: "esnext",
					moduleResolution: "bundler",
					resolveJsonModule: true,
					isolatedModules: true,
					jsx: "preserve",
					incremental: true,
					plugins: [{ name: "next" }],
				},
				include: ["next-env.d.ts", "**/*.ts", "**/*.tsx"],
				exclude: ["node_modules"],
			},
			null,
			2,
		),
	);
	fs.writeFileSync(
		path.join(consumerDir, "next-env.d.ts"),
		[
			'/// <reference types="next" />',
			'/// <reference types="next/image-types/global" />',
			"",
			"// This file is required by Next.js.",
			"",
		].join("\n"),
	);
	fs.writeFileSync(
		path.join(consumerDir, "app/layout.tsx"),
		[
			"import type { ReactNode } from 'react';",
			"",
			"export default function RootLayout({ children }: { children: ReactNode }) {",
			"  return (",
			"    <html lang='en'>",
			"      <body>{children}</body>",
			"    </html>",
			"  );",
			"}",
			"",
		].join("\n"),
	);
	fs.writeFileSync(
		path.join(consumerDir, "app/host-runtime.tsx"),
		[
			"'use client';",
			"",
			"import { PhotonHostPage } from '@init/photon-nextjs/client';",
			"",
			"const initialPage = {",
			"  page: { id: 'home', route: '/', navigationRoute: '/', name: 'Photon Showcase', canOpen: true },",
			"  document: { id: 'home-doc', type: 'document', rootId: 'root', blocks: [] },",
			"  pageSettings: { page: { name: 'Photon Showcase' } },",
			"  site: { regions: {} },",
			"  pages: [],",
			"} as const;",
			"",
			"const initialDashboard = {",
			"  workspace: {",
			"    ref: { profileId: 'marketing', branch: 'main', revisionId: null },",
			"    headRevisionId: 'rev-head',",
			"  },",
			"  revision: { id: 'rev-head' },",
			"  capabilities: { isReadonlyRevision: false },",
			"  branchPolicy: { isLocked: false, isMainBranch: true, directWritePolicy: 'allowed' },",
			"} as const;",
			"",
			"export function HostRuntime() {",
			"  return (",
			"    <PhotonHostPage",
			"      initialPage={initialPage as any}",
			"      initialWorkspaceDashboard={initialDashboard as any}",
			"      initialRequestedSelection={null}",
			"      initialMode='builder'",
			"      currentPath='/'",
			"      routeLocale='en'",
			"      contentLocale='en'",
			"      access={{ canManage: true, isDemoAccess: false }}",
			"      auth={{",
			"        userEmail: 'admin@init.test',",
			"        onRefreshSession: async () => {},",
			"        onLogout: async () => {},",
			"        renderDialog: () => null,",
			"      }}",
			"      services={{",
			"        resolvePage: async () => initialPage as any,",
			"        resolveDashboard: async () => initialDashboard as any,",
			"        setRequestLocale: () => {},",
			"      }}",
			"      router={{",
			"        push: () => {},",
			"        replace: () => {},",
			"        refresh: () => {},",
			"      }}",
			"      renderChrome={({ interfaceLocale: locale }) => (",
			"        <section data-testid='host-shell'>host-shell:{locale}</section>",
			"      )}",
			"      renderStudio={({ page, liveMode }) => (",
			"        <section data-testid='host-studio'>{page.page.name}:{liveMode}</section>",
			"      )}",
			"      createI18n={({ interfaceLocale: locale, routeLocale }) => ({ locale, routeLocale })}",
			"      storage={{",
			"        autosaveKey: 'photon-autosave',",
			"        interfaceLocaleKey: 'photon-interface-locale',",
			"        createDraftStorageKey: () => 'draft-key',",
			"      }}",
			"      supportedRouteLocales={['en', 'ru']}",
			"      useWorkspacePanel={() => ({ open: false, toggle: () => {} })}",
			"      useWorkspaceActions={() => ({})}",
			"    />",
			"  );",
			"}",
			"",
		].join("\n"),
	);
	fs.writeFileSync(
		path.join(consumerDir, "app/page.tsx"),
		[
			"import { resolveAuthRedirectTo } from '@init/auth';",
			"import { Counter, Tabs, TabsContent, TabsContents, TabsList, TabsTrigger } from '@init/ui';",
			"import { resolvePhotonMode } from '@init/photon/sdk';",
			"import { basePhotonDocuments } from '@init/photon-base-kit/documents';",
			"import { createDefaultWorkspacePanelRect, resolvePhotonHostInterfaceLocale, resolveWorkspaceShortcutAction } from '@init/photon-nextjs';",
			"import { HostRuntime } from './host-runtime';",
			"",
			"const mode = resolvePhotonMode('builder', true);",
			"const redirect = resolveAuthRedirectTo('https://builder.test/en?mode=builder', null);",
			"const interfaceLocale = resolvePhotonHostInterfaceLocale('en', 'ru');",
			"const shortcut = resolveWorkspaceShortcutAction({ key: '2', ctrlKey: true, metaKey: false, shiftKey: true, altKey: false, target: null } as KeyboardEvent);",
			"const panelRect = createDefaultWorkspacePanelRect({ width: 1280, height: 720 });",
			"const homeName = basePhotonDocuments.home?.name ?? 'missing-home';",
			"",
			"export default function HomePage() {",
			"  return (",
			"    <main>",
			"      <h1>framework-host-smoke</h1>",
			"      <p data-testid='mode'>{mode}</p>",
			"      <p data-testid='redirect'>{redirect}</p>",
			"      <p data-testid='host-locale'>{interfaceLocale}</p>",
			"      <p data-testid='host-shortcut'>{shortcut?.kind === 'set-mode' ? shortcut.mode : 'none'}</p>",
			"      <p data-testid='host-panel-width'>{panelRect.width}</p>",
			"      <p data-testid='demo-doc'>{homeName}</p>",
			"      <Tabs defaultValue='account'>",
			"        <TabsList>",
			"          <TabsTrigger value='account'>Account</TabsTrigger>",
			"          <TabsTrigger value='orders'>Orders</TabsTrigger>",
			"        </TabsList>",
			"        <TabsContents>",
			"          <TabsContent value='account'>Account content</TabsContent>",
			"          <TabsContent value='orders'>Orders content</TabsContent>",
			"        </TabsContents>",
			"      </Tabs>",
			"      <Counter defaultValue={2} min={0} />",
			"      <HostRuntime />",
			"    </main>",
			"  );",
			"}",
			"",
		].join("\n"),
	);
};

const nextCommand = process.platform === "win32" ? "npx.cmd" : "npx";

const getAvailablePort = () =>
	new Promise<number>((resolve, reject) => {
		const server = net.createServer();

		server.listen(0, "127.0.0.1", () => {
			const address = server.address();

			if (!address || typeof address === "string") {
				server.close(() => reject(new Error("Unable to resolve a free port")));
				return;
			}

			server.close((error) => {
				if (error) {
					reject(error);
					return;
				}

				resolve(address.port);
			});
		});
	});

const waitForHttpOk = async (url: string, timeoutMs = 30_000) => {
	const start = Date.now();
	let lastError: unknown = null;

	while (Date.now() - start < timeoutMs) {
		try {
			const response = await fetch(url);

			if (response.ok) {
				return response;
			}

			lastError = new Error(`Unexpected status ${response.status}`);
		} catch (error) {
			lastError = error;
		}

		await new Promise((resolve) => setTimeout(resolve, 500));
	}

	throw lastError instanceof Error
		? lastError
		: new Error(`Timed out waiting for ${url}`);
};

const startNextServer = async (
	consumerDir: string,
	port: number,
): Promise<{
	process: ChildProcess;
	stop: () => Promise<void>;
}> => {
	const child = spawn(
		nextCommand,
		["next", "start", "--hostname", "127.0.0.1", "--port", String(port)],
		{
			cwd: consumerDir,
			detached: true,
			env: {
				...process.env,
				NEXT_TELEMETRY_DISABLED: "1",
			},
			stdio: "pipe",
		},
	);

	let stderr = "";

	child.stderr?.on("data", (chunk) => {
		stderr += chunk.toString();
	});

	await waitForHttpOk(`http://127.0.0.1:${port}`);

	return {
		process: child,
		stop: async () => {
			if (child.exitCode !== null) {
				if (child.exitCode !== 0) {
					throw new Error(
						`next start exited early with code ${child.exitCode}: ${stderr}`,
					);
				}

				return;
			}

			if (typeof child.pid === "number") {
				try {
					process.kill(-child.pid, "SIGTERM");
				} catch {
					child.kill("SIGTERM");
				}
			}

			const [exitCode] = await Promise.race([
				once(child, "exit"),
				new Promise<[number | null]>((resolve) =>
					setTimeout(() => {
						if (typeof child.pid === "number") {
							try {
								process.kill(-child.pid, "SIGKILL");
							} catch {
								child.kill("SIGKILL");
							}
						}

						resolve([child.exitCode]);
					}, 5_000),
				),
			]);

			if (typeof exitCode === "number" && exitCode !== 0 && exitCode !== 143) {
				throw new Error(
					`next start exited early with code ${exitCode}: ${stderr}`,
				);
			}
		},
	};
};

test("clean consumer app installs the packed framework artifacts and imports package names", {
	concurrency: false,
}, async (t) => {
	const tarballs = getPackageTarballs();
	const consumerDir = fs.mkdtempSync(
		path.join(os.tmpdir(), "photon-framework-contract-"),
	);

	t.after(() => {
		fs.rmSync(consumerDir, { force: true, recursive: true });
	});

	createConsumerPackage(consumerDir, {
		dependencies: {
			next: "16.0.8",
			react: "19.2.1",
			"react-dom": "19.2.1",
		},
	});

	installConsumerPackages(consumerDir, Object.values(tarballs));

	const verificationScript = path.join(consumerDir, "verify.mjs");
	fs.writeFileSync(
		verificationScript,
		[
			"import assert from 'node:assert/strict';",
			"const auth = await import('@init/auth');",
			"const authServer = await import('@init/auth/server');",
			"const ui = await import('@init/ui');",
			"const sdk = await import('@init/photon');",
			"const settingsPhoton = await import('@init/settings-photon');",
			"const settingsPhotonServer = await import('@init/settings-photon/server');",
			"const builder = await import('@init/photon');",
			"const demoKit = await import('@init/photon-base-kit/module');",
			"const demoDocuments = await import('@init/photon-base-kit/documents');",
			"globalThis.window = { location: { origin: 'https://builder.test' } };",
			"assert.equal(auth.resolveAuthRedirectTo('https://builder.test/en?mode=builder', null), '/en?mode=builder');",
			"const resolveProviderData = authServer.createAuthProviderDataResolver({",
			"  resolveSession: async () => ({ user: { email: 'admin@init.test' } }),",
			"  resolveToken: () => 'token-123',",
			"});",
			"assert.deepEqual(await resolveProviderData(), { user: { email: 'admin@init.test' }, token: 'token-123' });",
			"assert.equal(typeof ui.Tabs, 'function');",
			"assert.equal(typeof ui.TabsList, 'function');",
			"assert.equal(typeof ui.TabsTrigger, 'function');",
			"assert.equal(typeof ui.TabsContents, 'function');",
			"assert.equal(typeof ui.TabsContent, 'function');",
			"assert.equal(typeof ui.Counter, 'function');",
			"assert.equal(sdk.resolvePhotonMode('builder', false), 'preview');",
			"assert.equal(settingsPhoton.settingsPhotonKit.key, 'settings-photon');",
			"assert.deepEqual(settingsPhotonServer.resolvePhotonLocaleCodes('', ['kk', 'en']), ['kk', 'en']);",
			"assert.deepEqual(builder.setValueAtPath({ page: { title: 'Draft' } }, 'page.title', 'Published'), { page: { title: 'Published' } });",
			"assert.ok(Object.keys(demoDocuments.basePhotonDocuments).length > 0);",
			"assert.ok(builder.collectPhotonDocuments([demoKit.basePhotonKit]).home);",
			"console.log('ok');",
			"",
		].join("\n"),
	);

	const result = execFileSync("node", [verificationScript], {
		cwd: consumerDir,
		encoding: "utf8",
	})
		.trim()
		.split("\n")
		.pop();

	assert.equal(result, "ok");
});

test("settings photon package ships a portable build script", {
	concurrency: false,
}, () => {
	const packageJson = readPackedPackageJson(
		getPackageTarballs().settingsPhoton,
	);
	const buildScript = packageJson.scripts?.build;

	assert.equal(
		buildScript,
		"tsup src/index.ts src/server.ts --format esm --dts --clean",
	);
	assert.ok(!buildScript.includes(".pnpm"));
	assert.ok(!buildScript.includes("node_modules/.bin"));
});

test("photon nextjs root bundle stays detached from server-only photon exports", {
	concurrency: false,
}, () => {
	const tarball = getPackageTarballs().photonNextjs;
	const rootBundle = readPackedFile(tarball, "dist/index.js");
	const rootTypes = readPackedFile(tarball, "dist/index.d.ts");

	assert.doesNotMatch(rootBundle, /@init\/photon\/server/);
	assert.doesNotMatch(rootTypes, /@init\/photon\/server/);
});

test("clean consumer app can type-check the published framework declarations", {
	concurrency: false,
}, async (t) => {
	const tarballs = getPackageTarballs();
	const consumerDir = fs.mkdtempSync(
		path.join(os.tmpdir(), "photon-framework-types-"),
	);

	t.after(() => {
		fs.rmSync(consumerDir, { force: true, recursive: true });
	});

	createConsumerPackage(consumerDir, {
		dependencies: {
			next: "16.0.8",
			react: "19.2.1",
			"react-dom": "19.2.1",
		},
		devDependencies: {
			"@types/node": "^24.10.0",
			"@types/react": "^19.2.14",
			"@types/react-dom": "^19.2.3",
			typescript: "^5.9.3",
		},
	});

	installConsumerPackages(consumerDir, Object.values(tarballs));
	installConsumerRootDependencies(consumerDir);

	fs.writeFileSync(
		path.join(consumerDir, "tsconfig.json"),
		JSON.stringify(
			{
				compilerOptions: {
					target: "ES2022",
					module: "NodeNext",
					moduleResolution: "NodeNext",
					jsx: "react-jsx",
					strict: true,
					noEmit: true,
					skipLibCheck: true,
				},
				include: ["consumer.tsx"],
			},
			null,
			2,
		),
	);

	fs.writeFileSync(
		path.join(consumerDir, "consumer.tsx"),
		[
			"import { type AuthFlowCompletionOptions } from '@init/auth';",
			"import { createAuthProviderDataResolver } from '@init/auth/server';",
			"import { Tabs, TabsList, TabsTrigger, TabsContents, TabsContent, type TabsProps } from '@init/ui';",
			"import { resolvePhotonLocaleCodes, type PhotonLocaleItem } from '@init/settings-photon/server';",
			"import { settingsPhotonKit } from '@init/settings-photon';",
			"import { type PhotonInstallableKit } from '@init/photon';",
			"import { collectPhotonDocuments, setValueAtPath } from '@init/photon/server';",
			"import { basePhotonKit } from '@init/photon-base-kit/module';",
			"import { basePhotonDocuments } from '@init/photon-base-kit/documents';",
			"import { resolvePhotonMode } from '@init/photon/sdk';",
			"import { createDefaultWorkspacePanelRect, type PhotonHostPageProps, resolvePhotonHostCurrentWorkspace, resolvePhotonHostInterfaceLocale, resolveWorkspaceShortcutAction } from '@init/photon-nextjs';",
			"import { PhotonHostPage } from '@init/photon-nextjs/client';",
			"",
			"type Session = { user: { email: string }; token: string | null };",
			"const resolveProviderData = createAuthProviderDataResolver<Session>({",
			"  resolveSession: async () => ({ user: { email: 'admin@init.test' } }),",
			"  resolveToken: () => 'token',",
			"});",
			"const completionOptions: AuthFlowCompletionOptions = { refreshOnSuccess: true };",
			"const kit: PhotonInstallableKit = basePhotonKit;",
			"const settingsKit: PhotonInstallableKit = settingsPhotonKit;",
			"const locales: PhotonLocaleItem[] = [{ code: 'ru', label: 'RU', status: 'active', isDefault: true, sortOrder: 0 }];",
			"const localeCodes = resolvePhotonLocaleCodes(undefined, ['ru', 'en']);",
			"const docs = collectPhotonDocuments([kit]);",
			"const nextState = setValueAtPath({ page: { title: 'Draft' } }, 'page.title', 'Published');",
			"const mode = resolvePhotonMode('builder', true);",
			"const hostLocale = resolvePhotonHostInterfaceLocale('ru', 'en');",
			"const normalizedWorkspace = resolvePhotonHostCurrentWorkspace({ workspace: { ref: { profileId: 'profile-a', branch: 'main', revisionId: 'rev-7', readonly: true }, headRevisionId: 'rev-7' }, capabilities: { isReadonlyRevision: false } });",
			"const shortcut = resolveWorkspaceShortcutAction({ key: '3', ctrlKey: true, metaKey: false, shiftKey: true, altKey: false, target: null } as KeyboardEvent);",
			"const panelRect = createDefaultWorkspacePanelRect({ width: 1440, height: 900 });",
			"type AccountTabsProps = TabsProps<'account' | 'orders'>;",
			"const tabsValue: AccountTabsProps['value'] = 'account';",
			"const tabsView = (",
			"  <Tabs value={tabsValue} onValueChange={() => {}}>",
			"    <TabsList>",
			"      <TabsTrigger value='account'>Account</TabsTrigger>",
			"      <TabsTrigger value='orders'>Orders</TabsTrigger>",
			"    </TabsList>",
			"    <TabsContents>",
			"      <TabsContent value='account'>Account content</TabsContent>",
			"      <TabsContent value='orders'>Orders content</TabsContent>",
			"    </TabsContents>",
			"  </Tabs>",
			");",
			"let hostProps: PhotonHostPageProps<{ locale: string }> | null = null;",
			"const hostPage = PhotonHostPage;",
			"",
			"if (mode !== 'builder' || hostLocale !== 'ru' || shortcut?.kind !== 'set-mode' || shortcut.mode !== 'builder' || panelRect.width !== 420 || !docs.home || nextState.page.title !== 'Published' || !basePhotonDocuments.home || !completionOptions.refreshOnSuccess || settingsKit.key !== 'settings-photon' || locales[0]?.code !== 'ru' || localeCodes[1] !== 'en' || normalizedWorkspace?.ref.revisionId !== undefined || normalizedWorkspace?.ref.readonly !== false || typeof hostPage !== 'function' || tabsView.type !== Tabs) {",
			"  throw new Error('framework typing contract failed');",
			"}",
			"",
			"void resolveProviderData();",
			"hostProps = hostProps;",
			"",
		].join("\n"),
	);

	try {
		execFileSync(nextCommand, ["tsc", "--noEmit"], {
			cwd: consumerDir,
			encoding: "utf8",
			stdio: "pipe",
		});
	} catch (error) {
		const output =
			error && typeof error === "object" && "output" in error
				? (error.output as unknown[])
						.filter((chunk): chunk is string => typeof chunk === "string")
						.join("\n")
				: "";

		throw new Error(output || "Published framework declarations failed tsc");
	}
});

test("clean consumer Next.js app builds and boots with the packed framework packages", {
	concurrency: false,
}, async (t) => {
	const tarballs = getPackageTarballs();
	const consumerDir = fs.mkdtempSync(
		path.join(os.tmpdir(), "photon-framework-next-app-"),
	);

	t.after(() => {
		fs.rmSync(consumerDir, { force: true, recursive: true });
	});

	createConsumerPackage(consumerDir, {
		dependencies: {
			next: "16.0.8",
			react: "19.2.1",
			"react-dom": "19.2.1",
		},
		devDependencies: {
			"@types/node": "^24.10.0",
			"@types/react": "^19.2.14",
			"@types/react-dom": "^19.2.3",
			typescript: "^5.9.3",
		},
	});

	installConsumerPackages(consumerDir, Object.values(tarballs));
	writeConsumerAppFiles(consumerDir);

	execFileSync(nextCommand, ["next", "build"], {
		cwd: consumerDir,
		env: {
			...process.env,
			NEXT_TELEMETRY_DISABLED: "1",
		},
		stdio: "pipe",
	});

	const port = await getAvailablePort();
	const server = await startNextServer(consumerDir, port);

	t.after(async () => {
		await server.stop();
	});

	const response = await waitForHttpOk(`http://127.0.0.1:${port}`);
	const html = await response.text();

	assert.match(html, /framework-host-smoke/);
	assert.match(html, /data-testid="host-locale">en/);
	assert.match(html, /Photon Showcase/);
	assert.match(html, /data-testid="demo-doc">Photon Showcase/);
});
