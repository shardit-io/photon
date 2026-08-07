import { test as base, expect } from "@playwright/test";
import { resetLaravelDatabase } from "./stack";

const shouldResetLaravelDatabase =
	process.env.E2E_SKIP_DB_RESET !== "1" &&
	process.env.E2E_DB_RESET_MODE !== "none";

base.beforeEach(async () => {
	if (!shouldResetLaravelDatabase) {
		return;
	}

	await resetLaravelDatabase();
});

export const test = base;
export { expect };
