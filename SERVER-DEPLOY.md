# Rafly Helm - Server Deployment Guide

## 🎯 Overview

Deploy ke server VPS dengan Docker Compose:
- **MySQL** container (port 3306)
- **Laravel** container (PHP-FPM)
- **Nginx** container (port 80/443)
- **Queue Worker** container
- **Scheduler** container
- **n8n** container (port 5678)

## 📋 Prerequisites

- VPS dengan Ubuntu 20.04/22.04
- Docker & Docker Compose terinstall
- Domain pointing ke server (opsional)

### Install Docker (jika belum)

```bash
curl -fsSL https://get.docker.com -o get-docker.sh
sudo sh get-docker.sh
sudo usermod -aG docker $USER
newgrp docker
```

## 🚀 Deployment Steps

### 1. Upload Project ke Server

```bash
# Di local machine, zip project
zip -r raflyhelm.zip raflyhelm -x "*.git*" -x "node_modules/*" -x "vendor/*"

# Upload ke server
scp raflyhelm.zip root@YOUR_SERVER_IP:/root/

# SSH ke server
ssh root@YOUR_SERVER_IP

# Extract
unzip raflyhelm.zip
cd raflyhelm
```

### 2. Setup Environment

```bash
cp .env.example .env
nano .env
```

**Isi .env:**
```env
APP_NAME="Rafly Helm POS"
APP_ENV=production
APP_DEBUG=false
APP_URL=http://YOUR_SERVER_IP

# Generate: openssl rand -base64 32
APP_KEY=base64:xxxxxxxxxxxxxxxx

# Database (MySQL container)
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=raflyhelm
DB_USERNAME=raflyhelm
DB_PASSWORD=STRONG_PASSWORD_HERE

# MySQL Root (untuk admin)
MYSQL_ROOT_PASSWORD=STRONG_ROOT_PASSWORD

# Session
SESSION_DRIVER=database
SESSION_DOMAIN=null

# n8n
N8N_USER=admin
N8N_PASSWORD=STRONG_N8N_PASSWORD
N8N_HOST=YOUR_SERVER_IP
N8N_WEBHOOK_URL=http://YOUR_SERVER_IP:5678/
```

### 3. Run Deployment Script

```bash
chmod +x deploy-server.sh
./deploy-server.sh
```

Atau manual:
```bash
# Build
docker-compose -f docker-compose.server.yml build

# Start
docker-compose -f docker-compose.server.yml up -d

# Migrate
docker-compose -f docker-compose.server.yml exec app php artisan migrate --force

# Cache
docker-compose -f docker-compose.server.yml exec app php artisan config:cache
docker-compose -f docker-compose.server.yml exec app php artisan route:cache
```

### 4. Verify Deployment

```bash
# Check containers
docker-compose -f docker-compose.server.yml ps

# Check logs
docker-compose -f docker-compose.server.yml logs -f

# Test MySQL
docker-compose -f docker-compose.server.yml exec mysql mysql -u raflyhelm -p -e "SHOW DATABASES;"
```

## 🌐 Access

| Service | URL | Notes |
|---------|-----|-------|
| Website | `http://YOUR_SERVER_IP` | Main application |
| n8n | `http://YOUR_SERVER_IP:5678` | Workflow automation |
| MySQL | `YOUR_SERVER_IP:3306` | External access |

## 🔧 Management Commands

```bash
# View logs
docker-compose -f docker-compose.server.yml logs -f app
docker-compose -f docker-compose.server.yml logs -f mysql
docker-compose -f docker-compose.server.yml logs -f n8n

# Restart service
docker-compose -f docker-compose.server.yml restart app

# Update code (after git pull)
docker-compose -f docker-compose.server.yml exec app php artisan migrate
docker-compose -f docker-compose.server.yml exec app php artisan optimize

# Backup database
docker-compose -f docker-compose.server.yml exec mysql mysqldump -u root -p raflyhelm > backup.sql

# Shell ke container
docker-compose -f docker-compose.server.yml exec app sh
docker-compose -f docker-compose.server.yml exec mysql bash
```

## 🛑 Stop / Remove

```bash
# Stop containers
docker-compose -f docker-compose.server.yml down

# Stop + remove volumes (HAPUS SEMUA DATA!)
docker-compose -f docker-compose.server.yml down -v
```

## 🔒 SSL with Let's Encrypt (Optional)

```bash
# Install certbot
docker run -it --rm --name certbot \
  -v "/etc/letsencrypt:/etc/letsencrypt" \
  -v "/var/lib/letsencrypt:/var/lib/letsencrypt" \
  certbot/certbot certonly --standalone -d yourdomain.com

# Copy certs ke docker/nginx/ssl/
# Update docker-compose.server.yml untuk mount SSL
```

## 🐛 Troubleshooting

### Build stuck / lama
```bash
# Cancel dengan Ctrl+C
# Clear cache
docker builder prune -f
docker system prune -f

# Retry
docker-compose -f docker-compose.server.yml build --no-cache
```

### MySQL connection failed
```bash
# Check MySQL status
docker-compose -f docker-compose.server.yml logs mysql

# Reset MySQL (HAPUS DATA!)
docker-compose -f docker-compose.server.yml down -v
docker-compose -f docker-compose.server.yml up -d mysql
sleep 20
docker-compose -f docker-compose.server.yml up -d
```

### Permission denied
```bash
# Fix storage permissions
docker-compose -f docker-compose.server.yml exec app chown -R www-data:www-data storage bootstrap/cache
```

## 📊 Container Resources

| Container | Memory | CPU |
|-----------|--------|-----|
| mysql | 1GB | 0.5 |
| app | 512MB | 0.5 |
| nginx | 128MB | 0.1 |
| queue | 256MB | 0.2 |
| scheduler | 128MB | 0.1 |
| n8n | 512MB | 0.5 |

**Total: ~2.5GB RAM, 2 CPU cores**

## ✅ Checklist

- [ ] Docker & Docker Compose installed
- [ ] Project uploaded ke server
- [ ] `.env` configured dengan benar
- [ ] `APP_KEY` digenerate
- [ ] Database password strong
- [ ] Build berhasil
- [ ] Migration sukses
- [ ] Website accessible
- [ ] n8n accessible
- [ ] MySQL accessible (jika perlu)

## 🎉 Done!

Your Rafly Helm POS is now running on server with Docker! 🚀
