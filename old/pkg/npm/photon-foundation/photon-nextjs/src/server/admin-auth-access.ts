import { resolvePhotonAccess } from "@init/photon/sdk";

type AuthStateLike = {
	user?: {
		permissions?: string[] | null;
		role?: string | null;
	} | null;
} | null;

export type PhotonAdminAuthAccessResult<AuthState> = {
	access: ReturnType<typeof resolvePhotonAccess>;
	authState: AuthState;
	isAuthenticated: boolean;
};

export const resolvePhotonAdminAuthAccess = async <AuthState>({
	demoAccessAllowed,
	resolveAuthProviderData,
}: {
	demoAccessAllowed: boolean;
	resolveAuthProviderData: () => Promise<AuthState>;
}): Promise<PhotonAdminAuthAccessResult<AuthState>> => {
	const authState = await resolveAuthProviderData();
	const authStateLike = authState as AuthStateLike;
	const access = resolvePhotonAccess(authStateLike, {
		demoAccessAllowed,
	});

	return {
		access,
		authState,
		isAuthenticated: Boolean(authStateLike?.user),
	};
};
