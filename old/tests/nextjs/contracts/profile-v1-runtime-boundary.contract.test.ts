import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import test from "node:test";
import { readSource, resolveSourcePath } from "./support/source-paths";

const phpPackage = (relativePath: string) =>
	`pkg/php/photon-foundation/photon/${relativePath}`;

const workspaceRoot = path.resolve(resolveSourcePath("."), "..");
const demoAuthorizerPath = path.join(
	workspaceRoot,
	"demo/laravel/app/Photon/AppPhotonAuthorizer.php",
);

const normalizePhp = (source: string) => source.replace(/\s+/g, " ");

const walkPhp = (root: string): string[] => {
	if (!fs.existsSync(root)) {
		return [];
	}

	return fs.readdirSync(root, { withFileTypes: true }).flatMap((entry) => {
		const file = path.join(root, entry.name);

		if (entry.isDirectory()) {
			return walkPhp(file);
		}

		return entry.isFile() && entry.name.endsWith(".php") ? [file] : [];
	});
};

test("profile v1 runtime reads only projection-backed profile state", () => {
	const manager = readSource(
		phpPackage("src/Profiles/Services/WebsiteProfileManager.php"),
	);
	const createBranchHandler = readSource(
		phpPackage("src/Profile/Handlers/CreateBranchHandler.php"),
	);
	const profileProjector = readSource(
		phpPackage("src/Profile/Projectors/ProfileProjector.php"),
	);
	const authorizer = fs.readFileSync(demoAuthorizerPath, "utf8");

	assert.match(manager, /ProfileView::query\(\)/);
	assert.match(manager, /ProfileRevisionView::query\(\)/);
	assert.match(manager, /ProfileBranchProjectionReader/);
	assert.doesNotMatch(manager, /ImportedProfileBranchReader/);
	assert.doesNotMatch(manager, /WebsiteProfile::query\(\)/);
	assert.doesNotMatch(manager, /WebsiteProfileRevision::query\(\)/);
	assert.doesNotMatch(manager, /resolveLegacyWorkspace/);
	assert.doesNotMatch(manager, /profilePayloadFromLegacy/);
	assert.doesNotMatch(manager, /revisionPayloadFromLegacy/);

	assert.match(createBranchHandler, /ProfileBranchProjectionReader/);
	assert.doesNotMatch(createBranchHandler, /ImportedProfileBranchReader/);
	assert.match(profileProjector, /ProfileBranchProjectionWriter/);
	assert.doesNotMatch(profileProjector, /ImportedProfileBranchReader/);

	assert.match(authorizer, /ProfileBranchProjectionReader/);
	assert.doesNotMatch(authorizer, /DB::table\(['"]photon_profile_branches['"]\)/);
});

test("profile v1 runtime does not write legacy profile tables directly", () => {
	const runtimeRoots = [
		resolveSourcePath(phpPackage("src/Profiles")),
		resolveSourcePath(phpPackage("src/Profile/Handlers")),
		resolveSourcePath(phpPackage("src/Profile/Projectors")),
		resolveSourcePath(phpPackage("src/Workspace")),
		path.dirname(demoAuthorizerPath),
	];
	for (const root of runtimeRoots) {
		assert.ok(fs.existsSync(root), `Runtime source root must exist: ${root}`);
	}

	const forbiddenWritePatterns = [
		/DB::table\(\s*['"]photon_profiles['"]\s*\)\s*->\s*(insert|insertOrIgnore|insertGetId|update|updateOrInsert|upsert|delete|truncate)\b/,
		/DB::table\(\s*['"]photon_profile_revisions['"]\s*\)\s*->\s*(insert|insertOrIgnore|insertGetId|update|updateOrInsert|upsert|delete|truncate)\b/,
		/WebsiteProfile::query\(\)\s*->\s*(create|forceCreate|firstOrCreate|updateOrCreate|insert|insertOrIgnore|insertGetId|update|updateOrInsert|upsert|delete|truncate)\b/,
		/WebsiteProfileRevision::query\(\)\s*->\s*(create|forceCreate|firstOrCreate|updateOrCreate|insert|insertOrIgnore|insertGetId|update|updateOrInsert|upsert|delete|truncate)\b/,
	];
	const violations = runtimeRoots
		.flatMap(walkPhp)
		.map((file) => ({
			file,
			source: normalizePhp(fs.readFileSync(file, "utf8")),
		}))
		.flatMap(({ file, source }) =>
			forbiddenWritePatterns
				.filter((pattern) => pattern.test(source))
				.map((pattern) => `${file}: ${pattern}`),
		);

	assert.deepEqual(violations, []);
});
