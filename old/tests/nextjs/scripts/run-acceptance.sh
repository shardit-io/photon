#!/usr/bin/env sh
set -eu

generate_token() {
	if command -v openssl >/dev/null 2>&1; then
		openssl rand -hex 32
	elif command -v php >/dev/null 2>&1; then
		php -r 'echo bin2hex(random_bytes(32));'
	elif command -v node >/dev/null 2>&1; then
		node -e "process.stdout.write(require('crypto').randomBytes(32).toString('hex'))"
	else
		echo "Generating E2E_TEST_ENDPOINT_TOKEN requires openssl, php, or node." >&2
		exit 66
	fi
}

export E2E_TEST_ENDPOINT_TOKEN="${E2E_TEST_ENDPOINT_TOKEN:-$(generate_token)}"
export E2E_ALLOW_DATABASE_RESET=true
sh ./scripts/setup-package-mirrors.sh
sh ./scripts/sync-laravel-composer-local.sh

cleanup() {
	pnpm e2e:real:down >/dev/null 2>&1 || true
	sh ./scripts/disable-laravel-testing-endpoints.sh >/dev/null 2>&1 || true
}

trap cleanup EXIT INT TERM

pnpm test:fast
pnpm laravel:test
pnpm test:storybook:visual
pnpm e2e:real:config
pnpm e2e:real:up
pnpm e2e:real:run
