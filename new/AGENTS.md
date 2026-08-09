# Repository Guidelines (New Stack - Kotlin + Next.js)

## Project Structure & Module Organization

This repository contains the `new/` Kotlin/Spring Boot + Next.js implementation of Photon:
- `kotlin/` is the backend Gradle modular monolith shell (JDK 21, Spring Boot 4.1, Postgres ES engine, DB-per-tenant architecture). Subdirectories include `bootstrap/`, `build-logic/`, `platform-*` technical modules, and `modules/` domain modules (`auth-identity`, `base-kit`, `content`, `localization`, `media`, `public-delivery`, `publishing`, `seo`, `site`).
- `frontend/` is the pnpm workspace frontend studio and delivery app (`apps/web`, `packages/photon-foundation/*`, etc.).
- `e2e/` holds full-stack Playwright E2E tests.
- `docs/` holds architecture decisions (`D-001` through `D-004`), usecases (`UC-001` through `UC-005`), and flow specifications (`FL-001` through `FL-005`).

Note: `new/kotlin` and `new/frontend` are separate sub-repositories tracked as gitlinks. When making code changes inside them, commit within their respective sub-repository trees.

## Build, Test, and Development Commands

The `new` stack runs backend and frontend on host with supporting services (Postgres, MinIO, Keycloak, etc.) in Docker:

```bash
cd new
./run.sh                 # full stack boot
./run.sh --no-frontend   # backend + services only
```

Inside `new/kotlin/`:
```bash
./gradlew build          # compile all modules, run tests, build bootJar
./gradlew test           # run test suites
```

Inside `new/frontend/`:
```bash
pnpm install
pnpm -r build            # build packages before dev server
pnpm --filter web dev    # start Next.js studio/web app on http://photon.ln:3000
```

Inside `new/e2e/`:
```bash
pnpm test
```

## Host Resolution & Multi-tenancy Rules

Tenancy is resolved from the HTTP `Host` header (e.g. `photon.ln:3000` or `studio.photon.ln:3000`). Never visit backend/frontend via plain `localhost` if tenant context is required, as unbound hosts fail closed with 404/denial. Use `http://photon.ln:3000` or set `X-Forwarded-Host: photon.ln`.

Note: For backend health checks, use `/actuator/health/liveness` (`/actuator/health` fails closed without a bound tenant context).

## Coding Style & Naming Conventions

- Kotlin follows standard Kotlin / Spring Boot conventions with explicit types, immutability, and Spring Modulith boundaries (`ApplicationModules.of(PhotonApplication).verify()`).
- Frontend uses TypeScript, Biome, and TailwindCSS. Keep components modular and reusable.
- Domain features live in `new/kotlin/modules/<feature>` as self-registering starters with `@AutoConfiguration`.

## Agent-Specific Instructions

Read `RUN.md`, `kotlin/docs/architecture/STACK.md`, `kotlin/docs/reference/README.md`, and the root [`doc/INDEX.md`](../doc/INDEX.md) for overall repo architecture. Before designing, writing, or reviewing code, invoke `Skill(engineering-rules)` — it is the binding lead-agent contract for the whole workspace.
