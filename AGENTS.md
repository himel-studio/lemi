# lemi

## Layout

- `apps/api/`: Laravel PHP REST API (Sanctum, Fortify, Pest, Pint).
- `apps/web/`: SvelteKit frontend (Svelte 5, Tailwind CSS v4, `shadcn-svelte`, `@formisch/svelte`, `valibot`).
- `apps/mobile/`: Reserved mobile app directory.
- `apps/bot/`: Reserved bot directory.
- `docker-compose.yml`: Local stack (`postgres`, `mailpit`, `api`, `queue`, `web`).
- `.github/workflows/ci.yml`: CI checks for API, Web, and Docker builds.

## Verified Commands

Run from the repository root (`C:\repos\lemih`):

- Start stack: `docker compose up -d --build --wait`
- Check stack health: `docker compose ps`
- API formatting: `docker compose exec -T api vendor/bin/pint --test`
- API tests: `docker compose exec -T api php artisan test`
- Web check: `docker compose exec -T web bun run check`
- Web build: `docker compose exec -T web sh -c 'PUBLIC_API_URL=http://localhost:8000 bun run build'`

## Conventions

- Use `master` as the main branch.
- Format commit messages as `<tipo>: <descripción>` or `<tipo> (<ámbito>): <descripción>`.
- Do not add line, block, or doc comments in code or code examples; preserve unrelated existing comments.
- Read `apps/web/AGENTS.md` before modifying `apps/web`, especially when adding, updating, or reinstalling `shadcn-svelte` components.
