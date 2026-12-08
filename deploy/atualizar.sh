#!/usr/bin/env bash
# Atualiza o PDV na VM com o que está no GitHub (branch pizzaria-aladdin).
#   sudo bash /var/www/aladdin/deploy/atualizar.sh
# Faz backup antes, por segurança.
set -euo pipefail

APP=/var/www/aladdin
cd "$APP"
www() { sudo -u www-data -H "$@"; }

/usr/local/bin/backup-aladdin.sh

www php artisan down --retry=30 || true
trap 'www php artisan up' EXIT

# public/build é versionado: por padrão usa o que veio do repositório (não compila na VM).
# BUILD_FRONT=1 compila aqui — precisa de Node 24 e ~1,4 GB de RAM livre.
www git checkout -- public/build
www git pull --ff-only

www composer install --no-dev --optimize-autoloader --no-interaction
if [ "${BUILD_FRONT:-0}" = 1 ]; then
  www npm ci --no-audit --no-fund
  www npm run build
fi
www php artisan migrate --force
www php artisan optimize:clear
www php artisan config:cache
www php artisan route:cache || true   # NexoPOS tem rotas com closure em alguns módulos
www php artisan view:cache

systemctl restart aladdin-fila
systemctl reload php8.3-fpm
echo "Atualizado para $(www git log -1 --format='%h %s')"
