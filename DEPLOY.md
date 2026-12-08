# Deploy to Hostinger shared hosting via GitHub Actions

The site runs on Hostinger **shared hosting** (no Docker in production) and
is served at [pbtv.rickmanu.dev](https://pbtv.rickmanu.dev). WordPress core,
plugins, and the database live on the server and are managed through
wp-admin / hPanel; this repo only owns the **`pbtv` theme**.

[.github/workflows/deploy.yml](.github/workflows/deploy.yml) builds the
theme assets (Vite/Tailwind) and rsyncs the theme to the server over SSH —
triggered on every push to `main` (i.e. after a PR is merged, never on the
PR itself, so secrets are never exposed to unreviewed code).

Docker ([DOCKER.md](DOCKER.md), [docker-compose.yml](docker-compose.yml))
is for **local development only**.

## One-time setup

### 1. Dedicated deploy SSH key

From your machine:

```bash
ssh-keygen -t ed25519 -C "github-actions-deploy" -f pbtv_deploy_key -N ""
ssh-copy-id -i pbtv_deploy_key.pub -p <ssh-port> <user>@<host>
```

Test it:

```bash
ssh -i pbtv_deploy_key -p <ssh-port> <user>@<host> 'echo ok && which rsync'
```

Both `ok` and a path to `rsync` must come back.

### 2. GitHub repo secrets

Repo → Settings → Secrets and variables → Actions → New repository secret.

> This repo is public — host, user, port, and server paths are **all kept
> in secrets**, never committed.

| Secret | Value |
| --- | --- |
| `DEPLOY_HOST` | Server IP or hostname |
| `DEPLOY_USER` | Hostinger SSH user |
| `DEPLOY_PORT` | Hostinger SSH port |
| `DEPLOY_SSH_KEY` | Contents of `pbtv_deploy_key` (the **private** key) |
| `DEPLOY_PATH` | Absolute path of the WordPress root on the server (the directory containing `wp-content`) |

Delete the old `DO_*` secrets — they belonged to the retired
DigitalOcean setup and are no longer read by the workflow.

### 3. Server-side config

`PBTV_YOUTUBE_API_KEY` is **not** deployed by CI. Define it once in the
server's `wp-config.php` (above the `/* That's all, stop editing! */`
line):

```php
define( 'PBTV_YOUTUBE_API_KEY', '<your-key>' );
```

## How it works on every push to `main`

1. Checks that all `DEPLOY_*` secrets are set (fails fast with a clear
   error if any is missing).
2. Builds the theme assets: `npm ci && npm run build` in
   `wp-content/themes/pbtv` (Vite outputs to `assets/dist/`).
3. Rsyncs `wp-content/themes/pbtv/` to
   `$DEPLOY_PATH/wp-content/themes/pbtv/` with `--delete`, excluding dev
   files (`node_modules`, `src`, `scripts`, Vite/npm config). Only the
   theme directory is touched — plugins, uploads, core, and the database
   are never modified by CI.

## Rollback

Re-deploy any previous commit: GitHub → Actions → Deploy → pick the run
for the commit you want → **Re-run all jobs**. (Or `git revert` the bad
commit and push to `main`.)
