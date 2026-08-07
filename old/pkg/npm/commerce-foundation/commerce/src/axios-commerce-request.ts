import type { CommerceRequest, CommerceRequestInput } from "./types";

export type CommerceAxiosLike = {
	request<T = unknown>(config: {
		url: string;
		method?: "DELETE" | "GET" | "PATCH" | "POST";
		params?: Record<string, unknown>;
		data?: unknown;
		headers?: Record<string, string>;
	}): Promise<{ data: T }>;
};

export const createAxiosCommerceRequest =
	(client: CommerceAxiosLike): CommerceRequest =>
	async <T>(input: CommerceRequestInput): Promise<T> => {
		const { path, method = "GET", params, body, headers } = input;
		const response = await client.request<T>({
			url: path,
			method,
			params,
			data: body,
			headers,
		});

		return response.data;
	};
