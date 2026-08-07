import assert from "node:assert/strict";
import test from "node:test";
import {
	resolveE2eApiBaseUrl,
	resolveE2eAppBaseUrl,
} from "../tests-real/support/e2e-defaults";
import { createE2eStack } from "../tests-real/support/stack";
import { readSource } from "./support/source-paths";

const withEnv = <T>(
	env: Record<string, string | undefined>,
	callback: () => T | Promise<T>,
): T | Promise<T> => {
	const previous = new Map(
		Object.keys(env).map((key) => [key, process.env[key]] as const),
	);

	for (const [key, value] of Object.entries(env)) {
		if (value === undefined) {
			delete process.env[key];
		} else {
			process.env[key] = value;
		}
	}

	const restore = () => {
		for (const [key, value] of previous.entries()) {
			if (value === undefined) {
				delete process.env[key];
			} else {
				process.env[key] = value;
			}
		}
	};

	try {
		const result = callback();

		if (result instanceof Promise) {
			return result.finally(restore);
		}

		restore();
		return result;
	} catch (error) {
		restore();
		throw error;
	}
};

test("dev-compose E2E preset resolves Playwright and stack defaults for in-container execution", () => {
	withEnv(
		{
			API_ENDPOINT: undefined,
			E2E_BASE_URL: undefined,
			E2E_STACK_PRESET: "dev-compose",
		},
		() => {
			assert.equal(resolveE2eAppBaseUrl(), "http://127.0.0.1:3000");
			assert.equal(resolveE2eApiBaseUrl(), "http://laravel:8000/api");
		},
	);
});

test("e2e-compose E2E preset resolves Playwright and stack defaults to the e2e ports", () => {
	withEnv(
		{
			API_ENDPOINT: undefined,
			E2E_BASE_URL: undefined,
			E2E_STACK_PRESET: undefined,
		},
		() => {
			assert.equal(resolveE2eAppBaseUrl(), "http://127.0.0.1:3310");
			assert.equal(resolveE2eApiBaseUrl(), "http://127.0.0.1:8310/api");
		},
	);
});

test("E2E explicit URLs override preset defaults", () => {
	withEnv(
		{
			API_ENDPOINT: "http://127.0.0.1:9100/api",
			E2E_BASE_URL: "http://127.0.0.1:9101",
			E2E_STACK_PRESET: "dev-compose",
		},
		() => {
			assert.equal(resolveE2eAppBaseUrl(), "http://127.0.0.1:9101");
			assert.equal(resolveE2eApiBaseUrl(), "http://127.0.0.1:9100/api");
		},
	);
});

test("public runtime request-budget E2E requires Laravel log collection through the testing endpoint", () => {
	const source = [
		readSource("nextjs/tests-real/runtime/public-runtime-payload.spec.ts"),
		readSource("nextjs/tests-real/support/public-runtime-payload.ts"),
	].join("\n");

	assert.match(source, /Laravel log request-budget collection is required/);
	assert.match(source, /__testing\/request-counts/);
	assert.doesNotMatch(
		source,
		/new Map\(trackedApiEndpoints\.map\(\(endpoint\) => \[endpoint, 0\]\)\)/,
	);
	assert.doesNotMatch(source, /node:child_process/);
	assert.doesNotMatch(source, /docker/);
});

test("real E2E database reset uses the guarded Laravel testing endpoint instead of Docker exec", () => {
	const source = readSource("nextjs/tests-real/support/stack.ts");
	const routesSource = readSource("laravel/routes/web.php");
	const composeSource = readSource("docker-compose.yml");
	const e2eEnvExample = readSource(".env.e2e.example");

	assert.match(source, /__testing\/reset-database/);
	assert.match(source, /E2E_ENABLE_TEST_ENDPOINTS=true/);
	assert.match(source, /E2E_TEST_ENDPOINT_TOKEN is required/);
	assert.match(source, /X-E2E-Test-Token/);
	assert.doesNotMatch(source, /node:child_process/);
	assert.doesNotMatch(source, /docker/);
	assert.doesNotMatch(source, /E2E_LARAVEL_CONTAINER/);
	assert.match(routesSource, /E2E_ENABLE_TEST_ENDPOINTS/);
	assert.match(routesSource, /E2E_TEST_ENDPOINT_TOKEN/);
	assert.match(routesSource, /E2E_ALLOW_DATABASE_RESET/);
	assert.match(routesSource, /photon_e2e_db/);
	assert.match(routesSource, /laravel_test_db/);
	assert.match(routesSource, /hash_equals/);
	assert.match(routesSource, /X-E2E-Test-Token/);
	assert.match(routesSource, /migrate:fresh/);
	assert.match(
		composeSource,
		/APP_KEY: base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=/,
	);
	assert.match(
		composeSource,
		/sed -i 's\|\^APP_KEY=\.\*\|APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=\|'/,
	);
	assert.match(
		composeSource,
		/sed -i 's\|\^E2E_ENABLE_TEST_ENDPOINTS=\.\*\|E2E_ENABLE_TEST_ENDPOINTS=true\|'/,
	);
	assert.match(composeSource, /E2E_ALLOW_DATABASE_RESET/);
	assert.match(
		composeSource,
		/E2E_TEST_ENDPOINT_TOKEN must be generated per run/,
	);
	assert.match(
		composeSource,
		/E2E_TEST_ENDPOINT_TOKEN=\$\$E2E_TEST_ENDPOINT_TOKEN/,
	);
	assert.match(composeSource, /php artisan optimize:clear --ansi/);
	assert.match(composeSource, /E2E_TEST_ENDPOINT_TOKEN/);
	assert.match(e2eEnvExample, /^E2E_TEST_ENDPOINT_TOKEN=change-me$/m);
	assert.doesNotMatch(e2eEnvExample, /^E2E_TEST_ENDPOINT_TOKEN=[a-f0-9]{64}$/m);
});

test("real E2E database reset rejects disabled testing endpoint before stack wait", async () => {
	let resetCalls = 0;
	let waitCalls = 0;

	await withEnv(
		{
			E2E_TEST_ENDPOINT_TOKEN:
				"test-endpoint-token-123456789012345678901234567890",
		},
		async () => {
			const stack = createE2eStack({
				fetch: (async (input: string | URL | Request) => {
					const url = String(input);

					if (url.includes("/__testing/reset-database")) {
						resetCalls += 1;

						return new Response(null, { status: 404 });
					}

					waitCalls += 1;

					return new Response(null, { status: 200 });
				}) as typeof fetch,
			});

			await assert.rejects(
				() => stack.resetLaravelDatabase(),
				/Laravel testing database reset returned HTTP 404/,
			);
		},
	);

	assert.equal(resetCalls, 1);
	assert.equal(waitCalls, 0);
});

test("real E2E database reset refuses to call guarded endpoints without token env", async () => {
	let fetchCalls = 0;
	const stack = createE2eStack({
		fetch: (async () => {
			fetchCalls += 1;

			return new Response(null, { status: 200 });
		}) as typeof fetch,
	});

	await withEnv(
		{
			E2E_TEST_ENDPOINT_TOKEN: undefined,
		},
		async () => {
			await assert.rejects(
				() => stack.resetLaravelDatabase(),
				/E2E_TEST_ENDPOINT_TOKEN is required/,
			);
		},
	);

	assert.equal(fetchCalls, 0);
});

test("real E2E database reset defaults to deterministic per-test isolation", async () => {
	let resetCalls = 0;

	const fetchAdapter = (async (input: string | URL | Request) => {
		const url = String(input);

		if (url.includes("/__testing/reset-database")) {
			resetCalls += 1;
		}

		return new Response(null, { status: 200 });
	}) as typeof fetch;

	await withEnv(
		{
			E2E_DB_RESET_MODE: undefined,
			E2E_STACK_PRESET: undefined,
			E2E_TEST_ENDPOINT_TOKEN:
				"test-endpoint-token-123456789012345678901234567890",
			API_ENDPOINT: "http://api.test/api",
			E2E_BASE_URL: "http://app.test",
		},
		async () => {
			const stack = createE2eStack({ fetch: fetchAdapter });

			await stack.resetLaravelDatabase();
			await stack.resetLaravelDatabase();
		},
	);

	assert.equal(resetCalls, 2);
});

test("real E2E database reset can opt into full per-test isolation", async () => {
	let resetCalls = 0;

	const fetchAdapter = (async (input: string | URL | Request) => {
		if (String(input).includes("/__testing/reset-database")) {
			resetCalls += 1;
		}

		return new Response(null, { status: 200 });
	}) as typeof fetch;

	await withEnv(
		{
			E2E_DB_RESET_MODE: "each",
			E2E_STACK_PRESET: undefined,
			E2E_TEST_ENDPOINT_TOKEN:
				"test-endpoint-token-123456789012345678901234567890",
			API_ENDPOINT: "http://api.test/api",
			E2E_BASE_URL: "http://app.test",
		},
		async () => {
			const stack = createE2eStack({ fetch: fetchAdapter });

			await stack.resetLaravelDatabase();
			await stack.resetLaravelDatabase();
		},
	);

	assert.equal(resetCalls, 2);
});

test("real E2E fixture avoids duplicate beforeAll database resets", () => {
	const source = readSource("nextjs/tests-real/support/test.ts");

	assert.doesNotMatch(source, /base\.beforeAll\([\s\S]*resetLaravelDatabase/);
	assert.match(source, /base\.beforeEach\([\s\S]*resetLaravelDatabase/);
	assert.match(source, /E2E_DB_RESET_MODE !== "none"/);
});

test("compose E2E contract avoids generated container names and binds host ports to loopback", () => {
	const composeSource = readSource("docker-compose.yml");
	const nextComposeSource = readSource("nextjs/compose.dev.yml");
	const laravelComposeSource = readSource("laravel/compose.dev.yml");
	const e2eEnvExample = readSource(".env.e2e.example");

	assert.match(composeSource, /name:\s*photon-tests/);
	assert.doesNotMatch(composeSource, /E2E_LARAVEL_CONTAINER/);
	assert.doesNotMatch(e2eEnvExample, /E2E_LARAVEL_CONTAINER/);
	assert.doesNotMatch(composeSource, /docker\.sock/);
	assert.match(composeSource, /\/home\/user\/rx\/pkg:\/home\/user\/rx\/pkg:ro/);
	assert.match(
		nextComposeSource,
		/\/home\/user\/rx\/pkg:\/home\/user\/rx\/pkg:ro/,
	);
	assert.match(
		laravelComposeSource,
		/\/home\/user\/rx\/pkg\/php:\/var\/pkg:ro/,
	);
	assert.doesNotMatch(
		composeSource,
		/\$\{NPM_PKG_DIR:-\/home\/user\/rx\/pkg\}/,
	);
	assert.doesNotMatch(
		nextComposeSource,
		/\$\{NPM_PKG_DIR:-\/home\/user\/rx\/pkg\}/,
	);
	assert.doesNotMatch(
		laravelComposeSource,
		/\$\{PHP_PKG_DIR:-\/home\/user\/rx\/pkg\/php\}/,
	);
	assert.match(nextComposeSource, /PHOTON_TEST_NEXTJS_PORT:-3310/);
	assert.match(
		nextComposeSource,
		/127\.0\.0\.1:\$\{PHOTON_TEST_NEXTJS_PORT:-3310\}:3000/,
	);
	assert.match(
		laravelComposeSource,
		/127\.0\.0\.1:\$\{APP_HOST_PORT:-8100\}:8000/,
	);
	assert.match(
		laravelComposeSource,
		/127\.0\.0\.1:\$\{QDRANT_HOST_PORT:-6333\}:6333/,
	);
	assert.match(e2eEnvExample, /PHOTON_TEST_NEXTJS_PORT=3310/);
	assert.doesNotMatch(nextComposeSource, /EXTERNAL_NEXTJS_PORT/);
	assert.doesNotMatch(composeSource, /photon-tests-laravel-laravel-1/);
});

test("compose E2E database defaults match the Laravel application connection", () => {
	const rootEnvExample = readSource(".env.example");
	const e2eEnvExample = readSource(".env.e2e.example");
	const laravelComposeSource = readSource("laravel/compose.dev.yml");
	const rootComposeSource = readSource("docker-compose.yml");

	assert.match(rootEnvExample, /^DB_DATABASE=photon_e2e_db$/m);
	assert.match(rootEnvExample, /^DB_USERNAME=project_user$/m);
	assert.match(rootEnvExample, /^DB_PASSWORD=secret$/m);
	assert.match(e2eEnvExample, /^DB_DATABASE=photon_e2e_db$/m);
	assert.match(e2eEnvExample, /^DB_USERNAME=project_user$/m);
	assert.match(e2eEnvExample, /^DB_PASSWORD=secret$/m);
	assert.match(e2eEnvExample, /^E2E_ALLOW_DATABASE_RESET=true$/m);
	assert.match(
		laravelComposeSource,
		/POSTGRES_DB=\$\{DB_DATABASE:-photon_e2e_db\}/,
	);
	assert.match(
		laravelComposeSource,
		/pg_isready -U \$\{DB_USERNAME:-project_user\} -d \$\{DB_DATABASE:-photon_e2e_db\}/,
	);
	assert.match(
		rootComposeSource,
		/pg_isready -h postgres -U \$\{DB_USERNAME:-project_user\} -d \$\{DB_DATABASE:-photon_e2e_db\}/,
	);
});

test("profile merge testing scenario is atomic when assertions fail", () => {
	const routesSource = readSource("laravel/routes/web.php");

	assert.match(routesSource, /use Illuminate\\Support\\Facades\\DB;/);
	assert.match(routesSource, /DB::transaction\(function \(\)/);
	assert.match(routesSource, /profile-merge-strategies/);
	assert.match(routesSource, /abort_unless\(.*Manual merge failed/);
	assert.match(routesSource, /abort_unless\(.*take_newest_change failed/);
});

test("compose installs use lockfiles and the E2E image does not install Docker", () => {
	const composeSource = readSource("docker-compose.yml");
	const nextComposeSource = readSource("nextjs/compose.dev.yml");
	const e2eDockerfile = readSource("nextjs/Dockerfile.e2e");

	assert.match(composeSource, /pnpm install --frozen-lockfile/);
	assert.match(nextComposeSource, /pnpm install --frozen-lockfile/);
	assert.match(
		composeSource,
		/composer install --no-interaction --prefer-dist --no-progress --no-ansi/,
	);
	assert.doesNotMatch(e2eDockerfile, /docker\.io|docker-compose-v2/);
});

test("test env examples do not contain concrete third-party credentials", () => {
	const rootEnvExample = readSource(".env.example");
	const laravelEnvExample = readSource("laravel/.env.example");
	const e2eEnvExample = readSource(".env.e2e.example");
	const combined = `${rootEnvExample}\n${laravelEnvExample}\n${e2eEnvExample}`;

	assert.doesNotMatch(combined, /GOCSPX-|apps\.googleusercontent\.com/);
	assert.doesNotMatch(combined, /OPENAI_API_KEY=sk-/);
	assert.doesNotMatch(combined, /ANTHROPIC_API_KEY=sk-ant-/);
});

test("acceptance command runs through a cleanup-on-failure wrapper", () => {
	const packageJson = JSON.parse(readSource("nextjs/package.json")) as {
		scripts: Record<string, string>;
	};
	const acceptanceScript = readSource("nextjs/scripts/run-acceptance.sh");
	const composeWrapper = readSource("nextjs/scripts/run-e2e-compose.sh");
	const cleanupScript = readSource(
		"nextjs/scripts/disable-laravel-testing-endpoints.sh",
	);
	const mirrorScript = readSource("nextjs/scripts/setup-package-mirrors.sh");
	const composerSyncScript = readSource(
		"nextjs/scripts/sync-laravel-composer-local.sh",
	);
	const rootGitignore = readSource(".gitignore");

	assert.match(packageJson.scripts["test:acceptance"], /run-acceptance\.sh/);
	assert.match(acceptanceScript, /trap cleanup EXIT INT TERM/);
	assert.match(acceptanceScript, /generate_token/);
	assert.match(acceptanceScript, /openssl rand -hex 32/);
	assert.match(acceptanceScript, /E2E_ALLOW_DATABASE_RESET=true/);
	assert.match(acceptanceScript, /setup-package-mirrors/);
	assert.match(acceptanceScript, /sync-laravel-composer-local/);
	assert.match(acceptanceScript, /pnpm e2e:real:down/);
	assert.match(acceptanceScript, /disable-laravel-testing-endpoints/);
	assert.match(acceptanceScript, /pnpm laravel:test/);
	assert.match(acceptanceScript, /pnpm test:storybook:visual/);
	assert.match(acceptanceScript, /pnpm e2e:real:up/);
	assert.match(acceptanceScript, /pnpm e2e:real:run/);
	assert.match(composeWrapper, /generate_token/);
	assert.match(composeWrapper, /openssl rand -hex 32/);
	assert.match(composeWrapper, /\.env\.e2e\.local/);
	assert.match(composeWrapper, /read_token_file_value/);
	assert.match(composeWrapper, /--env-file "\$token_file"/);
	assert.match(composeWrapper, /rm -f "\$token_file"/);
	assert.match(composeWrapper, /setup-package-mirrors/);
	assert.match(composeWrapper, /sync-laravel-composer-local/);
	assert.match(composeWrapper, /E2E_ALLOW_DATABASE_RESET/);
	assert.match(mirrorScript, /NPM_PKG_DIR/);
	assert.match(mirrorScript, /ln -sfn/);
	assert.match(mirrorScript, /ln -sfn "\$package_root" "\$link_path"/);
	assert.doesNotMatch(mirrorScript, /\.pkg-work/);
	assert.doesNotMatch(mirrorScript, /rsync -a --delete/);
	assert.doesNotMatch(mirrorScript, /apply-package-overlays/);
	assert.match(composerSyncScript, /composer\.local\.json\.example/);
	assert.match(composerSyncScript, /cp "\$example" "\$target"/);
	assert.match(rootGitignore, /^\/pkg$/m);
	assert.match(rootGitignore, /^\.env\.\*$/m);
	assert.match(cleanupScript, /E2E_ENABLE_TEST_ENDPOINTS false/);
	assert.match(cleanupScript, /E2E_TEST_ENDPOINT_TOKEN change-me/);
});

test("documented split real-stack commands share one generated token file", () => {
	const readme = readSource("README.md");
	const packageJson = JSON.parse(readSource("nextjs/package.json")) as {
		scripts: Record<string, string>;
	};
	const composeWrapper = readSource("nextjs/scripts/run-e2e-compose.sh");

	assert.match(readme, /pnpm e2e:real:up/);
	assert.match(readme, /pnpm e2e:real:run/);
	assert.match(readme, /\.env\.e2e\.local/);
	assert.match(readme, /same token/);
	assert.match(packageJson.scripts["e2e:real:up"], /run-e2e-compose\.sh up/);
	assert.match(packageJson.scripts["e2e:real:run"], /run-e2e-compose\.sh run/);
	assert.match(composeWrapper, /token_file=/);
	assert.match(composeWrapper, /read_token_file_value/);
	assert.match(
		composeWrapper,
		/E2E_TEST_ENDPOINT_TOKEN"\s*"\$E2E_TEST_ENDPOINT_TOKEN"/,
	);
	assert.match(composeWrapper, /--env-file "\$token_file"/);
});

test("real-flow auth shortcuts preserve HttpOnly session cookie semantics", () => {
	const authSupport = readSource("nextjs/tests-real/support/auth.ts");
	const profileSsr = readSource(
		"nextjs/tests-real/profile/profile-ssr.spec.ts",
	);
	const initLanding = readSource(
		"nextjs/tests-real/presets/init-landing-preset.spec.ts",
	);
	const combined = `${authSupport}\n${profileSsr}\n${initLanding}`;

	assert.doesNotMatch(combined, /httpOnly:\s*false/);
	assert.match(authSupport, /httpOnly:\s*true/);
	assert.match(profileSsr, /httpOnly:\s*true/);
	assert.match(initLanding, /httpOnly:\s*true/);
});

test("real-flow scenario specs stay bounded and push setup into support modules", () => {
	const publicRuntimeSpecLineBudget = 500;
	const profileWorkflowSpecLineBudget = 400;
	const publicRuntimeSpec = readSource(
		"nextjs/tests-real/runtime/public-runtime-payload.spec.ts",
	);
	const profileWorkflowSpec = readSource(
		"nextjs/tests-real/profile/profile-workflows.spec.ts",
	);

	assert.ok(
		publicRuntimeSpec.split(/\r?\n/).length < publicRuntimeSpecLineBudget,
	);
	assert.ok(
		profileWorkflowSpec.split(/\r?\n/).length < profileWorkflowSpecLineBudget,
	);
	assert.match(publicRuntimeSpec, /support\/public-runtime-payload/);
	assert.match(profileWorkflowSpec, /support\/profile-workflows/);
});

test("real Playwright config does not start a local Next.js dev server implicitly", () => {
	const source = readSource("nextjs/playwright.real.config.ts");

	assert.match(source, /PLAYWRIGHT_START_WEBSERVER === "1"/);
	assert.doesNotMatch(source, /import\.meta\.url/);
	assert.doesNotMatch(source, /PLAYWRIGHT_SKIP_WEBSERVER/);
	assert.doesNotMatch(
		source,
		/\^https\?:\\\/\\\/\(\?:127\\\.0\\\.0\\\.1\|localhost\):3000/,
	);
});
