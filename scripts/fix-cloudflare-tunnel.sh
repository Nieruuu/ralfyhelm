#!/bin/bash
# =============================================================================
# Cloudflare Tunnel Quick-Fix Script
# Jalankan ini di server jika domain tiba-tiba tidak bisa diakses
# =============================================================================

set -e

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
CYAN='\033[0;36m'
NC='\033[0m'

DOMAIN="raflyhelm.rafuri.com"
TUNNEL_NAME="raflyhelm"

echo -e "${CYAN}========================================${NC}"
echo -e "${CYAN}  Cloudflare Tunnel Quick-Fix          ${NC}"
echo -e "${CYAN}========================================${NC}"
echo ""

# ============================================================================
# STEP 1: PASTIKAN DOCKER BERJALAN
# ============================================================================
echo -e "${BLUE}[Step 1]${NC} Memastikan Docker containers berjalan..."

if ! docker ps &> /dev/null; then
    echo -e "${RED}✗ Docker tidak berjalan!${NC}"
    echo -e "${YELLOW}Silakan start Docker terlebih dahulu.${NC}"
    exit 1
fi

if ! docker ps --format "{{.Names}}" | grep -qE "nginx|app" 2>/dev/null; then
    echo -e "${YELLOW}⚠ Docker containers tidak ditemukan. Mencoba start...${NC}"
    cd ~/raflyhelm 2>/dev/null || cd /root/raflyhelm 2>/dev/null || true
    if [ -f "docker-compose.yml" ] || [ -f "compose.yml" ]; then
        docker compose up -d 2>/dev/null || docker-compose up -d 2>/dev/null || true
        sleep 5
    else
        echo -e "${YELLOW}⚠ docker-compose.yml tidak ditemukan di direktori ini${NC}"
    fi
else
    echo -e "${GREEN}✓ Docker containers sudah berjalan${NC}"
fi

# ============================================================================
# STEP 2: PASTIKAN LOCALHOST:80 MERESPON
# ============================================================================
echo -e "${BLUE}[Step 2]${NC} Mengecek konektivitas localhost:80..."

MAX_RETRIES=5
RETRY=0
while [ $RETRY -lt $MAX_RETRIES ]; do
    HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" http://localhost:80 || echo "000")
    if echo "$HTTP_CODE" | grep -qE "200|301|302|401|403"; then
        echo -e "${GREEN}✓ localhost:80 merespon dengan HTTP $HTTP_CODE${NC}"
        break
    else
        RETRY=$((RETRY + 1))
        if [ $RETRY -eq $MAX_RETRIES ]; then
            echo -e "${RED}✗ localhost:80 tidak merespon setelah $MAX_RETRIES percobaan${NC}"
            echo -e "${YELLOW}Cek Docker containers:${NC}"
            echo -e "  ${BLUE}docker compose ps${NC}"
            echo -e "  ${BLUE}docker compose logs -f app${NC}"
            exit 1
        fi
        echo -e "${YELLOW}  Percobaan $RETRY/$MAX_RETRIES: HTTP $HTTP_CODE, menunggu 3 detik...${NC}"
        sleep 3
    fi
done

# ============================================================================
# STEP 3: CEK DAN FIX CLOUDFLARED
# ============================================================================
echo -e "${BLUE}[Step 3]${NC} Memeriksa dan memperbaiki Cloudflared..."

if ! command -v cloudflared &> /dev/null; then
    echo -e "${RED}✗ cloudflared tidak terinstall!${NC}"
    echo -e "${YELLOW}Silakan install dulu:${NC}"
    echo -e "  ${BLUE}wget https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-amd64.deb${NC}"
    echo -e "  ${BLUE}sudo dpkg -i cloudflared-linux-amd64.deb${NC}"
    exit 1
fi

echo -e "${GREEN}✓ cloudflared terinstall${NC}"

# Check if service exists
if ! systemctl list-unit-files | grep -q cloudflared; then
    echo -e "${YELLOW}⚠ Service cloudflared tidak ditemukan. Mencoba install...${NC}"
    
    # Try to find config
    CONFIG_PATH=""
    for path in "/etc/cloudflared/config.yml" "$HOME/.cloudflared/config.yml" "/root/.cloudflared/config.yml"; do
        if [ -f "$path" ]; then
            CONFIG_PATH="$path"
            break
        fi
    done
    
    if [ -z "$CONFIG_PATH" ]; then
        echo -e "${RED}✗ Config file tidak ditemukan!${NC}"
        echo -e "${YELLOW}Anda perlu setup ulang tunnel:${NC}"
        echo -e "  ${BLUE}cloudflared tunnel login${NC}"
        echo -e "  ${BLUE}cloudflared tunnel create raflyhelm${NC}"
        echo -e "  ${BLUE}cloudflared tunnel route dns raflyhelm raflyhelm.rafuri.com${NC}"
        echo -e "  ${BLUE}sudo cloudflared service install${NC}"
        exit 1
    fi
    
    echo -e "${CYAN}Menginstall service dengan config: $CONFIG_PATH${NC}"
    sudo mkdir -p /etc/cloudflared
    sudo cp "$CONFIG_PATH" /etc/cloudflared/config.yml
    
    # Copy credentials
    CONFIG_DIR=$(dirname "$CONFIG_PATH")
    sudo cp "$CONFIG_DIR"/*.json /etc/cloudflared/ 2>/dev/null || true
    
    sudo cloudflared service install 2>/dev/null || true
fi

# Get tunnel info
TUNNEL_INFO=$(cloudflared tunnel info "$TUNNEL_NAME" 2>/dev/null || true)
if [ -z "$TUNNEL_INFO" ]; then
    echo -e "${YELLOW}⚠ Tunnel '$TUNNEL_NAME' tidak ditemukan di cloudflared${NC}"
    echo -e "${YELLOW}Mencoba list tunnel yang tersedia...${NC}"
    cloudflared tunnel list 2>/dev/null || true
    echo ""
    echo -e "${YELLOW}Jika tunnel benar-benar hilang, Anda perlu:${NC}"
    echo -e "  ${BLUE}cloudflared tunnel create raflyhelm${NC}"
    echo -e "  ${BLUE}cloudflared tunnel route dns raflyhelm raflyhelm.rafuri.com${NC}"
else
    echo -e "${GREEN}✓ Tunnel '$TUNNEL_NAME' ditemukan${NC}"
fi

# ============================================================================
# STEP 4: RESTART CLOUDFLARED SERVICE
# ============================================================================
echo -e "${BLUE}[Step 4]${NC} Restart Cloudflared service..."

sudo systemctl daemon-reload 2>/dev/null || true
sudo systemctl restart cloudflared 2>/dev/null || true
sleep 3

if sudo systemctl is-active --quiet cloudflared 2>/dev/null; then
    echo -e "${GREEN}✓ Cloudflared service aktif${NC}"
else
    echo -e "${RED}✗ Cloudflared service GAGAL start${NC}"
    echo -e "${YELLOW}Log error:${NC}"
    sudo journalctl -u cloudflared -n 20 --no-pager 2>/dev/null || true
    exit 1
fi

# ============================================================================
# STEP 5: VERIFIKASI
# ============================================================================
echo -e "${BLUE}[Step 5]${NC} Verifikasi..."
echo ""

echo -e "${CYAN}--- Status Service ---${NC}"
sudo systemctl status cloudflared --no-pager 2>/dev/null | head -10 || true
echo ""

echo -e "${CYAN}--- Tunnel Connections ---${NC}"
cloudflared tunnel info "$TUNNEL_NAME" 2>/dev/null || true
echo ""

echo -e "${YELLOW}Tunggu 10-20 detik untuk tunnel connect...${NC}"
sleep 10

# Test from localhost
LOCAL_TEST=$(curl -s -o /dev/null -w "%{http_code}" -H "Host: $DOMAIN" http://localhost:80 || echo "000")
echo -e "${CYAN}--- Local Test (dengan Host header) ---${NC}"
echo -e "  HTTP Status: $LOCAL_TEST"

echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}  Quick-Fix Selesai!                   ${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo -e "Silakan test akses domain dari browser Anda:"
echo -e "  ${BLUE}https://$DOMAIN${NC}"
echo ""
echo -e "Jika masih tidak bisa, cek log realtime:"
echo -e "  ${BLUE}sudo journalctl -u cloudflared -f${NC}"
echo ""
echo -e "Jalankan script diagnose untuk analisis detail:"
echo -e "  ${BLUE}bash scripts/diagnose-cloudflare-tunnel.sh${NC}"
