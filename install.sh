#!/bin/bash
set -e
echo "=== MEMULAI INSTALASI D.N.A_BILLING ==="
apt update && apt install -y nginx mariadb-server php-fpm php-mysql php-curl php-gd php-mbstring php-xml git curl
if ! command -v node >/dev/null 2>&1; then
  curl -fsSL https://nodesource.com | bash - && apt install -y nodejs
fi

mkdir -p /var/www/html/uploads && chown -R www-data:www-data /var/www/html

mysql -e "CREATE DATABASE IF NOT EXISTS dna_billing; CREATE USER IF NOT EXISTS 'dna_admin'@'localhost' IDENTIFIED BY 'DnaBilling2026'; GRANT ALL PRIVILEGES ON dna_billing.* TO 'dna_admin'@'localhost'; FLUSH PRIVILEGES;"
mysql -u dna_admin -pDnaBilling2026 dna_billing < /var/www/html/struktur_kosong.sql

PHP_SOCK=$(ls /run/php/php*-fpm.sock | head -n 1)
cat << NGINX > /etc/nginx/sites-available/default
server {
    listen 80 default_server;
    root /var/www/html;
    index index.php index.html;
    client_max_body_size 20M;
    location / { try_files \$uri \$uri/ /index.php?\$args; }
    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:${PHP_SOCK};
    }
}
NGINX
nginx -t && systemctl restart nginx php*-fpm

mkdir -p /opt/dna-wa-gateway/auth_session
cp /var/www/html/wa-gateway-backup/server.js /var/www/html/wa-gateway-backup/package.json /opt/dna-wa-gateway/
cd /opt/dna-wa-gateway && npm install @whiskeysockets/baileys@6.7.16 express qrcode pino --save --silent

cat << 'SVC' > /etc/systemd/system/dna-wa.service
[Unit]
Description=DNA Billing WhatsApp Gateway
After=network.target
[Service]
Type=simple
WorkingDirectory=/opt/dna-wa-gateway
ExecStart=/usr/bin/node /opt/dna-wa-gateway/server.js
Restart=always
RestartSec=3
[Install]
WantedBy=multi-user.target
SVC

systemctl daemon-reload && systemctl enable --now dna-wa.service
timedatectl set-timezone Asia/Jakarta && timedatectl set-ntp true
(crontab -l 2>/dev/null | grep -v "cron_tagihan_wa.php"; echo "0 0 * * * /usr/bin/php /var/www/html/cron_tagihan_wa.php >/dev/null 2>&1"; echo "0 8 * * * /usr/bin/php /var/www/html/cron_tagihan_wa.php >/dev/null 2>&1"; echo "* * * * * /usr/bin/php /var/www/html/cron_wa_jadwal.php >/dev/null 2>&1") | crontab -

echo "=== INSTALASI SELESAI! Buka http://$(hostname -I | awk '{print $1}') di browser ==="
