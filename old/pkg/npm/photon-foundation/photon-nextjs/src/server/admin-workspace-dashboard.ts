import type {
	PhotonWorkspaceDashboard,
	PhotonWorkspaceSelection,
} from "../api/photon-workspace.models";
import type { PhotonWorkspaceService } from "../api/photon-workspace.service";

type WorkspaceDashboardService = Pick<
	PhotonWorkspaceService,
	"resolveDashboard"
>;

const getErrorRecord = (error: unknown) =>
	typeof error === "object" && error !== null
		? (error as Record<string, unknown>)
		: null;

const readHttpStatus = (error: unknown): null | number => {
	const errorRecord = getErrorRecord(error);

	if (!errorRecord) {
		return null;
	}

	if (typeof errorRecord.status === "number") {
		return errorRecord.status;
	}

	if (typeof errorRecord.statusCode === "number") {
		return errorRecord.statusCode;
	}

	const responseRecord = getErrorRecord(errorRecord.response);

	if (!responseRecord) {
		return null;
	}

	if (typeof responseRecord.status === "number") {
		return responseRecord.status;
	}

	if (typeof responseRecord.statusCode === "number") {
		return responseRecord.statusCode;
	}

	return null;
};

export const isWorkspaceDashboardNotFoundError = (error: unknown) =>
	readHttpStatus(error) === 404;

export const resolveAdminWorkspaceDashboard = async ({
	selection,
	service,
}: {
	selection?: null | Partial<PhotonWorkspaceSelection>;
	service: WorkspaceDashboardService;
}): Promise<PhotonWorkspaceDashboard | null> => {
	try {
		return await service.resolveDashboard(selection);
	} catch (error) {
		if (isWorkspaceDashboardNotFoundError(error)) {
			return null;
		}

		throw error;
	}
};
