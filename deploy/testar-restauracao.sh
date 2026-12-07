#!/usr/bin/env bash
# Restaura o backup mais recente num banco TEMPORÁRIO (aladdin_teste_restauracao),
# confere se tem dados e apaga. Não toca no banco de produção.
#   sudo bash testar-restauracao.sh [arquivo.sql.gz]
set -euo pipefail

ARQ="${1:-$(ls -t /var/backups/aladdin/aladdin-db-*.sql.gz | head -1)}"
TMP=aladdin_teste_restauracao
echo "Restaurando $ARQ em $TMP..."

mysql -e "DROP DATABASE IF EXISTS $TMP; CREATE DATABASE $TMP;"
trap 'mysql -e "DROP DATABASE IF EXISTS '$TMP';"' EXIT
zcat "$ARQ" | mysql "$TMP"

TABELAS=$(mysql -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$TMP'")
echo "Tabelas restauradas: $TABELAS"
for t in nexopos_orders nexopos_products nexopos_users; do
  n=$(mysql -N -e "SELECT COUNT(*) FROM $TMP.$t" 2>/dev/null || echo "—")
  printf '  %-20s %s\n' "$t" "$n"
done
[ "$TABELAS" -gt 0 ] && echo "OK: backup restaurável." || { echo "FALHOU: nenhuma tabela."; exit 1; }
