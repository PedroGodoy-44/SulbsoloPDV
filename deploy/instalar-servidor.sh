#!/usr/bin/env bash
# Instala o PDV da Pizzaria Aladdin numa VM Ubuntu 24.04 (Oracle ARM ou VPS).
# Rodar NA VM, como root:   sudo bash instalar-servidor.sh [dominio]
#
# Sem domínio: sobe em http://IP (bom para testar). Com domínio já apontando
# para o IP da VM: configura HTTPS com certbot.
# Pode ser rodado de novo: cada passo pula o que já está feito.
set -euo pipefail

DOMINIO="${1:-}"
REPO="${REPO:-git@github.com:PedroGodoy-44/SulbsoloPDV.git}"
BRANCH="${BRANCH:-pizzaria-aladdin}"
APP=/var/www/aladdin
DB=aladdin
PHPV=8.3
NODEV=24
# 0 = usa o public/build que já vem no repositório (recomendado em VPS de 2 GB:
# o build do Vite chega a ~1,4 GB de RAM). 1 = compila o front na VM.
BUILD_FRONT="${BUILD_FRONT:-0}"

[ "$(id -u)" = 0 ] || { echo "Rode com sudo."; exit 1; }
www() { sudo -u www-data -H "$@"; }
passo() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }

passo "Pacotes do sistema"
export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=a
APT_OPTS=(-o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold)
apt-get update -q
apt-get upgrade -yq "${APT_OPTS[@]}"
apt-get install -yq "${APT_OPTS[@]}" nginx mariadb-server git unzip curl cron rclone \
  php$PHPV-fpm php$PHPV-cli php$PHPV-mysql php$PHPV-mbstring php$PHPV-xml \
  php$PHPV-curl php$PHPV-zip php$PHPV-gd php$PHPV-bcmath php$PHPV-intl \
  ufw

if ! command -v composer >/dev/null; then
  passo "Composer"
  curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
fi

if [ "$BUILD_FRONT" = 1 ] && ! node -v 2>/dev/null | grep -q "^v$NODEV\."; then
  passo "Node $NODEV (o package.json exige $NODEV.x)"
  curl -fsSL https://deb.nodesource.com/setup_$NODEV.x | bash -
  apt-get install -yq nodejs
fi

if [ "$(swapon --show --noheadings | wc -l)" = 0 ]; then
  passo "Swap de 2 GB (segurança contra falta de memória)"
  fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
  grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
  sysctl -q vm.swappiness=10; echo 'vm.swappiness=10' > /etc/sysctl.d/90-aladdin.conf
fi

passo "Ajuste de memória (MariaDB e PHP-FPM para 2 GB)"
cat > /etc/mysql/mariadb.conf.d/60-aladdin.cnf <<'CNF'
[mysqld]
innodb_buffer_pool_size = 256M
innodb_log_file_size    = 64M
max_connections         = 40
performance_schema      = OFF
CNF
systemctl restart mariadb
POOL=/etc/php/$PHPV/fpm/pool.d/www.conf
sed -i -e 's/^pm = .*/pm = ondemand/' -e 's/^pm.max_children = .*/pm.max_children = 6/' \
  -e 's/^;\?pm.process_idle_timeout = .*/pm.process_idle_timeout = 30s/' \
  -e 's/^;\?pm.max_requests = .*/pm.max_requests = 500/' "$POOL"
cat > /etc/php/$PHPV/mods-available/aladdin-opcache.ini <<'INI'
opcache.memory_consumption=128
opcache.max_accelerated_files=20000
opcache.revalidate_freq=10
INI
phpenmod -v $PHPV aladdin-opcache

passo "Firewall (ufw: só 22, 80 e 443)"
# Na Oracle também é preciso liberar 80/443 na Security List da VCN no painel.
ufw default deny incoming >/dev/null
ufw default allow outgoing >/dev/null
ufw allow 22/tcp >/dev/null
ufw allow 80/tcp >/dev/null
ufw allow 443/tcp >/dev/null
ufw --force enable

passo "Banco de dados"
SENHA_DB_ARQ=/root/.aladdin-db-senha
if [ ! -f "$SENHA_DB_ARQ" ]; then
  (umask 077; openssl rand -base64 24 | tr -d '/+=' > "$SENHA_DB_ARQ")
fi
SENHA_DB=$(cat "$SENHA_DB_ARQ")
mysql <<SQL
CREATE DATABASE IF NOT EXISTS $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB'@'localhost' IDENTIFIED BY '$SENHA_DB';
ALTER USER '$DB'@'localhost' IDENTIFIED BY '$SENHA_DB';
GRANT ALL ON $DB.* TO '$DB'@'localhost';
FLUSH PRIVILEGES;
SQL

passo "Chave de deploy (leitura do repositório privado)"
install -d -o www-data -g www-data -m 700 /var/www/.ssh
if [ ! -f /var/www/.ssh/id_ed25519 ]; then
  www ssh-keygen -t ed25519 -N '' -C "aladdin-vm-deploy" -f /var/www/.ssh/id_ed25519 -q
fi
www sh -c 'ssh-keyscan -t ed25519 github.com > ~/.ssh/known_hosts 2>/dev/null'
if ! www git ls-remote "$REPO" >/dev/null 2>&1; then
  echo
  echo "Adicione esta chave como Deploy Key (somente leitura) no GitHub:"
  echo "  https://github.com/PedroGodoy-44/SulbsoloPDV/settings/keys/new"
  echo
  cat /var/www/.ssh/id_ed25519.pub
  echo
  read -rp "Depois de adicionar, aperte Enter para continuar... "
  www git ls-remote "$REPO" >/dev/null
fi

passo "Código ($BRANCH)"
chown www-data:www-data /var/www
if [ ! -d "$APP/.git" ]; then
  www git clone -b "$BRANCH" "$REPO" "$APP"
fi
cd "$APP"

if [ ! -f .env ]; then
  passo "Arquivo .env de produção"
  www cp .env.example .env
  URL="http://$(curl -s -4 ifconfig.me || hostname -I | awk '{print $1}')"
  [ -n "$DOMINIO" ] && URL="https://$DOMINIO"
  www sed -i \
    -e "s|^APP_NAME=.*|APP_NAME=\"Pizzaria Aladdin\"|" \
    -e "s|^APP_ENV=.*|APP_ENV=production|" \
    -e "s|^APP_DEBUG=.*|APP_DEBUG=false|" \
    -e "s|^APP_URL=.*|APP_URL=$URL|" \
    -e "s|^DB_DATABASE=.*|DB_DATABASE=$DB|" \
    -e "s|^DB_USERNAME=.*|DB_USERNAME=$DB|" \
    -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$SENHA_DB|" \
    -e "s|^QUEUE_CONNECTION=.*|QUEUE_CONNECTION=database|" \
    -e "s|^SESSION_DOMAIN=.*|SESSION_DOMAIN=${DOMINIO:-null}|" \
    -e "s|^LOG_CHANNEL=.*|LOG_CHANNEL=daily|" \
    .env
  chmod 640 .env
fi

passo "Dependências e build"
www composer install --no-dev --optimize-autoloader --no-interaction
if [ "$BUILD_FRONT" = 1 ]; then
  www npm ci --no-audit --no-fund
  www npm run build
fi
grep -q '^APP_KEY=base64' .env || www php artisan key:generate --force
www php artisan storage:link 2>/dev/null || true

passo "nginx"
sed -e "s|__DOMINIO__|${DOMINIO:-_}|g" -e "s|__APP__|$APP|g" -e "s|__PHPV__|$PHPV|g" \
  "$APP/deploy/nginx-aladdin.conf" > /etc/nginx/sites-available/aladdin
ln -sf /etc/nginx/sites-available/aladdin /etc/nginx/sites-enabled/aladdin
rm -f /etc/nginx/sites-enabled/default
sed -i 's/^upload_max_filesize.*/upload_max_filesize = 20M/; s/^post_max_size.*/post_max_size = 25M/' /etc/php/$PHPV/fpm/php.ini
nginx -t
systemctl reload nginx php$PHPV-fpm

passo "Fila (worker) e agendador (cron)"
sed "s|__APP__|$APP|g" "$APP/deploy/aladdin-fila.service" > /etc/systemd/system/aladdin-fila.service
systemctl daemon-reload
systemctl enable --now aladdin-fila
echo "* * * * * www-data cd $APP && php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/aladdin

passo "Backup diário (03:00)"
install -m 750 "$APP/deploy/backup-aladdin.sh" /usr/local/bin/backup-aladdin.sh
echo "0 3 * * * root /usr/local/bin/backup-aladdin.sh >> /var/log/backup-aladdin.log 2>&1" > /etc/cron.d/backup-aladdin

if [ -n "$DOMINIO" ]; then
  passo "HTTPS ($DOMINIO)"
  apt-get install -yq certbot python3-certbot-nginx
  certbot --nginx -d "$DOMINIO" --non-interactive --agree-tos --register-unsafely-without-email --redirect
  grep -q '^SESSION_SECURE_COOKIE' .env || echo "SESSION_SECURE_COOKIE=true" >> .env
fi

passo "Pronto"
grep '^APP_URL' .env
cat <<EOF

Próximos passos:
  1. Abra a URL acima e conclua o instalador web do NexoPOS
     (banco: $DB / usuário: $DB / senha em $SENHA_DB_ARQ).
  2. Depois do instalador:  cd $APP && sudo -u www-data php artisan config:cache
  3. Backup fora da VM:     sudo rclone config   (crie um remoto chamado "gdrive")
  4. Teste o backup:        sudo backup-aladdin.sh && sudo bash $APP/deploy/testar-restauracao.sh
EOF
