# Production deployment (TASK-034)

Target: one Linux VM (or several) with Docker Engine + Compose v2, an **external MariaDB 10.11+** (managed service or installed on the host — the project never runs MySQL/MariaDB in Docker, ADR-010) and a TLS-terminating proxy in front.

```
Internet ─ TLS proxy (Caddy / host nginx / cloud LB) ─▶ web (nginx :8080) ─┬─ app (php-fpm)  ──▶ external MariaDB
                                                                           ├─ reverb (WebSocket, /app)
              worker (queue)  scheduler (exports:prune)  ◀── redis ◀───────┘
```
`deploy/` holds everything: `Dockerfile` (targets `app`, `web`), `docker-compose.yml`, `nginx.conf`, `php.ini`, `.env.production.example`, `deploy.sh`, `backup.sh`.

> Status (2026-12-23): the whole stack was **built and run on a Mac with Colima** (arm64, plain HTTP, `*.localhost` names): first deploy, update deploy, owner creation, readiness, sale, queued export and download, admin live updates through nginx → Reverb, the staff web app, the shop page, backup and restore. Still untested: a real Linux server, TLS behind a proxy, x86, real SMTP, Android/iOS apps and SePay. See "Trial on a Mac" below.

## 1. Prepare the server
1. Create the database and a least-privilege user (the app never needs `DROP`/`GRANT`):
   ```sql
   CREATE DATABASE shopflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'shopflow'@'%' IDENTIFIED BY '<strong password>';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, LOCK TABLES ON shopflow.* TO 'shopflow'@'%';
   ```
   (`CREATE/ALTER/INDEX/REFERENCES` are needed for migrations; use a separate migration user if you prefer.) Restrict access by firewall/IP to the VM. If MariaDB runs on the Docker host, use `DB_HOST=host.docker.internal`.
2. DNS: `api.example.com` (API, admin, WebSocket) and `pos.example.com` (staff web app) → the proxy.

## 2. Configure
```bash
git clone <repo> /srv/shopflow && cd /srv/shopflow/deploy
cp .env.production.example .env.production && chmod 600 .env.production
openssl rand -hex 16   # REVERB_APP_KEY      openssl rand -hex 32   # REVERB_APP_SECRET, REDIS_PASSWORD
docker run --rm php:8.5-cli-alpine php -r 'echo "base64:".base64_encode(random_bytes(32)),PHP_EOL;'   # APP_KEY
```
Fill every `CHANGE_ME`. `deploy.sh` refuses to run while any remain. `APP_ENV=production`, `APP_DEBUG=false` and the exact `CORS_ALLOWED_ORIGINS` are the points of the security checklist in [security-audit.md](security-audit.md).

## 3. TLS proxy (example: Caddy on the host)
```
api.example.com, pos.example.com {
    reverse_proxy 127.0.0.1:8080
}
```
Caddy forwards `X-Forwarded-Proto` and upgrades WebSockets; the compose `web` service only listens on `127.0.0.1:${HTTP_PORT:-8080}`. Set `TRUSTED_PROXIES` to the proxy's address range (Docker bridge ranges when the proxy is on the host).

## 4. Flutter web build
```bash
cd mobile && flutter build web --release --dart-define=API_BASE_URL=https://api.example.com/api/v1
rsync -a --delete build/web/ <server>:/srv/shopflow/deploy/web/
```
(or build on the server). Android/iOS builds use the same `API_BASE_URL` define; the app reads the WebSocket settings from `/api/v1/realtime/config`.

## 5. First deploy
```bash
cd /srv/shopflow/deploy && ./deploy.sh
docker compose --env-file .env.production run --rm app php artisan shopflow:create-owner   # prompts; password >= 12 chars
```
`deploy.sh` = backup → build → migrate (`--force`, in maintenance mode) → sync permissions → restart (each container builds its own config/route/view/event caches on start, `deploy/entrypoint.sh`) → wait for `/api/v1/health/ready`. The demo seeder is disabled in production; there are no default accounts. Never run `migrate:fresh`, `migrate:reset` or `db:wipe` here.

Then sign in to `https://api.example.com/admin` as the owner, add stores, staff, products and opening stock.

## 6. Operations
| Task | Command |
|---|---|
| Update | `git pull && ./deploy.sh` (tag = git short SHA; previous images stay on the host) |
| Rollback code | `git checkout <previous> && SHOPFLOW_TAG=<previous sha> ./deploy.sh --no-backup` (migrations are forward-only: restore the backup if a migration must be undone) |
| Logs | `docker compose --env-file .env.production logs -f app worker reverb` (stderr, JSON-free text) |
| Queue | `docker compose --env-file .env.production exec worker php artisan queue:failed`; `queue:retry all` |
| Health | `GET /api/v1/health` (liveness), `/api/v1/health/ready` (database + redis; 503 when down) → point your uptime monitor/load balancer here |
| Backup | `./backup.sh` daily by cron (`30 2 * * * /srv/shopflow/deploy/backup.sh`), keeps 14, refuses incomplete dumps; copy `deploy/backups/` off the server (object storage / another host) |
| Restore | `gunzip -c backups/<file>.sql.gz \| mysql -h HOST -u USER -p shopflow` into an **empty** database; verify, then switch `DB_*`. Test a restore once a quarter |
| Exports files | live in the `storage` volume (pruned after 7 days); not part of the DB backup — they are disposable |
| Redis | cache, queue, locks only; `appendonly` keeps queued jobs across restarts |

## 7. Pre-go-live checklist
- [ ] `APP_DEBUG=false`, `APP_ENV=production`, `LOG_LEVEL=warning`, `SESSION_ENCRYPT=true`
- [ ] `CORS_ALLOWED_ORIGINS` / `REVERB_ALLOWED_ORIGINS` = the web app origin only
- [ ] `.env.production` mode 600, not in git; DB user without DROP/GRANT; MariaDB reachable only from the VM
- [ ] HTTPS everywhere; `TRUSTED_PROXIES` limited to the proxy; HSTS on the proxy
- [ ] Owner created with `shopflow:create-owner`; no demo accounts exist (`select email from users`)
- [ ] `/api/v1/health/ready` returns 200; a sale, a WebSocket update and a CSV export work end to end
- [ ] A backup was taken **and restored once** into a scratch database
- [ ] Uptime monitor on `/health/ready`; disk, memory and failed-job alerts
- [ ] Firebase/FCM is still not wired (needs your Firebase project) — in-app and WebSocket notifications work without it

## Trial on a Mac (Colima)
`brew install colima docker docker-compose docker-buildx` (add `"cliPluginsExtraDirs": ["/opt/homebrew/lib/docker/cli-plugins"]` to `~/.docker/config.json`), then `colima start --cpu 4 --memory 4 --disk 15 --mount "$PWD/deploy/web"` (a project outside the home folder is otherwise not visible to nginx: 403). In `deploy/.env.production`: `API_HOST=api.localhost`, `WEB_HOST=pos.localhost`, `HTTP_PORT=8090`, `APP_URL=http://api.localhost:8090`, `REVERB_BROWSER_HOST=api.localhost`, `REVERB_BROWSER_PORT=8090`, `REVERB_BROWSER_SCHEME=http`, `CORS_ALLOWED_ORIGINS=http://pos.localhost:8090`, `REVERB_ALLOWED_ORIGINS=pos.localhost,api.localhost`, `DB_HOST=192.168.5.2` (the Mac as seen from Colima), `DB_PORT=3307` with a separate database and user for `@'127.0.0.1'`, `MAIL_MAILER=log`. Build the web app with `--dart-define=API_BASE_URL=http://api.localhost:8090/api/v1`. Stop with `colima stop`.
