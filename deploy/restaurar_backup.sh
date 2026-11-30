#!/usr/bin/env bash
# Restaura um backup:   foodhub-restaurar /var/backups/foodhub/foodhub_AAAAMMDD_HHMMSS.sql.gz[.enc]
# CUIDADO: substitui o banco atual. Teste a restauração de vez em quando (backup nunca testado não vale nada).
set -euo pipefail
ARQ="${1:?Informe o arquivo de backup}"
[ -f /etc/foodhub-backup.conf ] && . /etc/foodhub-backup.conf
DB_NAME="${DB_NAME:-foodhub}"
read -r -p "Isto APAGA o banco '$DB_NAME' e restaura '$ARQ'. Digite SIM para continuar: " ok
[ "$ok" = "SIM" ] || { echo "Cancelado."; exit 1; }
TMP=$(mktemp); trap 'rm -f "$TMP"' EXIT
if [[ "$ARQ" == *.enc ]]; then
    openssl enc -d -aes-256-cbc -pbkdf2 -pass env:SENHA_BACKUP -in "$ARQ" | gunzip > "$TMP"
else
    gunzip -c "$ARQ" > "$TMP"
fi
mysql -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql "$DB_NAME" < "$TMP"
echo "Restaurado."
