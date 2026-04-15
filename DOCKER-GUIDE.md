# Rafly Helm - Docker Deployment Guide

## 🐳 Overview

Deploy Rafly Helm POS dengan Docker Compose menggunakan 3 container:

| Container | Service | Port | Description |
|-----------|---------|------|-------------|
| `raflyhelm-app` | Laravel + PHP-FPM | - | Application backend |
| `raflyhelm-nginx` | Nginx | `8080` | Web server |
| `raflyhelm-mysql` | MySQL 8 | `3307` | Database |
| `raflyhelm-n8n` | n8n | `5678` | Automation workflow |

**Network:** Semua container terhubung di `raflyhelm-network`

---

## 🚀 Quick Start

### 1. Clone Repository

```bash
git clone [your-repo] raflyhelm
cd raflyhelm
```

### 2. Create Environment File

```bash
cp .env.example .env
```

**Edit `.env` for Docker:**
```env
APP_NAME="Rafly Helm POS"
APP_ENV=production
APP_DEBUG=false
APP_URL=http://localhost:8080

# MySQL Configuration (Docker)
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=raflyhelm
DB_USERNAME=raflyhelm
DB_PASSWORD=raflyhelm_secret

# Session & Cache
SESSION_DRIVER=database
SESSION_DOMAIN=null
QUEUE_CONNECTION=database
CACHE_STORE=file

# Fortify
FORTIFY_HOME=/dashboard

# CORS
CORS_ALLOWED_ORIGINS="${APP_URL}"
```

### 3. Start Docker Containers

```bash
# Build and start all services
docker-compose up -d --build

# Check status
docker-compose ps

# View logs
docker-compose logs -f
```

### 4. Initialize Database

```bash
# Run migrations
docker-compose exec app php artisan migrate --force

# (Optional) Seed database
docker-compose exec app php artisan db:seed --force
```

### 5. Access Applications

| Service | URL | Description |
|---------|-----|-------------|
| **Rafly Helm POS** | http://localhost:8080 | Main application |
| **n8n** | http://localhost:5678 | Workflow automation |
| **MySQL** | localhost:3307 | Database (external access) |

**n8n Credentials:**
- Username: `admin`
- Password: `raflyhelm_n8n`

---

## 📁 Project Structure

```
raflyhelm/
├── docker-compose.yml          # Main compose file
├── Dockerfile                  # Laravel app image
├── .dockerignore              # Exclude files from build
├── docker/
│   ├── nginx/
│   │   └── default.conf       # Nginx configuration
│   └── mysql/
│       └── init.sql           # Database initialization
├── .env                       # Environment variables
└── ... (Laravel files)
```

---

## 🔧 Useful Commands

### Container Management

```bash
# Start all services
docker-compose up -d

# Stop all services
docker-compose down

# Stop and remove volumes (WARNING: deletes data!)
docker-compose down -v

# Restart specific service
docker-compose restart nginx
docker-compose restart app

# View logs
docker-compose logs -f          # All services
docker-compose logs -f app      # Laravel only
docker-compose logs -f mysql    # MySQL only
docker-compose logs -f n8n      # n8n only
```

### Laravel Commands

```bash
# Run artisan commands
docker-compose exec app php artisan [command]

# Examples:
docker-compose exec app php artisan migrate
docker-compose exec app php artisan cache:clear
docker-compose exec app php artisan config:cache
docker-compose exec app php artisan route:cache
docker-compose exec app php artisan view:cache

# Open bash in app container
docker-compose exec app sh
```

### Database Access

```bash
# MySQL CLI inside container
docker-compose exec mysql mysql -u raflyhelm -p raflyhelm

# Or connect from host (port 3307)
mysql -h 127.0.0.1 -P 3307 -u raflyhelm -p
```

### Queue Worker

```bash
# Run queue worker (foreground)
docker-compose exec app php artisan queue:work

# Or run in background with supervisor (advanced)
```

---

## 🌐 Networking

All containers are connected to `raflyhelm-network`:

```
┌─────────────────────────────────────────────────────────┐
│                  raflyhelm-network                      │
│                                                         │
│  ┌──────────┐    ┌──────────┐    ┌──────────────────┐  │
│  │  nginx   │────│   app    │────│      mysql       │  │
│  │  :80     │    │  :9000   │    │     :3306        │  │
│  └────┬─────┘    └──────────┘    └──────────────────┘  │
│       │                                                 │
│       │              ┌──────────────────┐              │
│       └──────────────│       n8n        │              │
│                      │     :5678        │              │
│                      └──────────────────┘              │
└─────────────────────────────────────────────────────────┘
```

**Container Communication:**
- `app` → `mysql:3306` (database)
- `nginx` → `app:9000` (php-fpm)
- `n8n` → `mysql:3306` (optional, for n8n database)

---

## 💾 Data Persistence

| Volume | Container Path | Description |
|--------|----------------|-------------|
| `raflyhelm-mysql-data` | `/var/lib/mysql` | MySQL database files |
| `raflyhelm-n8n-data` | `/home/node/.n8n` | n8n workflows & credentials |

**Backup:**
```bash
# Backup MySQL
docker exec raflyhelm-mysqldump -u root -p raflyhelm > backup.sql

# Backup n8n
docker run --rm -v raflyhelm-n8n-data:/data -v $(pwd):/backup alpine tar czf /backup/n8n-backup.tar.gz -C /data .
```

---

## 🔒 Production Deployment

### 1. Update Environment

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://raflyhelm.rafuri.com

# Strong passwords!
MYSQL_ROOT_PASSWORD=your_strong_root_password
MYSQL_PASSWORD=your_strong_db_password
N8N_BASIC_AUTH_PASSWORD=your_strong_n8n_password
```

### 2. Use External Database (Recommended)

Edit `docker-compose.yml`:
```yaml
# Remove mysql service
# Update app environment:
environment:
  DB_HOST: your-external-mysql-host
  DB_PORT: 3306
```

### 3. Reverse Proxy (Nginx/Traefik)

Use external Nginx or Traefik for SSL:
```yaml
# docker-compose.prod.yml
services:
  app:
    environment:
      - APP_URL=https://raflyhelm.rafuri.com
  
  # Remove nginx service, use external proxy
  # Or configure Traefik labels
```

### 4. SSL with Let's Encrypt

Use Traefik or external Nginx:
```bash
# Example with Traefik
docker-compose -f docker-compose.yml -f docker-compose.prod.yml up -d
```

---

## 🐛 Troubleshooting

### "Connection refused" to MySQL
```bash
# Check MySQL is running
docker-compose ps

# Check logs
docker-compose logs mysql

# Verify credentials
docker-compose exec mysql mysql -u raflyhelm -p -e "SHOW DATABASES;"
```

### "Permission denied" on storage
```bash
# Fix permissions
docker-compose exec app chown -R www-data:www-data storage bootstrap/cache
docker-compose exec app chmod -R 775 storage bootstrap/cache
```

### "Class not found" errors
```bash
# Rebuild autoloader
docker-compose exec app composer dump-autoload

# Clear all caches
docker-compose exec app php artisan cache:clear
docker-compose exec app php artisan config:clear
```

### n8n not accessible
```bash
# Check n8n logs
docker-compose logs n8n

# Restart n8n
docker-compose restart n8n
```

### Port already in use
```bash
# Change ports in docker-compose.yml
ports:
  - "8081:80"      # Change 8080 to 8081
  - "3308:3306"    # Change 3307 to 3308
  - "5679:5678"    # Change 5678 to 5679
```

---

## 📊 Resource Usage

| Container | CPU | Memory | Notes |
|-----------|-----|--------|-------|
| app | 0.5 | 512MB | PHP-FPM |
| nginx | 0.1 | 128MB | Web server |
| mysql | 0.5 | 1GB | Database |
| n8n | 0.5 | 512MB | Workflow engine |

**Total:** ~2 CPU cores, ~2.2GB RAM

---

## 🎉 Complete!

Your Rafly Helm POS is now running with Docker!

**Access:**
- 🏪 POS: http://localhost:8080
- 🤖 n8n: http://localhost:5678
- 🗄️ MySQL: localhost:3307

**Next Steps:**
1. Configure n8n workflows
2. Set up SSL for production
3. Configure backups

Happy deploying! 🚀
