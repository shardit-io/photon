ifneq (,$(wildcard ./.env))
    include .env
    export
endif

VITE_PORT ?= 5173
OCTANE_PORT ?= 8000

.PHONY: dev,setup,rebuild,start,psql,logs,bash,prod,edev

dev:
	docker compose -f compose.dev.yml $(filter-out $@,$(MAKECMDGOALS))

prod:
	docker compose -f compose.prod.yml $(filter-out $@,$(MAKECMDGOALS))

edev:
	docker compose -f compose.dev.yml up -d
	docker compose -f compose.dev.yml exec -it laravel bash



start:
	@if [ ! -f .env ]; then \
		echo "📄 .env not found. Copying from .env.example..."; \
		cp .env.example .env; \
	fi

	docker compose -f compose.dev.yml up -d --remove-orphans
	make logs

bash:
	docker compose -f compose.dev.yml up -d
	docker compose -f compose.dev.yml exec -it laravel bash

rebuild:
	docker compose -f compose.dev.yml build
	docker compose -f compose.dev.yml up -d --force-recreate
	docker compose -f compose.dev.yml exec -it laravel bash

logs:
	docker compose -f compose.dev.yml logs -f --tail 500 laravel

buildmin:
	BUILD_MAKEFLAGS="-j 1" BUILD_CFLAGS="-O0" BUILD_CXXFLAGS="-O0" docker compose -f compose.dev.yml build

# docker container cmds

cdev:
	@if [ ! -d "vendor" ] || [ ! -d "node_modules" ]; then \
		echo "🚀 Dependencies missing. Running setup first..."; \
		make container_setup; \
	fi
	php artisan migrate --force
	export $$(grep '^APP_KEY=' .env) && \
	npx -y concurrently --raw --kill-others -c "#93c5fd,#c4b5fd,#fb7185,#fdba74,#a78bfa" \
		"php artisan serve --host=0.0.0.0 --port=$(OCTANE_PORT)" \
		"php artisan horizon" \
		"php artisan schedule:work" \
		"php artisan pail --timeout=0" \
		"npm run dev -- --host --port $(VITE_PORT)" \
		--names=server,horizon,cron,logs,vite

container_setup:
	npx concurrently -y -c "#c4b5fd,#fdba74" \
		"composer i && php artisan key:generate && php artisan migrate && php artisan storage:link" \
		"npm i && npm run build" \
		--names="backend,frontend"

psql:
	PGPASSWORD=secret psql -h postgres -U project_user -d laravel_db

%:
	@:
