# Rafly Helm - Docker Deployment

## Quick Start

### 1. Setup Environment

```bash
cp .env.example .env
# Edit .env and set APP_KEY, passwords
```

### 2. Start Containers

```bash
docker-compose up -d --build
```

### 3. Run Migrations

```bash
docker-compose exec app php artisan migrate --force
```

### 4. Access

- Website: http://YOUR_SERVER_IP
- n8n: http://YOUR_SERVER_IP:5678

## Commands

```bash
# View logs
docker-compose logs -f

# Stop
docker-compose down

# Update after git pull
docker-compose exec app php artisan migrate
docker-compose exec app php artisan optimize
```
