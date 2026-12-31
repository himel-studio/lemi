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

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

When the user types `/graphify`, use the installed graphify skill or instructions before doing anything else.

Rules:
- When graphify-out/graph.json exists, use the graph before your first grep, search or source-file read for a codebase question, and put this rule in every subagent prompt that explores code. For a precise structural lookup, run a terse `file:line` command — `graphify def NAME`, `graphify callers NAME` / `graphify callees NAME` (add `--depth 3` for callers of callers), `graphify chain FROM TO`, `graphify importers FILE`, `graphify tests NAME`, or `graphify outline FILE`; `callers` already cross-checks with rg, so do not grep again to confirm. Use `graphify query "<question>"` for a broad question about how a feature spans files. Read raw files only for the lines these commands point to. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. When the answer is under a Markdown heading, `graphify section "<heading>"` prints that section's text, so the .md need not be opened. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- Dirty graphify-out/ files are expected after hooks or incremental updates; dirty graph files are not a reason to skip graphify. Only skip graphify if the task is about stale or incorrect graph output, or the user explicitly says not to use it.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
