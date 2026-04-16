# Deployment Guide — Rafly Helm POS

> Deploy the Laravel POS & Inventory app to your Tailscale-accessible server using Docker Compose.

---

## 1. Server Prerequisites

SSH into the server via Tailscale, then install Docker & Docker Compose:

```bash
# Update packages
sudo apt update && sudo apt upgrade -y

# Install Docker (example for Debian/Ubuntu)
curl -fsSL https://get.docker.com -o get-docker.sh
sudo sh get-docker.sh
sudo usermod -aG docker $USER
newgrp docker

# Verify
docker --version
docker compose version
```

---

## 2. Clone the Project

```bash
cd ~
git clone <your-repo-url> raflyhelm
cd raflyhelm
```

---

## 3. Prepare Environment File

```bash
cp .env.example .env
```

Edit `.env` and **make sure** these values are set correctly:

```dotenv
APP_NAME="Rafly Helm POS"
APP_ENV=production
APP_KEY=                          <-- generate this in step 4
APP_DEBUG=false
APP_URL=http://100.119.209.46

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=raflyhelm
DB_USERNAME=raflyhelm
DB_PASSWORD=raflyhelm_password    <-- change this!

MYSQL_ROOT_PASSWORD=root_password <-- change this!

N8N_USER=admin
N8N_PASSWORD=n8n_password         <-- change this!
N8N_HOST=100.119.209.46
```

**Important:** Because the app runs inside Docker, `DB_HOST` must be `mysql` (the service name), **not** `127.0.0.1`.

---

## 4. Generate APP_KEY

```bash
docker compose run --rm app php artisan key:generate --force
```

This writes the generated key into your `.env` file.

---

## 5. Build & Start All Containers

```bash
docker compose up --build -d
```

This will build 4 containers in the background:
1. `raflyhelm-mysql` — Database (MySQL 8)
2. `raflyhelm-app` — Laravel PHP-FPM app
3. `raflyhelm-nginx` — Web server (port 80)
4. `raflyhelm-n8n` — n8n automation (port 5678)

---

## 6. Verify Containers Are Running

```bash
docker compose ps
```

All services should show `healthy` or `Up`.

If any container is restarting, check logs:

```bash
docker compose logs -f <service-name>
# e.g.
docker compose logs -f app
```

---

## 7. Seed the Database (First Time Only)

```bash
docker compose exec app php artisan db:seed --force
```

This creates the admin user, roles, permissions, stores, and sample categories.

---

## 8. Access the Application

From any device connected to the same Tailscale network, open:

- **App:** `http://100.119.209.46/login`
- **n8n:** `http://100.119.209.46:5678`

> The server does not have a public IP yet, so access is limited to the Tailscale network. That is expected.

### Default Admin Login
Check your seeder file (`database/seeders/AdminUserSeeder.php`) for the exact credentials. Typically:
- Email: `admin@raflyhelm.com`
- Password: `password` (change immediately after first login)

---

## 9. Post-Deploy: Update Code Later

When you push new code and want to update the server:

```bash
cd ~/raflyhelm
git pull origin main

# Rebuild assets & dependencies inside Docker
docker compose up --build -d

# Clear Laravel caches
docker compose exec app php artisan optimize
```

Because `vendor` and `public/build` are stored in Docker named volumes, rebuilding ensures they are refreshed from the image.

---

## 10. Switching to Domain (Cloudflare Tunnel)

When you and your friend set up Cloudflare Tunnel tomorrow, you only need to:

1. Update `.env`:
   ```dotenv
   APP_URL=https://raflyhelm.rafuri.com
   N8N_HOST=raflyhelm.rafuri.com
   ```
2. Re-cache config:
   ```bash
   docker compose exec app php artisan config:cache
   ```
3. Point the Cloudflare Tunnel to `http://localhost:80` on the server.
4. (Optional) If you want n8n behind the domain too, proxy `n8n.raflyhelm.rafuri.com` to `http://localhost:5678` in the tunnel config.

No need to change Nginx or Docker ports — everything stays on `80` inside the server.

---

## 11. Useful Commands

```bash
# View all running containers
docker compose ps

# View logs
docker compose logs -f app

# Run artisan commands
docker compose exec app php artisan <command>

# Open a shell inside the app container
docker compose exec app sh

# Stop all containers
docker compose down

# Stop all containers AND delete all data (volumes)
docker compose down -v
```

---

## 12. Troubleshooting

### 502 Bad Gateway
- The `app` container is probably still starting or unhealthy.
- Run `docker compose logs -f app` and wait for `[entrypoint] Starting: php-fpm`.

### Permission Denied on Storage
- The entrypoint script already fixes permissions on startup.
- If you manually edit files on the host and break permissions, restart the app container:
  ```bash
  docker compose restart app
  ```

### CSS/JS Not Loading (404)
- The `public/build` folder is built inside the Docker image.
- Make sure you ran `docker compose up --build -d` after any `git pull` that changed frontend code.

### Database Connection Refused
- Ensure `DB_HOST=mysql` in `.env` (not an IP address).
- Ensure the `mysql` container is healthy: `docker compose ps`.

---

## Architecture Summary

```
┌─────────────────────────────────────────────────────────────┐
│                      Tailscale Network                      │
│                    (100.119.209.46)                        │
└─────────────────────────────────────────────────────────────┘
                              │
        ┌─────────────────────┼─────────────────────┐
        │                     │                     │
      Port 80               Port 80             Port 5678
        │                     │                     │
   ┌────▼────┐           ┌────▼────┐           ┌────▼────┐
   │  Nginx  │──────────▶│   App   │           │   n8n   │
   │ (web)   │  :9000    │ (PHP)   │           │         │
   └─────────┘           └────┬────┘           └─────────┘
                              │
                         ┌────▼────┐
                         │  MySQL  │
                         │ (data)  │
                         └─────────┘
```
