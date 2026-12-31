# apps/web

## Entry Points

- `src/routes/layout.css`: Global Tailwind CSS v4 stylesheet and `@layer base` rules.
- `src/routes/(guest)/`: Unauthenticated auth flows (login, forgot/reset password, invitation, two-factor challenge).
- `src/routes/(app)/`: Authenticated shell and views (home, users, account, two-factor setup).
- `src/lib/components/`: Custom components and `ui/` primitives installed via `shadcn-svelte`.
- `components.json`: `shadcn-svelte` configuration (`maia` style, `hugeicons`, `#lib` aliases).
- `vite.config.ts`: Vite configuration (`server.watch.usePolling = true` for Docker bind mounts).

## Verified Commands

Run from repository root using the `web` container:

- Typecheck: `docker compose exec -T web bun run check`
- Build: `docker compose exec -T web sh -c 'PUBLIC_API_URL=http://localhost:8000 bun run build'`

When running directly inside `apps/web` (for example in CI):

- Typecheck: `bun run check`
- Build: `PUBLIC_API_URL=http://localhost:8000 bun run build`

## Pointer Cursor Convention

Tailwind CSS v4 sets buttons to `cursor: default`, and `shadcn-svelte` does not expose a `--pointer` CLI flag. Keep this behavior across all future updates:

1. Maintain this rule inside `@layer base` in `src/routes/layout.css`:

```css
button:not(:disabled):not([aria-disabled="true"]),
[role="button"]:not(:disabled):not([aria-disabled="true"]) {
	cursor: pointer;
}
```

2. Whenever running `shadcn-svelte add`, upgrading components, or running `--reinstall`, search generated or updated files under `src/lib/components/ui/` for `cursor-default` on interactive items (such as `dropdown-menu-*`, `select-item`, `select-scroll-*-button`, `context-menu-*`, `menubar-*`, `command-item`, and `combobox-*`) and replace `cursor-default` with `cursor-pointer`. Preserve disabled styles (`data-disabled:pointer-events-none`, `disabled:cursor-not-allowed`, `data-disabled:cursor-not-allowed`, `peer-disabled:cursor-not-allowed`) and resize cursors on `sidebar-rail.svelte`.
3. Add `cursor-pointer` to clickable non-`<button>` controls (such as `<Label for="...">` paired with a switch or checkbox, and clickable rows).

## Component & Stack Constraints

- Name all custom Svelte component files under `src/lib/components/` in `kebab-case`.
- Keep `shadcn-svelte` preset `bJzU8fnnc` (`maia`, Hugeicons, `#lib` aliases).
- Build forms with `@formisch/svelte` and `valibot`.
- Keep `typescript` pinned on `6.0.3` because TypeScript 7 breaks `svelte-check`.
- Avoid deprecated Svelte `{@const}` template syntax; derive values in `<script>`.
- Keep `server.watch.usePolling = true` in `vite.config.ts` so HMR works over Windows Docker bind mounts.
- Keep UI copy in English.
