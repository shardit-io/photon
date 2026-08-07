"use client";

import { AppRouterState } from "@init/photon-nextjs/app-router-state";
import { useEffect } from "react";

export default function RouteErrorBoundary({
	error,
	reset,
}: {
	error: Error & { digest?: string };
	reset: () => void;
}) {
	useEffect(() => {
		console.error(error);
	}, [error]);

	return (
		<AppRouterState
			title="The page hit a runtime fault"
			description="The builder shell is still online, but this route threw while rendering. Use the recovery action to retry the request without dropping into a hard-refresh loop."
			actionLabel="Retry render"
			onAction={reset}
		/>
	);
}
