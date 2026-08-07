import { forwardTemporaryUploadStore } from "@/src/application/api/temporary-uploads-route";

export const runtime = "nodejs";

export const POST = async (request: Request) =>
	forwardTemporaryUploadStore(request);
