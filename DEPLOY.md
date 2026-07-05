# Deployment Guide — Rafly Helm POS

Deploy the Laravel POS to your Tailscale-only server. Everything runs in 4 Docker containers: **mysql**, **app** (Laravel + PHP-FPM), **nginx**, **n8n**.

---

## Architecture

```
                Tailscale  100.119.209.46
                       │
       ┌───────────────┼──────────────┐
       │               │              │
    :80               :80           :5678
       │               │              │
   ┌───▼───┐      ┌────▼────┐    ┌────▼────┐
   │ nginx │ ───▶ │   app   │    │   n8n   │
   │       │ 9000 │ php-fpm │    │         │
   └───┬───┘      └────┬────┘    └─────────┘
       │               │
       │          ┌────▼────┐
       └────────▶ │  mysql  │
       (storage)  │         │
                  └─────────┘

Volumes:
  mysql-data    → MySQL database
  storage-data  → Laravel storage/ (uploads, sessions, logs)
  public-data   → public/ (built assets, shared with nginx)
  n8n-data      → n8n workflows
```

**Code lives inside the image** (no bind mount). To update, you `git pull` then `docker compose build app && docker compose up -d`. This is slower than bind-mounting but eliminates a whole class of permission/sync bugs and makes deploys reproducible.

---

## 1. First-time server setup

SSH into the server via Tailscale, then install Docker:

```bash
sudo apt update && sudo apt upgrade -y
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER
newgrp docker
docker --version && docker compose version
```

Clone the repo:

```bash
cd ~
git clone <your-repo-url> raflyhelm
cd raflyhelm
```

---

## 2. Configure `.env`

```bash
cp .env.example .env
nano .env
```

Required values:

```dotenv
APP_NAME="Rafly Helm POS"
APP_ENV=production
APP_KEY=                          # leave empty — generated in step 3
APP_DEBUG=false
APP_URL=http://100.119.209.46

DB_CONNECTION=mysql
DB_HOST=mysql                     # service name, NOT 127.0.0.1
DB_PORT=3306
DB_DATABASE=raflyhelm
DB_USERNAME=raflyhelm
DB_PASSWORD=<strong-pass>        # keep same as MYSQL_PASSWORD below

MYSQL_ROOT_PASSWORD=<another-strong-pass>
MYSQL_USER=raflyhelm
MYSQL_PASSWORD=<strong-pass>
AUTO_SEED_DATABASE=true

LOG_CHANNEL=stack
LOG_STACK=stderr,single
LOG_LEVEL=error

SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync

N8N_USER=admin
N8N_PASSWORD=<strong-n8n-pass>
N8N_HOST=100.119.209.46
```

---

## 3. Build the image and generate APP_KEY

```bash
docker compose build app                 # ~3–5 min first time
docker compose run --rm app php artisan key:generate --show
```

Copy the complete `base64:...` value printed by the command into `APP_KEY` in
the server's `.env`, then verify it is present:

```bash
grep APP_KEY .env
```

After changing `.env` on an existing deployment, recreate the app container.
A plain `docker compose restart` does not reload values from `env_file`:

```bash
docker compose up -d --force-recreate app
```

---

## 4. Start everything

```bash
docker compose up -d
docker compose logs -f app               # watch entrypoint complete
# Ctrl-C once you see "[entrypoint] Ready. Starting: php-fpm -F"
```

Check status:

```bash
docker compose ps
```

All four services should be `Up` and the app/mysql `(healthy)`.

---

## 5. Login after first deploy

The app container runs migrations and `MinimalSeeder` automatically on boot.
That creates the default roles, stores, settings, and login users.

Default owner login:

```text
Email: raflyhelm09@gmail.com
Password: raflyhelm23!
```

Change this password after the first successful login.

---

## 6. Access

From your laptop (Tailscale connected):

- Laravel: `http://100.119.209.46/login` → owner lands on `/admin`, kasir lands on `/pos`.
- n8n: `http://100.119.209.46:5678`

---

## 7. Updating after a code change

```bash
cd ~/raflyhelm
git pull
docker compose build app
docker compose up -d
docker compose logs -f app                # wait for "Ready"
```

The entrypoint re-runs migrations, ensures minimal seed data exists, and rebuilds caches automatically. The `public-data` volume is refreshed from the new image snapshot on every container start, so updated CSS/JS reaches nginx without manual steps.

---

## 8. If you're stuck like before (unhealthy app, nginx never starts)

This means the previous deployment had stale volumes from the old broken image. Reset cleanly:

```bash
cd ~/raflyhelm
git pull                                  # get the fixed Dockerfile/compose
docker compose down                       # stop everything (keeps named volumes)

# OPTIONAL — only if you want to wipe the database too:
# docker compose down -v                  # removes ALL named volumes including mysql-data!

# Wipe just the public + (empty) storage volumes that may be stale.
# Safe if you have no real product images yet:
docker volume rm raflyhelm_public-data raflyhelm_storage-data 2>/dev/null || true

docker compose build app --no-cache       # rebuild with new Dockerfile
docker compose run --rm app php artisan key:generate --show
docker compose up -d
docker compose logs -f app
```

If `docker volume rm` complains the volume is in use, stop containers first with `docker compose down`.

---

## 9. Troubleshooting

### App container marked `(unhealthy)`
The healthcheck in this version uses `php -r "fsockopen(...)"` to probe PHP-FPM on port 9000. If it stays unhealthy:

```bash
docker compose logs app | tail -50
docker compose exec app php -r "echo @fsockopen('127.0.0.1', 9000) ? 'ok' : 'fail';"
```

### Nginx stuck in `Created` state
Old compose version had `nginx → depends_on app: condition: service_healthy`. The fixed compose only requires `app` to be started, not healthy, so nginx always boots. If you still see this, you're on the old compose file — `git pull` again.

### `502 Bad Gateway`
App is still booting. Wait for `[entrypoint] Ready` in `docker compose logs -f app`. Migrations on a fresh DB take ~10s; cache builds another ~5s.

### CSS/JS 404 after update
The `public-data` volume keeps a snapshot from the running image. The entrypoint refreshes it on container start, but only if you actually restarted the app container:

```bash
docker compose restart app
```

If still broken:

```bash
docker compose down
docker volume rm raflyhelm_public-data
docker compose up -d
```

### Database connection refused
- `DB_HOST=mysql` (not an IP) in `.env`.
- `docker compose ps` should show mysql as `(healthy)`.

### `Access denied` or PDO auth failed after updating compose
`MYSQL_USER` and `MYSQL_PASSWORD` are only applied when the MySQL volume is
created for the first time. If the server already has an old `mysql-data`
volume from a previous broken deploy, either create the user manually or reset
the database volume if you do not need the old data:

```bash
docker compose down -v
docker compose up -d
```

### Permission denied writing to storage
The entrypoint chowns storage/ to www-data on every start. If still failing:

```bash
docker compose exec app chown -R www-data:www-data storage bootstrap/cache
docker compose restart app
```

---

## 10. Switching to the Cloudflare Tunnel domain

When `raflyhelm.rafuri.com` is wired up:

1. Update `.env`:
   ```dotenv
   APP_URL=https://raflyhelm.rafuri.com
   SESSION_SECURE_COOKIE=true
   CORS_ALLOWED_ORIGINS=https://raflyhelm.rafuri.com
   ```
2. Restart so the new env is picked up and config cache is rebuilt:
   ```bash
   docker compose restart app
   ```
3. Point Cloudflared on the server: `raflyhelm.rafuri.com → http://localhost:80`.
4. (Optional) Second hostname for n8n: `n8n.rafuri.com → http://localhost:5678`.

No changes to nginx config or container ports needed.

---

## 11. Useful commands

```bash
docker compose ps                            # status
docker compose logs -f app                   # follow app logs
docker compose logs -f nginx                 # follow nginx logs
docker compose exec app php artisan <cmd>    # run any artisan command
docker compose exec app sh                   # shell into the app container
docker compose exec mysql mysql -uroot -p$MYSQL_ROOT_PASSWORD raflyhelm

# Backup the database
docker compose exec mysql mysqldump -uroot -p$MYSQL_ROOT_PASSWORD raflyhelm \
    > backup-$(date +%F).sql

# Stop everything (data preserved)
docker compose down

# DESTROY everything including database & uploads
docker compose down -v
```
