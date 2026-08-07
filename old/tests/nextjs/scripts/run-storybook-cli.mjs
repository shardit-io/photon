import { spawn } from "node:child_process";
import { existsSync, readdirSync, readFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const projectRoot = path.resolve(
	path.dirname(fileURLToPath(import.meta.url)),
	"..",
);

const resolveStorybookPackage = () => {
	const directPackage = path.join(
		projectRoot,
		"node_modules/storybook/package.json",
	);

	if (existsSync(directPackage)) {
		return directPackage;
	}

	const pnpmRoot = path.join(projectRoot, "node_modules/.pnpm");
	const candidates = existsSync(pnpmRoot)
		? readdirSync(pnpmRoot)
				.filter((entry) => entry.startsWith("storybook@"))
				.map((entry) =>
					path.join(pnpmRoot, entry, "node_modules/storybook/package.json"),
				)
		: [];
	const packageJson = candidates.find((candidate) => existsSync(candidate));

	if (!packageJson) {
		throw new Error("Unable to resolve the installed Storybook package.");
	}

	return packageJson;
};

const packageJsonPath = resolveStorybookPackage();
const packageJson = JSON.parse(readFileSync(packageJsonPath, "utf8"));
const bin = typeof packageJson.bin === "string" ? packageJson.bin : packageJson.bin?.storybook;

if (typeof bin !== "string") {
	throw new Error("Unable to resolve the Storybook binary from package metadata.");
}

const child = spawn(
	process.execPath,
	[path.resolve(path.dirname(packageJsonPath), bin), ...process.argv.slice(2)],
	{
		cwd: projectRoot,
		env: process.env,
		stdio: "inherit",
	},
);

child.on("exit", (code) => {
	process.exit(code ?? 1);
});
