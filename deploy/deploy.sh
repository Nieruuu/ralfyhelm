#!/bin/bash

# =============================================================================
# Rafly Helm - Single Domain Deployment Script
# =============================================================================
# Deploy to: raflyhelm.rafuri.com
# =============================================================================

set -e

echo "🚀 Starting Rafly Helm Deployment (Single Domain)..."

# Configuration
APP_DIR="/var/www/raflyhelm"
PHP_VERSION="8.3"
DOMAIN="raflyhelm.rafuri.com"

# Colors
GREEN='\033[0;32m'
RED='\033[0;31m'
YELLOW='\033[1;33m'
NC='\033[0m'

# Function to print status
print_status() {
    echo -e "${GREEN}✓${NC} $1"
}

print_error() {
    echo -e "${RED}✗${NC} $1"
}

print_warning() {
    echo -e "${YELLOW}⚠${NC} $1"
}

# Check if running as root
if [[ $EUID -ne 0 ]]; then
   print_error "This script must be run as root (use sudo)"
   exit 1
fi

# Step 1: Navigate to app directory
echo ""
echo "📁 Step 1: Setting up application directory..."
if [ ! -d "$APP_DIR" ]; then
    mkdir -p $APP_DIR
    print_status "Created directory: $APP_DIR"
else
    print_status "Directory exists: $APP_DIR"
fi
cd $APP_DIR

# Step 2: Fix permissions
echo ""
echo "🔐 Step 2: Fixing permissions..."
chown -R www-data:www-data $APP_DIR
chmod -R 755 $APP_DIR
chmod -R 775 storage bootstrap/cache 2>/dev/null || true
print_status "Permissions fixed"

# Step 3: Install PHP dependencies
echo ""
echo "📦 Step 3: Installing PHP dependencies..."
if command -v composer &> /dev/null; then
    sudo -u www-data composer install --no-dev --optimize-autoloader --no-interaction
    print_status "PHP dependencies installed"
else
    print_error "Composer not found. Install: https://getcomposer.org/download/"
    exit 1
fi

# Step 4: Install Node dependencies & build
echo ""
echo "🟢 Step 4: Building frontend assets..."
if command -v npm &> /dev/null; then
    npm ci
    npm run build
    print_status "Frontend assets built"
else
    print_warning "Node.js not found. Skipping build (run manually later)"
fi

# Step 5: Environment setup
echo ""
echo "⚙️  Step 5: Setting up environment..."
if [ ! -f ".env" ]; then
    if [ -f ".env.example" ]; then
        cp .env.example .env
        php artisan key:generate
        print_status "Environment file created from .env.example"
        print_warning "IMPORTANT: Edit .env and configure database settings!"
    else
        print_error ".env.example not found!"
        exit 1
    fi
else
    print_status "Environment file already exists"
fi

# Step 6: Database migration
echo ""
echo "🗄️  Step 6: Database setup..."
read -p "Run database migrations? (y/n) " -n 1 -r
echo
if [[ $REPLY =~ ^[Yy]$ ]]; then
    php artisan migrate --force
    print_status "Migrations completed"
fi

# Step 7: Cache optimization
echo ""
echo "⚡ Step 7: Optimizing application..."
php artisan config:cache
php artisan route:cache
php artisan view:cache
declare -i cache_result=$?
if [ $cache_result -eq 0 ]; then
    print_status "Application optimized"
else
    print_warning "Some caches could not be created (this is OK for first deploy)"
fi

# Step 8: Nginx configuration
echo ""
echo "🌐 Step 8: Nginx configuration..."
if [ -f "deploy/nginx-single-domain.conf" ]; then
    if [ ! -f "/etc/nginx/sites-available/raflyhelm" ]; then
        cp deploy/nginx-single-domain.conf /etc/nginx/sites-available/raflyhelm
        ln -s /etc/nginx/sites-available/raflyhelm /etc/nginx/sites-enabled/ 2>/dev/null || true
        print_status "Nginx config installed"
        print_warning "Update SSL paths in /etc/nginx/sites-available/raflyhelm"
    else
        print_status "Nginx config already exists"
    fi
else
    print_warning "nginx-single-domain.conf not found in deploy/"
fi

# Step 9: SSL Certificate
echo ""
echo "🔒 Step 9: SSL Certificate..."
if command -v certbot &> /dev/null; then
    if [ ! -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]; then
        print_warning "SSL certificate not found. Run:"
        echo "    certbot --nginx -d $DOMAIN"
    else
        print_status "SSL certificate exists"
    fi
else
    print_warning "Certbot not found. Install:"
    echo "    apt install certbot python3-certbot-nginx"
fi

# Step 10: Restart services
echo ""
echo "🔄 Step 10: Restarting services..."
nginx -t && systemctl reload nginx
if [ $? -eq 0 ]; then
    print_status "Nginx reloaded"
else
    print_error "Nginx config test failed"
fi

systemctl restart php${PHP_VERSION}-fpm 2>/dev/null || systemctl restart php-fpm
print_status "PHP-FPM restarted"

# Step 11: Queue workers (optional)
if command -v supervisorctl &> /dev/null; then
    echo ""
    echo "👷 Step 11: Queue workers..."
    supervisorctl reread 2>/dev/null || true
    supervisorctl update 2>/dev/null || true
    supervisorctl restart raflyhelm-worker:* 2>/dev/null || print_warning "Queue workers not configured"
fi

# Final status
echo ""
echo "=========================================="
echo "🎉 Deployment Complete!"
echo "=========================================="
echo ""
echo "Your application should be accessible at:"
echo "  • https://$DOMAIN"
echo "  • https://$DOMAIN/login"
echo "  • https://$DOMAIN/pos (kasir)"
echo "  • https://$DOMAIN/admin (admin)"
echo ""
echo "Next steps:"
echo "  1. Ensure DNS A record points to this server"
echo "  2. Install SSL: certbot --nginx -d $DOMAIN"
echo "  3. Create admin user: php artisan tinker"
echo ""
echo "Logs:"
echo "  tail -f /var/log/nginx/raflyhelm-error.log"
echo "  tail -f $APP_DIR/storage/logs/laravel.log"
echo ""
