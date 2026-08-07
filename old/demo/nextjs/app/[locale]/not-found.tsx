import { AppRouterState } from "@init/photon-nextjs/app-router-state";

export default function LocaleNotFound() {
	return (
		<AppRouterState
			title="Page not found"
			description="This page is not available in the current locale, or it has not been published yet. The shell is still online — return to the homepage or pick another language."
		/>
	);
}
