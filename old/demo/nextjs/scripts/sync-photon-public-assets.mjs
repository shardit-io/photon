/**
 * Mirrors public assets shipped by `@init/photon-*` kits into the
 * Next.js demo's `public/` directory.
 *
 * Next.js can only serve static files from the app's own `public/`
 * folder — it cannot rewrite a request to a file inside
 * `node_modules`. Marketplace kits (e.g.
 * `@init/photon-marketplaces-kit`) ship per-family assets under
 * their own `public/marketplaces/<family>/` tree because the
 * kits are the canonical source for preset asset URLs referenced
 * from each family's scenario.
 *
 * To keep the kit as the source of truth while still serving the
 * referenced URLs from the demo, this script copies any
 * `node_modules/@init/<kit>/public/**` files into the demo's
 * `public/**` on `predev` / `prebuild`. The copy is idempotent: it
 * skips files whose destination is already byte-identical so repeated
 * runs are cheap.
 */
import { createHash } from "node:crypto";
import fs from "node:fs/promises";
import { createRequire } from "node:module";
import path from "node:path";
import { fileURLToPath } from "node:url";

const require = createRequire(import.meta.url);
const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const projectRoot = path.resolve(scriptDir, "..");
const packageJsonPath = path.join(projectRoot, "package.json");
const publicDir = path.join(projectRoot, "public");

const findInstalledPackageRoot = async (packageName) => {
	let resolvedEntryPath;

	try {
		resolvedEntryPath = require.resolve(packageName, {
			paths: [projectRoot],
		});
	} catch {
		return null;
	}

	let currentDir = path.dirname(resolvedEntryPath);

	while (true) {
		const candidatePath = path.join(currentDir, "package.json");

		try {
			const candidatePackageJson = JSON.parse(
				await fs.readFile(candidatePath, "utf8"),
			);

			if (candidatePackageJson.name === packageName) {
				return currentDir;
			}
		} catch {}

		const parentDir = path.dirname(currentDir);

		if (parentDir === currentDir) {
			return null;
		}

		currentDir = parentDir;
	}
};

const sha256OfFile = async (filePath) => {
	try {
		const buffer = await fs.readFile(filePath);
		return createHash("sha256").update(buffer).digest("hex");
	} catch {
		return null;
	}
};

const copyTreeIdempotent = async (sourceRoot, destinationRoot) => {
	let entries;

	try {
		entries = await fs.readdir(sourceRoot, { withFileTypes: true });
	} catch {
		return { copied: 0, skipped: 0 };
	}

	let copied = 0;
	let skipped = 0;

	await fs.mkdir(destinationRoot, { recursive: true });

	for (const entry of entries) {
		const sourcePath = path.join(sourceRoot, entry.name);
		const destinationPath = path.join(destinationRoot, entry.name);

		if (entry.isDirectory()) {
			const stats = await copyTreeIdempotent(sourcePath, destinationPath);
			copied += stats.copied;
			skipped += stats.skipped;
			continue;
		}

		if (!entry.isFile()) {
			continue;
		}

		const [sourceHash, destinationHash] = await Promise.all([
			sha256OfFile(sourcePath),
			sha256OfFile(destinationPath),
		]);

		if (sourceHash !== null && sourceHash === destinationHash) {
			skipped += 1;
			continue;
		}

		await fs.copyFile(sourcePath, destinationPath);
		copied += 1;
	}

	return { copied, skipped };
};

const packageJson = JSON.parse(await fs.readFile(packageJsonPath, "utf8"));
const dependencies = Object.keys(packageJson.dependencies ?? {}).sort();

let totalCopied = 0;
let totalSkipped = 0;

for (const packageName of dependencies) {
	if (!packageName.startsWith("@init/")) {
		continue;
	}

	const packageRoot = await findInstalledPackageRoot(packageName);

	if (packageRoot === null) {
		continue;
	}

	const sourcePublic = path.join(packageRoot, "public");

	try {
		const stat = await fs.stat(sourcePublic);

		if (!stat.isDirectory()) {
			continue;
		}
	} catch {
		continue;
	}

	const stats = await copyTreeIdempotent(sourcePublic, publicDir);
	totalCopied += stats.copied;
	totalSkipped += stats.skipped;

	if (stats.copied > 0) {
		console.log(
			`[sync-photon-public-assets] ${packageName}: copied ${stats.copied} file(s), skipped ${stats.skipped}`,
		);
	}
}

if (totalCopied === 0) {
	console.log(
		`[sync-photon-public-assets] up-to-date (${totalSkipped} file(s) checked)`,
	);
}
