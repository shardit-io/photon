#!/usr/bin/env sh
set -eu

script_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
laravel_env="$script_dir/../../laravel/.env"

if [ ! -f "$laravel_env" ]; then
	exit 0
fi

sed -i 's/nE2E_ALLOW_DATABASE_RESET=truen//g; /^nE2E_/d' "$laravel_env"

set_env_value() {
	key="$1"
	value="$2"

	if grep -q "^${key}=" "$laravel_env"; then
		sed -i "s|^${key}=.*|${key}=${value}|" "$laravel_env"
	else
		printf '\n%s=%s\n' "$key" "$value" >> "$laravel_env"
	fi
}

set_env_value E2E_ENABLE_TEST_ENDPOINTS false
set_env_value E2E_ALLOW_DATABASE_RESET false
set_env_value E2E_TEST_ENDPOINT_TOKEN change-me
