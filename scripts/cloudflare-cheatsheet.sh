#!/bin/bash
# =============================================================================
# Cloudflare Tunnel Cheatsheet - Commands Reference
# Copy-paste perintah yang Anda butuhkan
# =============================================================================

# --- STATUS & INFO ---
cloudflared --version                    # Cek versi
cloudflared tunnel list                  # List semua tunnel
cloudflared tunnel info raflyhelm        # Info tunnel raflyhelm
cloudflared tunnel info <UUID>           # Info by UUID

# --- SERVICE CONTROL ---
sudo systemctl status cloudflared        # Cek status service
sudo systemctl start cloudflared         # Start tunnel
sudo systemctl stop cloudflared          # Stop tunnel
sudo systemctl restart cloudflared       # Restart tunnel
sudo systemctl enable cloudflared        # Enable auto-start
sudo systemctl disable cloudflared       # Disable auto-start

# --- LOGS ---
sudo journalctl -u cloudflared -f        # Log realtime (tail -f)
sudo journalctl -u cloudflared -n 50     # 50 baris terakhir
sudo journalctl -u cloudflared --since "10 minutes ago"
sudo tail -f /var/log/cloudflared.log    # Log file langsung

# --- DNS ROUTING ---
cloudflared tunnel route dns raflyhelm raflyhelm.rafuri.com      # Route domain
cloudflared tunnel route dns raflyhelm n8n.raflyhelm.rafuri.com  # Route subdomain
cloudflared tunnel route dns list                                # List DNS routes

# --- DELETE / CLEANUP ---
cloudflared tunnel delete raflyhelm      # Hapus tunnel
cloudflared tunnel cleanup raflyhelm     # Cleanup tunnel

# --- RUN MANUAL (tanpa systemd) ---
cloudflared tunnel run raflyhelm         # Run foreground
cloudflared tunnel run <UUID>            # Run by UUID
cloudflared tunnel --config ~/.cloudflared/config.yml run raflyhelm

# --- UPDATE CLOUDFLARED ---
# Debian/Ubuntu:
wget -q https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-amd64.deb
sudo dpkg -i cloudflared-linux-amd64.deb

# CentOS/RHEL/Fedora:
wget -q https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-x86_64.rpm
sudo rpm -Uvh cloudflared-linux-x86_64.rpm

# --- FILE LOKASI ---
# Config:      ~/.cloudflared/config.yml   atau   /etc/cloudflared/config.yml
# Credentials: ~/.cloudflared/<UUID>.json  atau   /etc/cloudflared/<UUID>.json
# Cert:        ~/.cloudflared/cert.pem
# Logs:        /var/log/cloudflared.log
# Systemd:     /etc/systemd/system/cloudflared.service
