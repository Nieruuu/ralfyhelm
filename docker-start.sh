#!/bin/bash

# =============================================================================
# Rafly Helm - Docker Quick Start Script
# =============================================================================

set -e

GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

echo -e "${GREEN}🚀 Rafly Helm Docker Setup${NC}"
echo ""

# Check if .env exists
if [ ! -f ".env" ]; then
    echo -e "${YELLOW}⚠ .env file not found. Creating from .env.example...${NC}"
    cp .env.example .env
    echo -e "${GREEN}✓ .env created${NC}"
    echo ""
    echo "⚠ Please edit .env file and configure database settings:"
    echo "  - DB_CONNECTION=mysql"
    echo "  - DB_HOST=mysql"
    echo "  - DB_DATABASE=raflyhelm"
    echo "  - DB_USERNAME=raflyhelm"
    echo "  - DB_PASSWORD=raflyhelm_secret"
    echo ""
    read -p "Press Enter to continue after editing .env..."
fi

# Generate app key if not set
if ! grep -q "APP_KEY=" .env || grep -q "APP_KEY=$" .env; then
    echo "🔑 Generating app key..."
    docker-compose run --rm app php artisan key:generate
fi

# Start containers
echo "🐳 Starting Docker containers..."
docker-compose up -d --build

# Wait for MySQL
echo "⏳ Waiting for MySQL to be ready..."
sleep 10

# Run migrations
echo "🗄️ Running database migrations..."
docker-compose exec -T app php artisan migrate --force || true

# Cache optimization
echo "⚡ Optimizing application..."
docker-compose exec -T app php artisan config:cache || true
docker-compose exec -T app php artisan route:cache || true
docker-compose exec -T app php artisan view:cache || true

echo ""
echo -e "${GREEN}✅ Setup Complete!${NC}"
echo ""
echo "📱 Access your application:"
echo "  • Rafly Helm: http://localhost:8080"
echo "  • n8n:        http://localhost:5678"
echo "  • MySQL:      localhost:3307"
echo ""
echo "Useful commands:"
echo "  docker-compose logs -f    # View logs"
echo "  docker-compose down       # Stop containers"
echo "  docker-compose ps         # Check status"
echo ""
