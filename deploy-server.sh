#!/bin/bash

# =============================================================================
# Rafly Helm - Server Deployment Script
# =============================================================================
# Run this on your server after cloning the project
# =============================================================================

set -e

GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

echo -e "${GREEN}🚀 Rafly Helm Server Deployment${NC}"
echo ""

# Check if .env exists
if [ ! -f ".env" ]; then
    echo -e "${YELLOW}⚠ .env not found. Creating from .env.example...${NC}"
    cp .env.example .env
    echo -e "${RED}⚠ IMPORTANT: Edit .env with production values!${NC}"
    echo "   Required: APP_KEY, DB_PASSWORD, MYSQL_ROOT_PASSWORD"
    exit 1
fi

# Check if APP_KEY is set
if ! grep -q "APP_KEY=base64" .env; then
    echo "🔑 Generating APP_KEY..."
    docker run --rm -v $(pwd):/app -w /app php:8.3-cli php -r "echo 'APP_KEY=' . base64_encode(random_bytes(32)) . PHP_EOL;" >> .env
    echo -e "${GREEN}✓ APP_KEY generated${NC}"
fi

echo "🐳 Building and starting containers..."
echo "   This may take 5-10 minutes on first run..."
echo ""

# Build and start
docker-compose -f docker-compose.server.yml build --no-cache
docker-compose -f docker-compose.server.yml up -d

echo ""
echo "⏳ Waiting for MySQL to be ready..."
sleep 15

echo "🗄️ Running database migrations..."
docker-compose -f docker-compose.server.yml exec -T app php artisan migrate --force || true

echo "⚡ Caching configuration..."
docker-compose -f docker-compose.server.yml exec -T app php artisan config:cache || true
docker-compose -f docker-compose.server.yml exec -T app php artisan route:cache || true
docker-compose -f docker-compose.server.yml exec -T app php artisan view:cache || true

echo ""
echo -e "${GREEN}✅ Deployment Complete!${NC}"
echo ""
echo "📱 Your application:"
echo "   • Website: http://YOUR_SERVER_IP"
echo "   • n8n:     http://YOUR_SERVER_IP:5678"
echo ""
echo "📋 Useful commands:"
echo "   docker-compose -f docker-compose.server.yml ps"
echo "   docker-compose -f docker-compose.server.yml logs -f"
echo "   docker-compose -f docker-compose.server.yml down"
echo ""
