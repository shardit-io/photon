"use client";

import { createAuthDialogSurfaceRenderer } from "@init/auth-photon/public";
import { createCommercePhotonClientModule } from "@init/commerce-photon/client";
import type { PhotonInteractionSurfaceRendererMap } from "@init/photon";
import { createPhotonClientApp } from "@init/photon-nextjs/client";
import { photonDemoSdkRuntime } from "@init/photon-nextjs/demo";
import { projectDemoPhotonKit } from "@src/application/demo";
import { setPhotonRequestLocale } from "@/src/application/api/backend-api";
import {
	AuthDialog,
	ForgotPasswordPage,
	LoginPage,
	RegisterPage,
	ResetPasswordPage,
	useAuthContext,
	VerifyEmailPage,
} from "@/src/application/auth/client";
import { discoveredPhotonKits } from "@/src/application/photon/generated/installable-kits";
import { discoveredPublicPhotonKits } from "@/src/application/photon/generated/public-installable-kits";
import { photonApp } from "@/src/application/photon/runtime/app";
import { Link, useRouter } from "@/src/i18n/navigation";

const wrapAuthDialogSurfaceRenderer = ({
	defaultRenderers,
}: {
	defaultRenderers: PhotonInteractionSurfaceRendererMap;
}) => {
	const defaultAuthDialog = defaultRenderers["auth.dialog"];
	const DefaultAuthDialog = defaultAuthDialog;
	return {
		...defaultRenderers,
		"auth.dialog": createAuthDialogSurfaceRenderer({
			renderRuntimeDialog: (props) =>
				DefaultAuthDialog ? <DefaultAuthDialog {...props} /> : null,
		}),
	};
};

export const photonClientApp = createPhotonClientApp(photonApp, {
	locale: {
		setRequestLocale: setPhotonRequestLocale,
	},
	router: {
		Link,
		useRouter,
	},
	auth: {
		useContext: useAuthContext,
		Dialog: AuthDialog,
		pages: {
			"forgot-password": ForgotPasswordPage,
			login: LoginPage,
			register: RegisterPage,
			"reset-password": ResetPasswordPage,
			"verify-email": VerifyEmailPage,
		},
	},
	demoRuntime: photonDemoSdkRuntime,
	kits: [projectDemoPhotonKit, ...discoveredPhotonKits],
	publicKits: discoveredPublicPhotonKits,
	modules: [createCommercePhotonClientModule()],
	adminInteractionSurfaceRenderers: wrapAuthDialogSurfaceRenderer,
	publicInteractionSurfaceRenderers: wrapAuthDialogSurfaceRenderer,
});

const PhotonAdminPage = photonClientApp.AdminPage;
const PhotonRuntimePublicPage = photonClientApp.PublicPage;

if (!PhotonAdminPage || !PhotonRuntimePublicPage) {
	throw new Error("Photon client app did not expose required page components.");
}

export const PhotonPage = PhotonAdminPage;

export type PhotonPageProps = Parameters<typeof PhotonPage>[0];

export const PhotonPublicPage = PhotonRuntimePublicPage;

export type PhotonPublicPageProps = Parameters<typeof PhotonPublicPage>[0];
