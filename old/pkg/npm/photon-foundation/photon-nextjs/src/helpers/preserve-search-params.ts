export const photonPreservedQueryParamKeys = new Set([
	"photonProfile",
	"photonBranch",
	"photonRevision",
	"mode",
	"contentLocale",
]);

export const preservePhotonSearchParams = (
	currentParams: URLSearchParams,
	targetPathname: string,
) => {
	const nextParams = new URLSearchParams();

	currentParams.forEach((value, key) => {
		if (photonPreservedQueryParamKeys.has(key)) {
			nextParams.append(key, value);
		}
	});

	if (targetPathname === "/checkout") {
		const checkoutStep = currentParams.get("checkoutStep");

		if (checkoutStep) {
			nextParams.set("checkoutStep", checkoutStep);
		}
	}

	return nextParams;
};
