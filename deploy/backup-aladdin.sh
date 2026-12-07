#!/usr/bin/env bash
# Backup diário do PDV Aladdin: banco + arquivos enviados + .env.
# Instalado em /usr/local/bin/backup-aladdin.sh, roda como root via /etc/cron.d/backup-aladdin.
# Como root, o MariaDB autentica pelo socket: nenhuma senha fica neste arquivo.
set -euo pipefail

APP=/var/www/aladdin
DEST=/var/backups/aladdin
DIAS=14
REMOTO="${REMOTO:-gdrive:backups-aladdin}"   # remoto do rclone; vazio desliga a cópia externa
DATA=$(date +%F_%H%M)

install -d -m 700 "$DEST"

mysqldump --single-transaction --quick --routines --triggers aladdin \
  | gzip > "$DEST/aladdin-db-$DATA.sql.gz.tmp"
mv "$DEST/aladdin-db-$DATA.sql.gz.tmp" "$DEST/aladdin-db-$DATA.sql.gz"

tar -czf "$DEST/aladdin-arquivos-$DATA.tar.gz" -C "$APP" .env storage/app modules 2>/dev/null || true

find "$DEST" -name 'aladdin-*' -mtime +$DIAS -delete

# Confere se o dump não veio vazio/truncado
gzip -t "$DEST/aladdin-db-$DATA.sql.gz"
zcat "$DEST/aladdin-db-$DATA.sql.gz" | tail -1 | grep -q 'Dump completed' \
  || { echo "$(date) ERRO: dump incompleto"; exit 1; }

if [ -n "$REMOTO" ] && rclone listremotes 2>/dev/null | grep -q "^${REMOTO%%:*}:"; then
  rclone copy "$DEST" "$REMOTO" --max-age 48h
  echo "$(date) OK: backup $DATA (cópia em $REMOTO)"
else
  echo "$(date) AVISO: backup $DATA só local — rclone '${REMOTO%%:*}' não configurado"
fi
