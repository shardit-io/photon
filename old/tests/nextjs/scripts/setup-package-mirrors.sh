#!/usr/bin/env sh
set -eu

script_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
tests_root=$(CDPATH= cd -- "$script_dir/../.." && pwd)
package_root="${NPM_PKG_DIR:-/home/user/ws/apps/photon/pkg}"
link_path="$tests_root/pkg"

if [ ! -d "$package_root/npm" ] || [ ! -d "$package_root/php" ]; then
	echo "Package root must contain npm/ and php/: $package_root" >&2
	exit 66
fi

if [ -e "$link_path" ] && [ ! -L "$link_path" ]; then
	echo "tests/pkg exists but is not a symlink; refusing to overwrite it." >&2
	exit 66
fi

# Keep the historical bootstrap entrypoint, but point tests at the shared
# package workspace now that Storybook coverage lives in the packages.
ln -sfn "$package_root" "$link_path"
