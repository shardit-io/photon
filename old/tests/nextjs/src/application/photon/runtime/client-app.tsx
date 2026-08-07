"use client";

import { createCommercePhotonClientModule } from "@init/commerce-photon/client";
import { createPhotonClientApp } from "@init/photon-nextjs/client";
import { photonDemoSdkRuntime } from "@init/photon-nextjs/demo";
import { projectDemoPhotonKit } from "@src/application/demo";
import { setPhotonRequestLocale } from "@/src/application/api/backend-api";
import { AuthDialog, useAuthContext } from "@/src/application/auth/client";
import { discoveredPhotonKits } from "@/src/application/photon/generated/installable-kits";
import { discoveredPublicPhotonKits } from "@/src/application/photon/generated/public-installable-kits";
import { photonApp } from "@/src/application/photon/runtime/app";
import { Link, useRouter } from "@/src/i18n/navigation";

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
	},
	demoRuntime: photonDemoSdkRuntime,
	kits: [projectDemoPhotonKit, ...discoveredPhotonKits],
	publicKits: discoveredPublicPhotonKits,
	modules: [createCommercePhotonClientModule()],
});

export const PhotonPage = photonClientApp.AdminPage!;

export type PhotonPageProps = Parameters<typeof PhotonPage>[0];

export const PhotonPublicPage = photonClientApp.PublicPage!;

export type PhotonPublicPageProps = Parameters<typeof PhotonPublicPage>[0];
