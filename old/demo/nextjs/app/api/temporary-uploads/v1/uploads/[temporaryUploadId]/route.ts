import { forwardTemporaryUploadDelete } from "@/src/application/api/temporary-uploads-route";

export const runtime = "nodejs";

export const DELETE = async (
	_request: Request,
	context: { params: Promise<{ temporaryUploadId: string }> },
) => {
	const { temporaryUploadId } = await context.params;

	return forwardTemporaryUploadDelete(temporaryUploadId);
};
