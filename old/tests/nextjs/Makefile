.PHONY: dev,prod

dev:
	docker compose -f compose.dev.yml $(filter-out $@,$(MAKECMDGOALS))

prod:
	docker compose -f compose.prod.yml $(filter-out $@,$(MAKECMDGOALS))

edev:
	docker compose -f compose.dev.yml up -d
	docker compose -f compose.dev.yml exec -it next bash

%:
	@:
