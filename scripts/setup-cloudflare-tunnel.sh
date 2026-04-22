#!/bin/bash
# =============================================================================
# Cloudflare Tunnel Setup Script for Rafly Helm
# Run this on your server (100.119.209.46) via SSH
# =============================================================================

set -e

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Variables
TUNNEL_NAME="raflyhelm"
DOMAIN="raflyhelm.rafuri.com"

echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}  Cloudflare Tunnel Setup - Rafly Helm ${NC}"
echo -e "${BLUE}========================================${NC}"
echo ""

# Check if running as root or with sudo
if [ "$EUID" -ne 0 ]; then 
    echo -e "${YELLOW}Script tidak dijalankan sebagai root. Beberapa perintah mungkin memerlukan sudo.${NC}"
fi

# Step 1: Detect OS
echo -e "${BLUE}[1/8]${NC} Mendeteksi sistem operasi..."
if [ -f /etc/os-release ]; then
    . /etc/os-release
    OS=$NAME
    echo -e "${GREEN}✓${NC} OS terdeteksi: $OS"
else
    echo -e "${RED}✗${NC} Tidak bisa mendeteksi OS"
    exit 1
fi

# Step 2: Install cloudflared
echo -e "${BLUE}[2/8]${NC} Menginstall cloudflared..."

if command -v cloudflared &> /dev/null; then
    echo -e "${GREEN}✓${NC} cloudflared sudah terinstall: $(cloudflared --version)"
else
    if [[ "$OS" == *"Ubuntu"* ]] || [[ "$OS" == *"Debian"* ]]; then
        # Download and install .deb
        wget -q https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-amd64.deb -O /tmp/cloudflared.deb
        sudo dpkg -i /tmp/cloudflared.deb || sudo apt-get install -f -y
        rm -f /tmp/cloudflared.deb
    elif [[ "$OS" == *"CentOS"* ]] || [[ "$OS" == *"Red Hat"* ]] || [[ "$OS" == *"Fedora"* ]]; then
        # Download and install .rpm
        wget -q https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-x86_64.rpm -O /tmp/cloudflared.rpm
        sudo rpm -i /tmp/cloudflared.rpm || sudo yum install -y /tmp/cloudflared.rpm
        rm -f /tmp/cloudflared.rpm
    else
        echo -e "${RED}✗${NC} OS tidak didukung untuk auto-install. Silakan install manual."
        exit 1
    fi
    echo -e "${GREEN}✓${NC} cloudflared terinstall: $(cloudflared --version)"
fi

# Step 3: Check if already logged in
echo -e "${BLUE}[3/8]${NC} Memeriksa status login Cloudflare..."
if [ -f ~/.cloudflared/cert.pem ]; then
    echo -e "${GREEN}✓${NC} Sudah login ke Cloudflare"
else
    echo -e "${YELLOW}⚠️  Belum login ke Cloudflare${NC}"
    echo ""
    echo -e "${YELLOW}Silakan jalankan perintah berikut dan ikuti instruksi:${NC}"
    echo -e "${BLUE}  cloudflared tunnel login${NC}"
    echo ""
    echo "Karena server ini tidak punya GUI browser:"
    echo "1. Jalankan 'cloudflared tunnel login' di server"
    echo "2. Copy URL yang muncul"
    echo "3. Buka URL di browser komputer Anda"
    echo "4. Login ke Cloudflare"
    echo "5. Setelah sukses, file cert.pem akan muncul di server"
    echo ""
    echo "Atau jika sudah punya cert.pem dari server lain:"
    echo -e "${BLUE}  scp cert.pem user@100.119.209.46:~/.cloudflared/${NC}"
    echo ""
    exit 1
fi

# Step 4: Create tunnel
echo -e "${BLUE}[4/8]${NC} Membuat tunnel..."
if cloudflared tunnel info "$TUNNEL_NAME" &> /dev/null; then
    echo -e "${GREEN}✓${NC} Tunnel '$TUNNEL_NAME' sudah ada"
    TUNNEL_ID=$(cloudflared tunnel list | grep "$TUNNEL_NAME" | awk '{print $1}')
else
    echo -e "${YELLOW}Membuat tunnel baru: $TUNNEL_NAME${NC}"
    cloudflared tunnel create "$TUNNEL_NAME"
    TUNNEL_ID=$(cloudflared tunnel list | grep "$TUNNEL_NAME" | awk '{print $1}')
    echo -e "${GREEN}✓${NC} Tunnel dibuat dengan ID: $TUNNEL_ID"
fi

# Step 5: Create config
echo -e "${BLUE}[5/8]${NC} Membuat konfigurasi..."

# Get home directory
HOME_DIR=$(eval echo ~$USER)
CONFIG_DIR="$HOME_DIR/.cloudflared"

mkdir -p "$CONFIG_DIR"

cat > "$CONFIG_DIR/config.yml" << EOF
# Cloudflare Tunnel Configuration - Rafly Helm
# Generated: $(date)
tunnel: $TUNNEL_ID
credentials-file: $CONFIG_DIR/$TUNNEL_ID.json

# Ingress Rules
ingress:
  # Laravel App (public)
  - hostname: $DOMAIN
    service: http://localhost:80
    originRequest:
      noTLSVerify: true
      httpHostHeader: $DOMAIN

  # n8n (comment out jika tidak ingin publik)
  # - hostname: n8n.$DOMAIN
  #   service: http://localhost:5678

  # Catch-all
  - service: http_status:404

# Logging
logfile: /var/log/cloudflared.log
loglevel: info
EOF

echo -e "${GREEN}✓${NC} Konfigurasi dibuat di $CONFIG_DIR/config.yml"

# Step 6: Route DNS
echo -e "${BLUE}[6/8]${NC} Routing DNS..."
if cloudflared tunnel route dns "$TUNNEL_NAME" "$DOMAIN" 2>/dev/null; then
    echo -e "${GREEN}✓${NC} DNS $DOMAIN → tunnel $TUNNEL_NAME"
else
    echo -e "${YELLOW}⚠️  DNS mungkin sudah di-route atau terjadi error${NC}"
fi

# Step 7: Install as service
echo -e "${BLUE}[7/8]${NC} Menginstall sebagai systemd service..."

# Check if systemd is available
if command -v systemctl &> /dev/null; then
    # Install service
    sudo cloudflared service install 2>/dev/null || true
    
    # Copy config to /etc/cloudflared
    sudo mkdir -p /etc/cloudflared
    sudo cp "$CONFIG_DIR/config.yml" /etc/cloudflared/
    sudo cp "$CONFIG_DIR"/*.json /etc/cloudflared/ 2>/dev/null || true
    
    # Reload and start
    sudo systemctl daemon-reload
    sudo systemctl enable cloudflared 2>/dev/null || true
    sudo systemctl restart cloudflared
    
    echo -e "${GREEN}✓${NC} Service diinstall dan dijalankan"
else
    echo -e "${YELLOW}⚠️  systemd tidak tersedia. Silakan jalankan manual:${NC}"
    echo -e "${BLUE}  cloudflared tunnel run $TUNNEL_NAME${NC}"
fi

# Step 8: Verify
echo -e "${BLUE}[8/8]${NC} Verifikasi..."
sleep 3

if systemctl is-active --quiet cloudflared 2>/dev/null; then
    echo -e "${GREEN}✓${NC} Service cloudflared aktif"
else
    echo -e "${YELLOW}⚠️  Service tidak aktif, cek log:${NC}"
    echo -e "${BLUE}  sudo journalctl -u cloudflared -n 20${NC}"
fi

echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}  Setup Selesai!                        ${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo -e "Tunnel ID: ${BLUE}$TUNNEL_ID${NC}"
echo -e "Domain:    ${BLUE}https://$DOMAIN${NC}"
echo ""
echo -e "Perintah berguna:"
echo -e "  ${BLUE}sudo systemctl status cloudflared${NC}  - Cek status"
echo -e "  ${BLUE}sudo systemctl restart cloudflared${NC} - Restart tunnel"
echo -e "  ${BLUE}sudo journalctl -u cloudflared -f${NC}  - Lihat log realtime"
echo -e "  ${BLUE}cloudflared tunnel info $TUNNEL_NAME${NC} - Info tunnel"
echo ""
echo -e "${YELLOW}Tunggu 1-2 menit untuk DNS propagation...${NC}"
echo -e "Kemudian test akses: ${GREEN}https://$DOMAIN${NC}"
echo ""
