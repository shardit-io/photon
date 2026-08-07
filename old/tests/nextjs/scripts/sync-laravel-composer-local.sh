#!/usr/bin/env sh
set -eu

script_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
tests_root=$(CDPATH= cd -- "$script_dir/../.." && pwd)
example="$tests_root/laravel/composer.local.json.example"
target="$tests_root/laravel/composer.local.json"

if [ ! -f "$example" ]; then
	echo "Missing committed Laravel composer local fixture: $example" >&2
	exit 66
fi

cp "$example" "$target"
