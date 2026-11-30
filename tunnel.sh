#!/bin/bash
set -e

# 1. Cek apakah lisensi aplikasi sudah aktif
if [ ! -f "/var/www/html/core/.dna_license.key" ]; then
  echo "❌ GAGAL: Aplikasi belum diaktivasi! Silakan aktifkan lisensi perangkat Anda terlebih dahulu."
  exit 1
fi

echo "=== MEMASANG LINK TUNNEL PUBLIK (CLOUDFLARED) ==="
if ! command -v cloudflared >/dev/null 2>&1; then
  ARCH=$(dpkg --print-architecture)
  curl -fsSL "https://github.com{ARCH}.deb" -o /tmp/cloudflared.deb
  dpkg -i /tmp/cloudflared.deb && rm -f /tmp/cloudflared.deb
fi

echo ""
echo "Pilih jenis Tunnel:"
echo "1) Link Cepat Gratis (Otomatis tanpa akun Cloudflare, cocok untuk tes/akses cepat)"
echo "2) Subdomain Tunnel Permanen (Sewa dari Pengembang WA 0895-6307-20504 / Domain Sendiri)"
read -p "Masukkan pilihan [1/2]: " PIL

if [ "$PIL" = "2" ]; then
  read -p "Tempel Token Cloudflare Tunnel Anda: " CF_TOK
  cloudflared service uninstall 2>/dev/null || true
  cloudflared service install "$CF_TOK"
  echo "✅ Tunnel Permanen aktif! Buka aplikasi melalui domain Cloudflare Anda."
else
  cat << 'SVC' > /etc/systemd/system/dna-tunnel.service
[Unit]
Description=DNA Billing Quick Tunnel
After=network.target

[Service]
Type=simple
ExecStart=/usr/bin/cloudflared tunnel --url http://127.0.0.1:80
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
SVC
  systemctl daemon-reload && systemctl enable --now dna-tunnel.service
  sleep 4
  URL=$(journalctl -u dna-tunnel.service -n 30 --no-pager | grep -o 'https://[-a-z0-9]*\.trycloudflare\.com' | tail -n 1)
  echo "✅ Link Tunnel Publik Anda: ${URL}"
fi
