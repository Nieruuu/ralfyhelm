#!/bin/bash
# =============================================================================
# Cloudflare Tunnel Diagnostic Script for Rafly Helm
# Jalankan di server via SSH (Tailscale) untuk diagnose masalah domain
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
echo -e "${CYAN}  Cloudflare Tunnel Diagnostic Tool    ${NC}"
echo -e "${CYAN}========================================${NC}"
echo ""

# ============================================================================
# 1. CEK DOCKER CONTAINERS
# ============================================================================
echo -e "${BLUE}[1/8]${NC} Mengecek status Docker containers..."
echo ""

if command -v docker &> /dev/null; then
    echo -e "${CYAN}--- Docker Compose Status ---${NC}"
    docker compose ps 2>/dev/null || docker-compose ps 2>/dev/null || echo -e "${YELLOW}⚠ docker compose tidak ditemukan di direktori ini${NC}"
    
    echo ""
    echo -e "${CYAN}--- All Docker Containers ---${NC}"
    docker ps --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}" 2>/dev/null || echo -e "${RED}✗ Tidak bisa membaca docker ps${NC}"
else
    echo -e "${YELLOW}⚠ Docker tidak terinstall atau tidak ditemukan${NC}"
fi
echo ""

# ============================================================================
# 2. CEK NGINX DI HOST & DOCKER
# ============================================================================
echo -e "${BLUE}[2/8]${NC} Mengecek Nginx..."
echo ""

# Check nginx on host (if installed)
if command -v nginx &> /dev/null; then
    echo -e "${CYAN}--- Nginx Host Status ---${NC}"
    sudo systemctl is-active nginx 2>/dev/null && echo -e "${GREEN}✓ Nginx host aktif${NC}" || echo -e "${YELLOW}⚠ Nginx host tidak aktif${NC}"
else
    echo -e "${YELLOW}ℹ Nginx tidak terinstall di host (menggunakan Docker nginx)${NC}"
fi

# Check nginx container
if docker ps --format "{{.Names}}" | grep -q "nginx" 2>/dev/null; then
    echo -e "${GREEN}✓ Nginx container running${NC}"
    echo -e "${CYAN}--- Nginx Container Logs (10 baris terakhir) ---${NC}"
    docker logs --tail 10 $(docker ps -q --filter "name=nginx") 2>/dev/null || true
else
    echo -e "${RED}✗ Nginx container TIDAK running${NC}"
fi
echo ""

# ============================================================================
# 3. CEK KONEKTIVITAS LOCALHOST:80
# ============================================================================
echo -e "${BLUE}[3/8]${NC} Mengecek konektivitas localhost:80..."
echo ""

if curl -s -o /dev/null -w "%{http_code}" http://localhost:80 | grep -q "200\|301\|302\|401\|403"; then
    HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" http://localhost:80)
    echo -e "${GREEN}✓ localhost:80 respond dengan HTTP $HTTP_CODE${NC}"
else
    HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" http://localhost:80 || echo "000")
    echo -e "${RED}✗ localhost:80 respond dengan HTTP $HTTP_CODE (tidak normal)${NC}"
fi

# Test with Host header
echo -e "${CYAN}--- Test dengan Host Header ---${NC}"
if curl -s -o /dev/null -w "%{http_code}" -H "Host: $DOMAIN" http://localhost:80 | grep -q "200\|301\|302\|401\|403"; then
    HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" -H "Host: $DOMAIN" http://localhost:80)
    echo -e "${GREEN}✓ localhost:80 dengan Host $DOMAIN respond HTTP $HTTP_CODE${NC}"
else
    HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" -H "Host: $DOMAIN" http://localhost:80 || echo "000")
    echo -e "${RED}✗ localhost:80 dengan Host $DOMAIN respond HTTP $HTTP_CODE${NC}"
fi
echo ""

# ============================================================================
# 4. CEK CLOUDFLARED SERVICE
# ============================================================================
echo -e "${BLUE}[4/8]${NC} Mengecek Cloudflared service..."
echo ""

if command -v cloudflared &> /dev/null; then
    echo -e "${GREEN}✓ cloudflared terinstall:${NC} $(cloudflared --version 2>&1 | head -1)"
    echo ""
    
    echo -e "${CYAN}--- Cloudflared Service Status ---${NC}"
    sudo systemctl status cloudflared --no-pager 2>/dev/null || echo -e "${RED}✗ Service cloudflared tidak ditemukan${NC}"
    echo ""
    
    echo -e "${CYAN}--- Cloudflared Tunnel List ---${NC}"
    cloudflared tunnel list 2>/dev/null || echo -e "${RED}✗ Tidak bisa list tunnel${NC}"
    echo ""
    
    echo -e "${CYAN}--- Cloudflared Tunnel Info ---${NC}"
    cloudflared tunnel info "$TUNNEL_NAME" 2>/dev/null || echo -e "${RED}✗ Tidak bisa get info tunnel '$TUNNEL_NAME'${NC}"
    echo ""
else
    echo -e "${RED}✗ cloudflared TIDAK terinstall!${NC}"
fi
echo ""

# ============================================================================
# 5. CEK LOG CLOUDFLARED
# ============================================================================
echo -e "${BLUE}[5/8]${NC} Mengecek log Cloudflared..."
echo ""

echo -e "${CYAN}--- Journalctl Log (30 baris terakhir) ---${NC}"
sudo journalctl -u cloudflared -n 30 --no-pager 2>/dev/null || echo -e "${YELLOW}⚠ Tidak bisa membaca journalctl${NC}"
echo ""

echo -e "${CYAN}--- Log File (/var/log/cloudflared.log) ---${NC}"
if [ -f /var/log/cloudflared.log ]; then
    sudo tail -n 30 /var/log/cloudflared.log 2>/dev/null || echo -e "${YELLOW}⚠ Tidak bisa membaca log file${NC}"
else
    echo -e "${YELLOW}⚠ File /var/log/cloudflared.log tidak ditemukan${NC}"
fi
echo ""

# ============================================================================
# 6. CEK KONFIGURASI CLOUDFLARED
# ============================================================================
echo -e "${BLUE}[6/8]${NC} Mengecek konfigurasi Cloudflared..."
echo ""

CONFIG_PATHS=(
    "/etc/cloudflared/config.yml"
    "$HOME/.cloudflared/config.yml"
    "/root/.cloudflared/config.yml"
)

CONFIG_FOUND=false
for CONFIG in "${CONFIG_PATHS[@]}"; do
    if [ -f "$CONFIG" ]; then
        echo -e "${GREEN}✓ Config ditemukan di: $CONFIG${NC}"
        echo -e "${CYAN}--- Isi Config ---${NC}"
        cat "$CONFIG"
        CONFIG_FOUND=true
        echo ""
        
        # Check credentials file referenced
        CRED_FILE=$(grep "credentials-file" "$CONFIG" | awk '{print $2}' | tr -d '"' 2>/dev/null)
        if [ -n "$CRED_FILE" ]; then
            if [ -f "$CRED_FILE" ]; then
                echo -e "${GREEN}✓ Credentials file ditemukan: $CRED_FILE${NC}"
            else
                echo -e "${RED}✗ Credentials file TIDAK ditemukan: $CRED_FILE${NC}"
            fi
        fi
        echo ""
        break
    fi
done

if [ "$CONFIG_FOUND" = false ]; then
    echo -e "${RED}✗ Config file TIDAK ditemukan di lokasi manapun!${NC}"
    echo "Lokasi yang dicari:"
    printf '  %s\n' "${CONFIG_PATHS[@]}"
fi
echo ""

# ============================================================================
# 7. CEK DNS RESOLUSI DARI SERVER
# ============================================================================
echo -e "${BLUE}[7/8]${NC} Mengecek DNS resolution untuk $DOMAIN..."
echo ""

echo -e "${CYAN}--- nslookup $DOMAIN ---${NC}"
nslookup "$DOMAIN" 2>/dev/null || echo -e "${YELLOW}⚠ nslookup gagal${NC}"
echo ""

echo -e "${CYAN}--- dig $DOMAIN ---${NC}"
if command -v dig &> /dev/null; then
    dig "$DOMAIN" +short 2>/dev/null || echo -e "${YELLOW}⚠ dig gagal${NC}"
else
    echo -e "${YELLOW}ℹ dig tidak terinstall${NC}"
fi
echo ""

echo -e "${CYAN}--- Ping $DOMAIN ---${NC}"
ping -c 2 "$DOMAIN" 2>/dev/null || echo -e "${YELLOW}⚠ Ping gagal (bisa jadi ICMP di-block)${NC}"
echo ""

# ============================================================================
# 8. CEK NETWORK & PORT LISTENING
# ============================================================================
echo -e "${BLUE}[8/8]${NC} Mengecek network dan port..."
echo ""

echo -e "${CYAN}--- Port 80 Listen ---${NC}"
sudo ss -tlnp | grep ':80 ' 2>/dev/null || sudo netstat -tlnp 2>/dev/null | grep ':80 ' || echo -e "${YELLOW}⚠ Tidak bisa cek port${NC}"
echo ""

echo -e "${CYAN}--- IP Address Server ---${NC}"
ip addr show 2>/dev/null | grep "inet " || ifconfig 2>/dev/null | grep "inet " || echo -e "${YELLOW}⚠ Tidak bisa membaca IP${NC}"
echo ""

# ============================================================================
# RINGKASAN & REKOMENDASI
# ============================================================================
echo -e "${CYAN}========================================${NC}"
echo -e "${CYAN}  RINGKASAN & REKOMENDASI              ${NC}"
echo -e "${CYAN}========================================${NC}"
echo ""

# Check key indicators
CLOUDFLARED_ACTIVE=false
NGINX_RESPONDING=false
DOCKER_RUNNING=false

if command -v cloudflared &> /dev/null; then
    if sudo systemctl is-active --quiet cloudflared 2>/dev/null; then
        CLOUDFLARED_ACTIVE=true
    fi
fi

if curl -s -o /dev/null -w "%{http_code}" http://localhost:80 2>/dev/null | grep -q "200\|301\|302"; then
    NGINX_RESPONDING=true
fi

if docker ps &> /dev/null; then
    if docker ps --format "{{.Names}}" | grep -qE "nginx|app" 2>/dev/null; then
        DOCKER_RUNNING=true
    fi
fi

echo -e "${CYAN}Status Singkat:${NC}"
if [ "$DOCKER_RUNNING" = true ]; then
    echo -e "  ${GREEN}✓ Docker containers running${NC}"
else
    echo -e "  ${RED}✗ Docker containers TIDAK running${NC}"
fi

if [ "$NGINX_RESPONDING" = true ]; then
    echo -e "  ${GREEN}✓ Nginx merespon di localhost:80${NC}"
else
    echo -e "  ${RED}✗ Nginx TIDAK merespon di localhost:80${NC}"
fi

if [ "$CLOUDFLARED_ACTIVE" = true ]; then
    echo -e "  ${GREEN}✓ Cloudflared service aktif${NC}"
else
    echo -e "  ${RED}✗ Cloudflared service TIDAK aktif${NC}"
fi

echo ""
echo -e "${CYAN}Tindakan yang mungkin perlu dilakukan:${NC}"

if [ "$DOCKER_RUNNING" = false ]; then
    echo -e "  ${YELLOW}1. Docker containers mati. Jalankan:${NC}"
    echo -e "     ${BLUE}cd ~/raflyhelm && docker compose up -d${NC}"
fi

if [ "$NGINX_RESPONDING" = false ] && [ "$DOCKER_RUNNING" = true ]; then
    echo -e "  ${YELLOW}1. Nginx di Docker tidak merespon. Cek log:${NC}"
    echo -e "     ${BLUE}docker compose logs -f nginx${NC}"
    echo -e "     ${BLUE}docker compose logs -f app${NC}"
fi

if [ "$CLOUDFLARED_ACTIVE" = false ]; then
    echo -e "  ${YELLOW}2. Cloudflared service mati. Coba restart:${NC}"
    echo -e "     ${BLUE}sudo systemctl restart cloudflared${NC}"
    echo -e "     ${BLUE}sudo systemctl status cloudflared${NC}"
    echo ""
    echo -e "  ${YELLOW}   Jika masih gagal, cek apakah credentials masih valid:${NC}"
    echo -e "     ${BLUE}cloudflared tunnel list${NC}"
    echo -e "     ${BLUE}cloudflared tunnel info raflyhelm${NC}"
fi

if [ "$CLOUDFLARED_ACTIVE" = true ] && [ "$NGINX_RESPONDING" = true ]; then
    echo -e "  ${YELLOW}1. Service lokal berjalan normal. Masalah kemungkinan di:${NC}"
    echo -e "     - DNS Cloudflare (cek dashboard Cloudflare)"
    echo -e "     - Tunnel credentials expired/broken"
    echo -e "     - Cloudflare network issue"
    echo ""
    echo -e "  ${YELLOW}   Coba restart cloudflared:${NC}"
    echo -e "     ${BLUE}sudo systemctl restart cloudflared${NC}"
    echo -e "  ${YELLOW}   Lihat log realtime:${NC}"
    echo -e "     ${BLUE}sudo journalctl -u cloudflared -f${NC}"
    echo ""
    echo -e "  ${YELLOW}   Jika restart tidak membantu, coba re-create tunnel:${NC}"
    echo -e "     ${BLUE}cloudflared tunnel cleanup raflyhelm${NC}"
    echo -e "     ${BLUE}cloudflared tunnel route dns raflyhelm raflyhelm.rafuri.com${NC}"
    echo -e "     ${BLUE}sudo systemctl restart cloudflared${NC}"
fi

echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}  Diagnose Selesai                     ${NC}"
echo -e "${GREEN}========================================${NC}"
