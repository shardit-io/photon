import {
	getAuthenticatedApiHeaders,
	loginAsSeededAdminByCookie,
} from "../support/auth";
import { getApiBaseUrl } from "../support/stack";
import { expect, test } from "../support/test";

const PNG_BYTES = [
	0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a, 0x00, 0x00, 0x00, 0x0d, 0x49,
	0x48, 0x44, 0x52, 0x00, 0x00, 0x00, 0x01, 0x00, 0x00, 0x00, 0x01, 0x08, 0x06,
	0x00, 0x00, 0x00, 0x1f, 0x15, 0xc4, 0x89, 0x00, 0x00, 0x00, 0x0a, 0x49, 0x44,
	0x41, 0x54, 0x78, 0x9c, 0x63, 0x00, 0x01, 0x00, 0x00, 0x05, 0x00, 0x01, 0x0d,
	0x0a, 0x2d, 0xb4, 0x00, 0x00, 0x00, 0x00, 0x49, 0x45, 0x4e, 0x44, 0xae, 0x42,
	0x60, 0x82,
];

test("temporary uploads endpoint accepts multipart payloads", async ({
	baseURL,
	page,
	request,
}) => {
	await page.goto("/en", { waitUntil: "domcontentloaded" });
	await loginAsSeededAdminByCookie({ baseURL, page, request });

	const response = await request.post(
		`${getApiBaseUrl()}/temporary-uploads/v1/uploads`,
		{
			multipart: {
				file: {
					name: "proxy-upload.png",
					mimeType: "image/png",
					buffer: Buffer.from(PNG_BYTES),
				},
				context: "photon",
				"metadata[documentId]": "proxy-upload-document",
				"metadata[blockId]": "proxy-upload-block",
				"metadata[path]": "hero.image",
			},
			headers: await getAuthenticatedApiHeaders(page),
		},
	);

	const result = {
		status: response.status(),
		payload: (await response.json()) as {
			upload?: {
				id?: string;
				kind?: string;
				name?: string;
				url?: string;
			};
		},
	};

	expect(result.status).toBe(201);
	expect(result.payload.upload?.kind).toBe("temporary-upload");
	expect(result.payload.upload?.id).toBeTruthy();
	expect(result.payload.upload?.name).toContain("proxy-upload");
	expect(result.payload.upload?.url).toBeTruthy();
});

test("same-origin Next temporary upload proxy forwards multipart store and delete", async ({
	baseURL,
	page,
	request,
}) => {
	await page.goto("/en", { waitUntil: "domcontentloaded" });
	await loginAsSeededAdminByCookie({ baseURL, page, request });
	await page.reload({ waitUntil: "domcontentloaded" });

	const stored = await page.evaluate(
		async ({ pngBytes }) => {
			const formData = new FormData();

			formData.set(
				"file",
				new File([new Uint8Array(pngBytes)], "same-origin-proxy-upload.png", {
					type: "image/png",
				}),
			);
			formData.set("context", "photon");
			formData.set("metadata[documentId]", "same-origin-document");
			formData.set("metadata[blockId]", "same-origin-block");
			formData.set("metadata[path]", "body.snapshot");

			const response = await fetch("/api/temporary-uploads/v1/uploads", {
				body: formData,
				method: "POST",
			});

			return {
				payload: (await response.json()) as {
					upload?: {
						id?: string;
						kind?: string;
					};
				},
				status: response.status,
			};
		},
		{ pngBytes: PNG_BYTES },
	);

	expect(stored.status).toBe(201);
	expect(stored.payload.upload?.kind).toBe("temporary-upload");
	expect(stored.payload.upload?.id).toBeTruthy();

	const deleted = await page.evaluate(
		async ({ temporaryUploadId }) => {
			const response = await fetch(
				`/api/temporary-uploads/v1/uploads/${temporaryUploadId}`,
				{
					method: "DELETE",
				},
			);

			return {
				payload: (await response.json()) as {
					deleted?: boolean;
				},
				status: response.status,
			};
		},
		{
			temporaryUploadId: stored.payload.upload?.id ?? "",
		},
	);

	expect(deleted.status).toBe(200);
	expect(deleted.payload.deleted).toBe(true);
});
