import assert from "node:assert/strict";
import test from "node:test";
import { readSource } from "./support/source-paths";

test("admin preview and content modes read values from the same composed surface document", () => {
	const source = readSource(
		"pkg/npm/photon-foundation/photon-nextjs/src/components/photon-studio-surface.tsx",
	);

	assert.match(
		source,
		/import \{ composePhotonSurfaceDocument \} from "@init\/photon";/,
	);
	assert.match(
		source,
		/const publicSurfaceDocument = useMemo\(\s*\(\) => composePhotonSurfaceDocument\(page\.document, page\.site\),\s*\[page\.document, page\.site\],\s*\);/,
	);
	assert.match(
		source,
		/<PhotonPublicProvider\s+initialDocument=\{publicSurfaceDocument\}/,
	);
	assert.doesNotMatch(
		source,
		/<PhotonPublicProvider\s+initialDocument=\{page\.document\}/,
	);
});
