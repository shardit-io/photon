import { NextResponse } from "next/server";
import { api } from "./backend-api";

const copyFormData = (source: FormData) => {
	const target = new FormData();

	for (const [key, value] of source.entries()) {
		target.append(key, value);
	}

	return target;
};

const resolveUpstreamContentType = (headers: unknown) => {
	if (typeof headers !== "object" || headers === null) {
		return null;
	}

	const candidate = (headers as Record<string, unknown>)["content-type"];

	if (typeof candidate === "string" && candidate.trim() !== "") {
		return candidate;
	}

	if (Array.isArray(candidate)) {
		const joined = candidate.join(", ").trim();

		return joined === "" ? null : joined;
	}

	return null;
};

const createForwardedResponse = ({
	body,
	status,
	contentType,
}: {
	body: unknown;
	status: number;
	contentType?: string | null;
}) => {
	if (typeof body === "string") {
		return new NextResponse(body, {
			status,
			headers: contentType ? { "content-type": contentType } : undefined,
		});
	}

	return NextResponse.json(body, {
		status,
		headers: contentType ? { "content-type": contentType } : undefined,
	});
};

export const forwardTemporaryUploadStore = async (request: Request) => {
	const upstream = await api.post(
		"/temporary-uploads/v1/uploads",
		copyFormData(await request.formData()),
		{
			headers: {
				accept: "application/json",
			},
			validateStatus: () => true,
		},
	);

	return createForwardedResponse({
		body: upstream.data,
		status: upstream.status,
		contentType: resolveUpstreamContentType(upstream.headers),
	});
};

export const forwardTemporaryUploadDelete = async (
	temporaryUploadId: string,
) => {
	const upstream = await api.delete(
		`/temporary-uploads/v1/uploads/${encodeURIComponent(temporaryUploadId)}`,
		{
			headers: {
				accept: "application/json",
			},
			validateStatus: () => true,
		},
	);

	return createForwardedResponse({
		body: upstream.data,
		status: upstream.status,
		contentType: resolveUpstreamContentType(upstream.headers),
	});
};
