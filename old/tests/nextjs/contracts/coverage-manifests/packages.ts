import type { CoverageTarget } from "./types";

export const packageCoverageTargets: Record<string, CoverageTarget> = {
	"@init/auth": {
		test: "contracts/auth-provider-data.contract.test.ts",
		mode: "contract",
	},
	"@init/auth-ui": {
		test: "tests-real/auth/auth-credentials.spec.ts",
		mode: "real-flow",
	},
	"@init/auth-photon": {
		test: "contracts/auth-provider-data.contract.test.ts",
		mode: "contract",
	},
	"@init/commerce": {
		test: "contracts/commerce-integration.contract.test.ts",
		mode: "contract",
	},
	"@init/commerce-profile-templates": {
		test: "contracts/commerce-integration.contract.test.ts",
		mode: "contract",
	},
	"@init/commerce-photon": {
		test: "contracts/commerce-integration.contract.test.ts",
		mode: "contract",
	},
	"@init/next-data-flow": {
		test: "contracts/auth-provider-data.contract.test.ts",
		mode: "contract",
	},
	"@init/publication": {
		test: "contracts/public-runtime-package-graph.contract.test.ts",
		mode: "contract",
	},
	"@init/publication-photon": {
		test: "contracts/public-runtime-package-graph.contract.test.ts",
		mode: "contract",
	},
	"@init/seo": {
		test: "contracts/public-runtime-package-graph.contract.test.ts",
		mode: "contract",
	},
	"@init/seo-photon": {
		test: "contracts/public-runtime-package-graph.contract.test.ts",
		mode: "contract",
	},
	"@init/settings-photon": {
		test: "contracts/public-runtime-package-graph.contract.test.ts",
		mode: "contract",
	},
	"@init/ui": {
		test: "tests-storybook-visual/package-visual-matrix.spec.ts",
		mode: "storybook",
	},
	"@init/photon": {
		test: "tests-state/state-regressions.test.ts",
		mode: "state",
	},
	"@init/photon-base-kit": {
		test: "tests-storybook-visual/package-visual-matrix.spec.ts",
		mode: "storybook",
	},
	"@init/photon-marketplaces-kit": {
		test: "contracts/marketplaces-kit-preset-documents.placeholder.test.ts",
		mode: "contract",
	},
	"@init/photon-nextjs": {
		test: "tests-state/state-regressions.test.ts",
		mode: "state",
	},
};
