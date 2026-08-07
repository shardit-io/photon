import { PhotonPage } from "@/src/application/photon/pages/photon-page";
import { photonServerApp } from "@/src/application/photon/runtime/server-app";

const PhotonAdminAccessDeniedPage = ({ locale }: { locale: string }) => (
	<main className="min-h-screen bg-[#f6f4ef] px-6 py-16 text-[#1b1b1f]">
		<section className="mx-auto flex min-h-[calc(100vh-8rem)] max-w-3xl flex-col justify-center">
			<p className="text-sm font-semibold uppercase tracking-[0.18em] text-[#8f5f2f]">
				Photon
			</p>
			<h1 className="mt-4 text-4xl font-semibold leading-tight sm:text-5xl">
				Access required
			</h1>
			<p className="mt-5 max-w-2xl text-base leading-7 text-[#4f4b45]">
				Your account is signed in, but it does not have Photon management
				permissions. Ask an administrator to grant access, or return to the
				public site.
			</p>
			<a
				href={`/${locale}`}
				className="mt-8 inline-flex w-fit items-center border border-[#1b1b1f] px-5 py-3 text-sm font-semibold text-[#1b1b1f] transition hover:bg-[#1b1b1f] hover:text-white"
			>
				Open public site
			</a>
		</section>
	</main>
);

const photonAdminRoute = photonServerApp.createAdminRoute({
	renderPage: (props) => (
		<PhotonPage {...(props as Parameters<typeof PhotonPage>[0])} />
	),
	renderAccessDenied: ({ locale }) => (
		<PhotonAdminAccessDeniedPage locale={locale} />
	),
});

export const generatePhotonAdminRouteMetadata =
	photonAdminRoute.generateMetadata;
export const renderPhotonAdminRoute = photonAdminRoute.render;
