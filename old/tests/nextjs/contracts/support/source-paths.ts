import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

export const repoRoot = path.resolve(
	path.dirname(fileURLToPath(import.meta.url)),
	"..",
	"..",
	"..",
);

const packageRoot = () => {
	const configuredRoot =
		process.env.PACKAGE_ROOT?.trim() ?? process.env.RX_PKG_ROOT?.trim();
	const resolveHostfsPath = (candidate: string) => {
		if (fs.existsSync(candidate)) {
			return candidate;
		}

		if (path.isAbsolute(candidate) && !candidate.startsWith("/hostfs/")) {
			const hostfsCandidate = path.join("/hostfs", candidate);

			if (fs.existsSync(hostfsCandidate)) {
				return hostfsCandidate;
			}
		}

		return candidate;
	};

	if (configuredRoot) {
		return resolveHostfsPath(path.resolve(configuredRoot));
	}

	const workspacePackageRoot = path.join(repoRoot, "pkg");

	try {
		const linkTarget = fs.readlinkSync(workspacePackageRoot);
		const resolvedLinkTarget = path.isAbsolute(linkTarget)
			? linkTarget
			: path.resolve(path.dirname(workspacePackageRoot), linkTarget);

		return resolveHostfsPath(resolvedLinkTarget);
	} catch {
		return resolveHostfsPath(workspacePackageRoot);
	}
};

export const resolveSourcePath = (relativePath: string) => {
	const workspacePath = path.join(repoRoot, relativePath);

	if (fs.existsSync(workspacePath)) {
		return workspacePath;
	}

	if (relativePath.startsWith("pkg/")) {
		return path.join(packageRoot(), relativePath.slice("pkg/".length));
	}

	return workspacePath;
};

export const readSource = (relativePath: string) =>
	fs.readFileSync(resolveSourcePath(relativePath), "utf8");
