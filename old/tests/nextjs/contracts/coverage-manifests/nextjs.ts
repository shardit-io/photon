import type { CoverageTarget } from "./types";

export const nextRouteCoverageTargets: Record<string, CoverageTarget> = {
	"app/api/temporary-uploads/v1/uploads/route.ts": {
		test: "tests-real/backend/backend-proxy-upload.spec.ts",
		mode: "real-flow",
	},
	"app/api/temporary-uploads/v1/uploads/[temporaryUploadId]/route.ts": {
		test: "tests-real/backend/backend-proxy-upload.spec.ts",
		mode: "real-flow",
	},
	"app/auth/google/callback/route.ts": {
		test: "tests-real/auth/auth-credentials.spec.ts",
		mode: "real-flow",
	},
};

export const nextPageCoverageTargets: Record<string, CoverageTarget> = {
	"app/(auth-redirects)/forgot-password/page.tsx": {
		test: "contracts/auth-password-recovery.contract.test.ts",
		mode: "contract",
	},
	"app/(auth-redirects)/login/page.tsx": {
		test: "tests-real/auth/auth-credentials.spec.ts",
		mode: "real-flow",
	},
	"app/(auth-redirects)/register/page.tsx": {
		test: "tests-real/auth/auth-credentials.spec.ts",
		mode: "real-flow",
	},
	"app/(auth-redirects)/reset-password/page.tsx": {
		test: "contracts/auth-password-recovery.contract.test.ts",
		mode: "contract",
	},
	"app/(auth-redirects)/verify-email/page.tsx": {
		test: "contracts/auth-password-recovery.contract.test.ts",
		mode: "contract",
	},
	"app/[locale]/[[...path]]/page.tsx": {
		test: "tests-real/runtime/public-runtime-payload.spec.ts",
		mode: "real-flow",
	},
	"app/[locale]/photon-admin/[[...path]]/page.tsx": {
		test: "tests-real/editor/mode-switching.spec.ts",
		mode: "real-flow",
	},
};
