#!/usr/bin/env bash
# FOOD HUB — instala o servidor (Ubuntu 22.04/24.04, ex.: Oracle Cloud Always Free).
# Rode UMA vez, como root, no servidor novo:
#   sudo bash instalar_servidor.sh seudominio.com.br seu@email.com
# Sem domínio ainda? Use:  sudo bash instalar_servidor.sh _ seu@email.com   (fica só em HTTP, pelo IP)
set -euo pipefail

DOMINIO="${1:-_}"
EMAIL="${2:-}"
APP_DIR=/var/www/foodhub-app          # código (clone do GitHub)
WEB_ROOT=/var/www/html                # raiz do site: só contém o link /foodhub -> app
REPO="${REPO:-https://github.com/RodrigoPPastro/foodhub.git}"

[ "$(id -u)" -eq 0 ] || { echo "Rode como root (sudo)."; exit 1; }

echo "== 1/7 Pacotes =="
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y nginx mariadb-server git ufw unzip curl rclone \
    php-fpm php-mysql php-mbstring php-xml php-gd php-curl php-intl php-zip certbot python3-certbot-nginx fail2ban
PHP_SOCK=$(ls /run/php/php*-fpm.sock | head -1)

echo "== 2/7 Banco (somente local, com usuário próprio) =="
DB_NAME=foodhub; DB_USER=foodhub
DB_PASS=$(tr -dc 'A-Za-z0-9' </dev/urandom | head -c 28)
mysql -e "CREATE DATABASE IF NOT EXISTS $DB_NAME CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';"
mysql -e "ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';"
mysql -e "GRANT ALL PRIVILEGES ON $DB_NAME.* TO '$DB_USER'@'localhost'; FLUSH PRIVILEGES;"
sed -i 's/^bind-address.*/bind-address = 127.0.0.1/' /etc/mysql/mariadb.conf.d/50-server.cnf || true
systemctl restart mariadb

echo "== 3/7 Código =="
if [ -d "$APP_DIR/.git" ]; then git -C "$APP_DIR" pull --ff-only; else git clone "$REPO" "$APP_DIR"; fi
cat > "$APP_DIR/config/database.local.php" <<PHP
<?php
return ['host' => '127.0.0.1', 'dbname' => '$DB_NAME', 'user' => '$DB_USER', 'pass' => '$DB_PASS'];
PHP
chmod 640 "$APP_DIR/config/database.local.php"
mkdir -p "$APP_DIR/public/uploads/produtos"
chown -R www-data:www-data "$APP_DIR/public/uploads"
chown root:www-data "$APP_DIR/config/database.local.php"

echo "== 4/7 Estrutura do banco =="
if [ "$(mysql -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME'")" = "0" ]; then
    mysql < <(sed "s/CREATE DATABASE IF NOT EXISTS foodhub /CREATE DATABASE IF NOT EXISTS $DB_NAME /" "$APP_DIR/database/foodhub_completo.sql")
    echo "Banco criado."
else
    echo "Banco já tem tabelas — não mexi. (Para atualizar, use as migracao_*.sql.)"
fi

echo "== 5/7 Nginx + PHP =="
mkdir -p "$WEB_ROOT"
ln -sfn "$APP_DIR" "$WEB_ROOT/foodhub"
sed -e "s#__DOMINIO__#$DOMINIO#g" -e "s#__PHP_SOCK__#$PHP_SOCK#g" "$APP_DIR/deploy/nginx-foodhub.conf" > /etc/nginx/sites-available/foodhub
ln -sf /etc/nginx/sites-available/foodhub /etc/nginx/sites-enabled/foodhub
rm -f /etc/nginx/sites-enabled/default
PHPINI=$(ls /etc/php/*/fpm/php.ini | head -1)
sed -i 's/^expose_php.*/expose_php = Off/; s/^;*session.cookie_httponly.*/session.cookie_httponly = 1/; s/^;*session.use_strict_mode.*/session.use_strict_mode = 1/; s/^display_errors.*/display_errors = Off/; s/^;*upload_max_filesize.*/upload_max_filesize = 4M/; s/^;*post_max_size.*/post_max_size = 8M/' "$PHPINI"
nginx -t
systemctl restart "$(basename "$PHP_SOCK" .sock)" nginx

echo "== 6/7 Firewall e proteção contra tentativas de senha =="
ufw allow 22/tcp
ufw allow 80/tcp; ufw allow 443/tcp
ufw --force enable
systemctl enable --now fail2ban
# Oracle Cloud tem um firewall extra: libere 80 e 443 também na "Security List" da sua VCN (veja deploy/README_DEPLOY.md).
iptables -I INPUT -p tcp --dport 80 -j ACCEPT || true
iptables -I INPUT -p tcp --dport 443 -j ACCEPT || true

echo "== 7/7 Backup diário =="
install -m 750 "$APP_DIR/deploy/backup_banco.sh" /usr/local/bin/foodhub-backup
install -m 750 "$APP_DIR/deploy/restaurar_backup.sh" /usr/local/bin/foodhub-restaurar
mkdir -p /var/backups/foodhub && chmod 700 /var/backups/foodhub
echo "17 3 * * * root /usr/local/bin/foodhub-backup >> /var/log/foodhub-backup.log 2>&1" > /etc/cron.d/foodhub-backup

if [ "$DOMINIO" != "_" ] && [ -n "$EMAIL" ]; then
    certbot --nginx -d "$DOMINIO" --non-interactive --agree-tos -m "$EMAIL" --redirect || echo "HTTPS não emitido (confira se o DNS do domínio já aponta para este servidor) — rode depois: certbot --nginx -d $DOMINIO"
fi

echo
echo "PRONTO. Próximos passos:"
echo "  1) php $APP_DIR/database/seed_central.php voce@email.com \"Seu Nome\"   (cria o administrador da Central)"
echo "  2) Abra http://$([ "$DOMINIO" = "_" ] && curl -s ifconfig.me || echo "$DOMINIO")/foodhub/public/central/login.php"
echo "  3) Configure o backup FORA do servidor: rclone config  (veja deploy/README_DEPLOY.md)"
echo "  4) TROQUE a senha do 'master' da empresa demo antes de mostrar para alguém."
