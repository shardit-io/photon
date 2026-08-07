SHELL := /bin/sh

NEXTJS_DIR ?= nextjs
PHP_PKG_DIR ?= $(HOME)/rx/pkg/php
PNPM ?= pnpm
COMPOSER ?= composer
PHP_COMPOSER_INSTALL ?= 1
COMPOSER_INSTALL_FLAGS ?= --no-interaction --prefer-dist --no-progress --no-ansi

.DEFAULT_GOAL := help

.PHONY: help \
	nextjs nextjs-all nextjs-fast nextjs-contracts nextjs-coverage-matrix \
	nextjs-contracts-auth-provider nextjs-contracts-public-runtime \
	nextjs-contracts-workspace nextjs-contracts-workspace-ui nextjs-state \
	nextjs-storybook nextjs-storybook-source nextjs-storybook-visual \
	nextjs-e2e nextjs-e2e-real nextjs-acceptance nextjs-laravel \
	php-all all

help:
	@printf '%s\n' 'Available commands:'
	@printf '  %-42s %s\n' 'make nextjs' 'Run the default Next.js test script.'
	@printf '  %-42s %s\n' 'make nextjs-fast' 'Run fast Next.js validation.'
	@printf '  %-42s %s\n' 'make nextjs-contracts' 'Run all Next.js contract tests.'
	@printf '  %-42s %s\n' 'make nextjs-coverage-matrix' 'Run the coverage matrix contract.'
	@printf '  %-42s %s\n' 'make nextjs-contracts-auth-provider' 'Run auth provider contracts.'
	@printf '  %-42s %s\n' 'make nextjs-contracts-public-runtime' 'Run public runtime contracts.'
	@printf '  %-42s %s\n' 'make nextjs-contracts-workspace' 'Run workspace domain/contracts.'
	@printf '  %-42s %s\n' 'make nextjs-contracts-workspace-ui' 'Run workspace UI contracts.'
	@printf '  %-42s %s\n' 'make nextjs-state' 'Run Next.js state regression tests.'
	@printf '  %-42s %s\n' 'make nextjs-storybook' 'Run Storybook source/config tests.'
	@printf '  %-42s %s\n' 'make nextjs-storybook-source' 'Run Storybook source/config tests.'
	@printf '  %-42s %s\n' 'make nextjs-storybook-visual' 'Run browser-rendered Storybook visual tests.'
	@printf '  %-42s %s\n' 'make nextjs-e2e' 'Run default Playwright E2E tests.'
	@printf '  %-42s %s\n' 'make nextjs-e2e-real' 'Run real-stack Playwright E2E tests.'
	@printf '  %-42s %s\n' 'make nextjs-laravel' 'Run Laravel API suite through Next.js compose.'
	@printf '  %-42s %s\n' 'make nextjs-acceptance' 'Run the full Next.js acceptance suite.'
	@printf '  %-42s %s\n' 'make nextjs-all' 'Alias for nextjs-acceptance.'
	@printf '  %-42s %s\n' 'make php-all' 'Run tests for all PHP packages under ~/rx/pkg/php.'
	@printf '  %-42s %s\n' 'make php-all PHP_COMPOSER_INSTALL=0' 'Do not install missing PHP dependencies.'
	@printf '  %-42s %s\n' 'make all' 'Run nextjs-all and php-all.'

nextjs:
	cd "$(NEXTJS_DIR)" && $(PNPM) test

nextjs-fast:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:fast

nextjs-contracts:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:contracts

nextjs-coverage-matrix:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:coverage-matrix

nextjs-contracts-auth-provider:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:contracts:auth-provider

nextjs-contracts-public-runtime:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:contracts:public-runtime

nextjs-contracts-workspace:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:contracts:workspace

nextjs-contracts-workspace-ui:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:contracts:workspace-ui

nextjs-state:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:state

nextjs-storybook: nextjs-storybook-source

nextjs-storybook-source:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:storybook:source

nextjs-storybook-visual:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:storybook:visual

nextjs-e2e:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:e2e

nextjs-e2e-real:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:e2e:real

nextjs-acceptance:
	cd "$(NEXTJS_DIR)" && $(PNPM) test:acceptance

nextjs-all: nextjs-acceptance

nextjs-laravel:
	cd "$(NEXTJS_DIR)" && $(PNPM) laravel:test

php-all:
	@set -eu; \
	if [ ! -d "$(PHP_PKG_DIR)" ]; then \
		echo "PHP package directory not found: $(PHP_PKG_DIR)" >&2; \
		exit 1; \
	fi; \
	found=0; \
	failed=0; \
	tmp_file=$$(mktemp); \
	trap 'rm -f "$$tmp_file"' EXIT INT TERM; \
	find "$(PHP_PKG_DIR)" -path '*/vendor' -prune -o -name composer.json -type f -print | sort > "$$tmp_file"; \
	while IFS= read -r composer_file; do \
		pkg_dir=$$(dirname "$$composer_file"); \
		has_tests=0; \
		if [ -f "$$pkg_dir/phpunit.xml" ] || [ -f "$$pkg_dir/phpunit.xml.dist" ] || [ -f "$$pkg_dir/pest.php" ] || [ -f "$$pkg_dir/tests/Pest.php" ]; then \
			has_tests=1; \
		elif [ -d "$$pkg_dir/tests" ] && find "$$pkg_dir/tests" -type f \( -name '*Test.php' -o -name '*.test.php' \) -print -quit | grep -q .; then \
			has_tests=1; \
		fi; \
		if [ "$$has_tests" -eq 0 ]; then \
			continue; \
		fi; \
		found=1; \
		echo ""; \
		echo "==> $$pkg_dir"; \
		if [ ! -x "$$pkg_dir/vendor/bin/pest" ] && [ ! -x "$$pkg_dir/vendor/bin/phpunit" ]; then \
			if [ "$(PHP_COMPOSER_INSTALL)" = "0" ]; then \
				echo "Skipping $$pkg_dir: vendor/bin/pest or vendor/bin/phpunit is missing." >&2; \
				failed=1; \
				continue; \
			fi; \
			echo "Installing Composer dependencies..."; \
			if ! (cd "$$pkg_dir" && $(COMPOSER) install $(COMPOSER_INSTALL_FLAGS)); then \
				failed=1; \
				continue; \
			fi; \
		fi; \
		if [ -x "$$pkg_dir/vendor/bin/pest" ]; then \
			(cd "$$pkg_dir" && vendor/bin/pest) || failed=1; \
		elif [ -x "$$pkg_dir/vendor/bin/phpunit" ]; then \
			(cd "$$pkg_dir" && vendor/bin/phpunit) || failed=1; \
		else \
			echo "Skipping $$pkg_dir: vendor/bin/pest or vendor/bin/phpunit is missing." >&2; \
			failed=1; \
		fi; \
	done < "$$tmp_file"; \
	if [ "$$found" -eq 0 ]; then \
		echo "No PHP test packages found under $(PHP_PKG_DIR)."; \
	fi; \
	exit "$$failed"

all: nextjs-all php-all
