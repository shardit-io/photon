import { dirname, resolve } from "node:path";
import { readFile, stat } from "node:fs/promises";
import { resolveSourcePath } from "./source-paths";

const existingFile = async (candidates: string[]) => {
	for (const candidate of candidates) {
		try {
			const fileStat = await stat(candidate);

			if (fileStat.isFile()) {
				return candidate;
			}
		} catch {
			// Try the next candidate.
		}
	}

	return null;
};

const packageJsonPathsByName = new Map<string, string>();

const findPackageJsonByName = async (packageName: string) => {
	const cached = packageJsonPathsByName.get(packageName);

	if (cached) {
		return cached;
	}

	const packageRoots = [
		"pkg/npm/auth-foundation/auth-photon/package.json",
		"pkg/npm/commerce-foundation/commerce-photon/package.json",
		"pkg/npm/publication-foundation/publication-photon/package.json",
		"pkg/npm/photon-foundation/photon/package.json",
		"pkg/npm/photon-foundation/photon-base-kit/package.json",
		"pkg/npm/photon-foundation/photon-nextjs/package.json",
	];

	for (const packageJsonRelativePath of packageRoots) {
		const packageJsonPath = resolveSourcePath(packageJsonRelativePath);
		const packageJson = JSON.parse(await readFile(packageJsonPath, "utf8"));

		packageJsonPathsByName.set(packageJson.name, packageJsonPath);
	}

	return packageJsonPathsByName.get(packageName) ?? null;
};

const resolvePackageExportTarget = (
	exportsField: unknown,
	subpath: string,
): string | null => {
	if (typeof exportsField === "string") {
		return subpath === "." ? exportsField : null;
	}

	if (!exportsField || typeof exportsField !== "object") {
		return null;
	}

	const exportValue = (exportsField as Record<string, unknown>)[subpath];

	if (typeof exportValue === "string") {
		return exportValue;
	}

	if (exportValue && typeof exportValue === "object") {
		for (const condition of ["source", "import", "default", "types"]) {
			const value = (exportValue as Record<string, unknown>)[condition];

			if (typeof value === "string") {
				return value;
			}
		}
	}

	return null;
};

const sourceEquivalentCandidates = (packageRoot: string, exportTarget: string) => {
	const resolvedTarget = resolve(packageRoot, exportTarget);
	const candidates = [resolvedTarget];

	if (exportTarget.startsWith("./dist/")) {
		const withoutDist = exportTarget.replace(/^\.\/dist\//, "./src/");
		const withoutDeclarationSuffix = withoutDist.replace(/\.d\.ts$/, ".ts");
		const withoutJsSuffix = withoutDeclarationSuffix.replace(/\.js$/, "");
		candidates.push(
			resolve(packageRoot, withoutDeclarationSuffix),
			resolve(packageRoot, `${withoutJsSuffix}.ts`),
			resolve(packageRoot, `${withoutJsSuffix}.tsx`),
		);
	}

	return candidates;
};

const parsePackageSpecifier = (specifier: string) => {
	const parts = specifier.split("/");
	const packageName = specifier.startsWith("@")
		? parts.slice(0, 2).join("/")
		: parts[0];
	const subpathParts = parts.slice(packageName.startsWith("@") ? 2 : 1);

	return {
		packageName,
		subpath: subpathParts.length === 0 ? "." : `./${subpathParts.join("/")}`,
	};
};

const parseModuleSpecifiers = (source: string) => {
	const specifiers = new Set<string>();
	const patterns = [
		/\bimport\s+(?!type\b)(?:[^"'()]*?\s+from\s+)?["']([^"']+)["']/g,
		/\bexport\s+(?!type\b)(?:[^"']*?\s+from\s+)["']([^"']+)["']/g,
	];

	for (const pattern of patterns) {
		for (const match of source.matchAll(pattern)) {
			if (match[1]) {
				specifiers.add(match[1]);
			}
		}
	}

	return [...specifiers];
};

export const resolveImport = async (fromFile: string, specifier: string) => {
	if (specifier.startsWith(".")) {
		const base = resolve(fromFile, "..", specifier);
		return existingFile([
			base,
			`${base}.ts`,
			`${base}.tsx`,
			`${base}.js`,
			`${base}.jsx`,
			resolve(base, "index.ts"),
			resolve(base, "index.tsx"),
		]);
	}

	if (!specifier.startsWith("@init/")) {
		return null;
	}

	const { packageName, subpath } = parsePackageSpecifier(specifier);
	const packageJsonPath = await findPackageJsonByName(packageName);

	if (!packageJsonPath) {
		return null;
	}

	const packageRoot = dirname(packageJsonPath);
	const packageJson = JSON.parse(await readFile(packageJsonPath, "utf8"));
	const exportTarget = resolvePackageExportTarget(packageJson.exports, subpath);

	if (!exportTarget) {
		return null;
	}

	return existingFile(sourceEquivalentCandidates(packageRoot, exportTarget));
};

export const collectReachableFiles = async (entries: string[]) => {
	const visited = new Set<string>();
	const queue = entries.map(resolveSourcePath);

	while (queue.length > 0) {
		const current = queue.pop();

		if (!current || visited.has(current)) {
			continue;
		}

		visited.add(current);
		const source = await readFile(current, "utf8");

		for (const specifier of parseModuleSpecifiers(source)) {
			const resolved = await resolveImport(current, specifier);

			if (resolved && !visited.has(resolved)) {
				queue.push(resolved);
			}
		}
	}

	return visited;
};
