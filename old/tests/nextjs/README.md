### Photon showcase

This app now consumes local package-based builder modules.

### Install and validate

```bash
docker compose up -d
docker compose exec next sh -lc 'cd /workspace/nextjs && corepack enable pnpm && pnpm install'
docker compose exec next sh -lc 'cd /workspace/nextjs && corepack enable pnpm && pnpm build'
```

### Run the showcase

```bash
docker compose up -d
docker compose exec next sh -lc 'cd /workspace/nextjs && corepack enable pnpm && pnpm dev'
```

Open `http://localhost:3100`.

### Notes

- `compose.dev.yml` mounts the repo root and the shared `pkg` directory so local `file:` npm packages resolve correctly.
- the `next` container stays idle until you start `pnpm dev` manually inside it.
- restart `pnpm dev` after editing `.env`; Next does not hot-reload env values for an already running server.
- local dev unlocks demo builder access automatically when no authenticated admin user is present.
- locale-aware routing reads `NEXT_PUBLIC_TRANSLATABLE_LOCALES`; keep it aligned with the backend locale registry defaults.
