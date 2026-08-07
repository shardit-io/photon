"use client";

import { AppRouterState } from "@init/photon-nextjs/app-router-state";
import { useEffect } from "react";
import "./globals.css";

export default function GlobalError({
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
		<html lang="en">
			<body>
				<AppRouterState
					title="The application shell failed to boot"
					description="A root-level Next.js error interrupted startup. This screen replaces the raw dev fallback so the app can recover cleanly while you keep working."
					actionLabel="Retry app boot"
					onAction={reset}
				/>
			</body>
		</html>
	);
}
