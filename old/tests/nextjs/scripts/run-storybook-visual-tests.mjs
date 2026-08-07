import { spawn } from "node:child_process";
import { createReadStream, existsSync, statSync } from "node:fs";
import { createServer } from "node:http";
import path from "node:path";
import { fileURLToPath } from "node:url";

const projectRoot = path.resolve(
	path.dirname(fileURLToPath(import.meta.url)),
	"..",
);
const staticRoot = path.join(projectRoot, "storybook-static");
const port = Number(process.env.STORYBOOK_TEST_PORT ?? 6006);

const contentTypes = new Map([
	[".css", "text/css; charset=utf-8"],
	[".html", "text/html; charset=utf-8"],
	[".js", "text/javascript; charset=utf-8"],
	[".json", "application/json; charset=utf-8"],
	[".map", "application/json; charset=utf-8"],
	[".png", "image/png"],
	[".svg", "image/svg+xml"],
	[".txt", "text/plain; charset=utf-8"],
	[".webp", "image/webp"],
]);

const resolveStaticFile = (requestUrl) => {
	const url = new URL(requestUrl ?? "/", "http://127.0.0.1");
	const decodedPath = decodeURIComponent(url.pathname);
	const safePath = path
		.normalize(decodedPath)
		.replace(/^(\.\.(\/|\\|$))+/, "")
		.replace(/^\/+/, "");
	const requested = path.join(staticRoot, safePath);
	const candidate =
		existsSync(requested) && statSync(requested).isDirectory()
			? path.join(requested, "index.html")
			: requested;

	if (existsSync(candidate) && statSync(candidate).isFile()) {
		return candidate;
	}

	return path.join(staticRoot, "index.html");
};

const server = createServer((request, response) => {
	const filePath = resolveStaticFile(request.url);
	const extension = path.extname(filePath);

	response.setHeader(
		"content-type",
		contentTypes.get(extension) ?? "application/octet-stream",
	);
	createReadStream(filePath).pipe(response);
});

await new Promise((resolve, reject) => {
	server.once("error", reject);
	server.listen(port, "127.0.0.1", resolve);
});

const storybookUrl = `http://127.0.0.1:${port}`;
const testProcess = spawn(
	"pnpm",
	[
		"exec",
		"playwright",
		"test",
		"-c",
		"playwright.storybook.config.ts",
	],
	{
		cwd: projectRoot,
		env: {
			...process.env,
			STORYBOOK_URL: storybookUrl,
		},
		stdio: "inherit",
	},
);

const exitCode = await new Promise((resolve) => {
	testProcess.on("exit", (code) => resolve(code ?? 1));
});

await new Promise((resolve) => server.close(resolve));
process.exit(exitCode);
