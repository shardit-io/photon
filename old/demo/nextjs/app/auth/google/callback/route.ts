import { createGoogleAuthCallbackRouteHandler } from "@init/auth/nextjs";
import { api } from "@/src/application/api/backend-api";

export const GET = createGoogleAuthCallbackRouteHandler({
	api,
});
