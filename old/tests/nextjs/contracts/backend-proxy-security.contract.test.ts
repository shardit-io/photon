import assert from "node:assert/strict";
import fs from "node:fs";
import test from "node:test";
import { readSource, resolveSourcePath } from "./support/source-paths";

test("legacy backend proxy attack surface is absent from the Next.js app", () => {
	assert.equal(
		fs.existsSync(resolveSourcePath("nextjs/app/api/backend/[...path]/route.ts")),
		false,
	);
	assert.equal(
		fs.existsSync(
			resolveSourcePath("nextjs/src/modules/core/api/backend-proxy-registry.ts"),
		),
		false,
	);
});

test("app-owned backend API keeps concrete auth and visitor-session transport policy", () => {
	const source = readSource("nextjs/src/application/api/backend-api.ts");

	assert.match(source, /createAuthAxiosClient/);
	assert.match(source, /VISITOR_SESSION_COOKIE/);
	assert.match(source, /VISITOR_SESSION_HEADER/);
});
