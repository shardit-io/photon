import { AppRouterState } from "@init/photon-nextjs/app-router-state";

export default function NotFound() {
	return (
		<AppRouterState
			title="This route does not exist"
			description="The requested page was not found in the current website runtime. Return to the homepage or switch back into the main builder surface."
		/>
	);
}
