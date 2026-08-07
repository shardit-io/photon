.PHONY: laravel nextjs nextjs-tests

laravel:
	docker compose up -d
	docker compose exec -it laravel bash

nextjs:
	docker compose up -d
	docker compose exec -it next bash

nextjs-tests:
	docker compose up -d
	docker compose exec next sh -lc 'if [ -f /tmp/next-dev.pid ]; then kill $$(cat /tmp/next-dev.pid) 2>/dev/null || true; rm -f /tmp/next-dev.pid; fi'
	docker compose exec next sh -lc 'cd /workspace && pnpm install && cd nextjs && nohup pnpm dev --hostname 0.0.0.0 --port 3000 >/tmp/next-dev.log 2>&1 & echo $$! > /tmp/next-dev.pid'
	docker compose exec next sh -lc 'for i in $$(seq 1 60); do if curl -sfI http://127.0.0.1:3000 >/dev/null; then exit 0; fi; sleep 1; done; exit 1'
	docker compose exec next sh -lc 'cd /workspace && pnpm install && cd nextjs-tests && sudo pnpm exec playwright install-deps chromium && pnpm exec playwright install chromium && pnpm test:e2e'

pkg-link:
	ln -s ~/rx/pkg ./pkg
