.PHONY: setup,build

dev: 
	docker compose up -d 
	docker compose exec -it app bash 
	
setup:
	docker compose up -d 
	docker compose exec app composer install
	docker compose down --remove-orphans

build:
	docker build -t php-pkg-docker:latest .
