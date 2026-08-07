.PHONY: setup,build,test

setup:
	docker compose up -d 
	docker compose exec app composer install
	docker compose down --remove-orphans

build:
	docker build -t php-pkg-docker:latest .

shell:
	docker compose up -d
	docker compose exec -it app bash

test:
	docker compose run --rm app ./vendor/bin/pest
