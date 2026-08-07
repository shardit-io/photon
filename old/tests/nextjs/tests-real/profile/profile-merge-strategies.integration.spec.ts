import { getApiBaseUrl, getE2eTestEndpointHeaders } from "../support/stack";
import { expect, test } from "../support/test";

test("workspace merge strategies are covered on the real laravel backend", async () => {
	const response = await fetch(
		`${getApiBaseUrl().replace(/\/api$/, "")}/__testing/profile-merge-strategies`,
		{
			headers: getE2eTestEndpointHeaders(),
			method: "POST",
		},
	);

	expect(response.ok).toBe(true);
});
