.PHONY: setup-basic setup

setup:
	$(MAKE) setup-basic

setup-basic:
	docker compose --profile manual run --rm --entrypoint /var/www/.docker/prod/init.sh artisan
