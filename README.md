# lemih

Full-stack web application built with Laravel for Rust, Inertia, React, TypeScript, and Tailwind CSS.

## Stack

- **Backend:** Rust (edition 2024), [Laravel for Rust](https://laravel.com/rust)
- **Frontend:** Inertia v3, React 19, TypeScript, Tailwind CSS v4, shadcn/ui, Vite Plus
- **Database:** PostgreSQL

## Prerequisites

- Rust `1.99+`
- Node.js `22.18+`, `24.11+`, or `26+`
- PostgreSQL

## Setup

1. Install frontend dependencies:

```sh
npm install
```

2. Generate `.env` from `.env.example` with an `APP_KEY`, then update `DATABASE_URL` to match your local PostgreSQL instance:

```sh
cargo run -- key:generate
```

3. Run migrations:

```sh
cargo run -- migrate
```

4. Start the local development stack (server, queue worker, and Vite):

```sh
npm run dev
```

The app runs at `http://localhost:8000` by default. If the `laravel` CLI is installed, you can use `laravel <command>` instead of `cargo run -- <command>`.

## Commands

| Command | Description |
| --- | --- |
| `npm run dev` | Start the Rust server, queue worker, and Vite dev server |
| `cargo test` | Run Rust tests |
| `cargo clippy --all-targets` | Lint Rust code |
| `cargo fmt` | Format Rust code |
| `npm run types:check` | Typecheck TypeScript |
| `npm run check` | Lint and format-check frontend code |
| `npm run check:fix` | Auto-fix frontend lint and formatting issues |
| `npm run build` | Build frontend assets (`npm run build:ssr` for SSR) |
