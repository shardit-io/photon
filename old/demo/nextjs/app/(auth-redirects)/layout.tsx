import { Toaster } from "@init/ui";
import type { ReactNode } from "react";
import { AuthProvider, authRuntimeHooks } from "@/src/application/auth/client";

export default function RootAuthLayout({ children }: { children: ReactNode }) {
	return (
		<AuthProvider initialState={null} hooks={authRuntimeHooks}>
			{children}
			<Toaster />
		</AuthProvider>
	);
}
