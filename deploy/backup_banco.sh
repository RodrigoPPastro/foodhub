#!/usr/bin/env bash
# Backup diário do banco FOOD HUB: dump compactado e criptografado, guardado 14 dias no servidor
# e COPIADO PARA FORA (rclone) — backup que fica só no mesmo servidor não é backup.
# Instalado como /usr/local/bin/foodhub-backup e agendado todo dia às 03:17 (cron).
#
# Configuração (arquivo /etc/foodhub-backup.conf, só root lê):
#   RCLONE_REMOTE="b2:meu-bucket/foodhub"     # destino externo (rclone config). Vazio = só local (NÃO recomendado)
#   SENHA_BACKUP="uma frase longa e secreta"  # criptografa o arquivo (guarde-a em lugar seguro!)
set -euo pipefail
[ -f /etc/foodhub-backup.conf ] && . /etc/foodhub-backup.conf
DB_NAME="${DB_NAME:-foodhub}"
DIR=/var/backups/foodhub
mkdir -p "$DIR"; chmod 700 "$DIR"
ARQ="$DIR/foodhub_$(date +%Y%m%d_%H%M%S).sql.gz"

mysqldump --single-transaction --routines --triggers "$DB_NAME" | gzip -9 > "$ARQ"
[ -s "$ARQ" ] || { echo "ERRO: backup vazio"; rm -f "$ARQ"; exit 1; }

if [ -n "${SENHA_BACKUP:-}" ]; then
    openssl enc -aes-256-cbc -pbkdf2 -salt -pass env:SENHA_BACKUP -in "$ARQ" -out "$ARQ.enc"
    rm -f "$ARQ"; ARQ="$ARQ.enc"
fi
echo "$(date '+%F %T') backup ok: $ARQ ($(du -h "$ARQ" | cut -f1))"

if [ -n "${RCLONE_REMOTE:-}" ]; then
    rclone copy "$ARQ" "$RCLONE_REMOTE" && echo "enviado para $RCLONE_REMOTE"
    # mantém 30 dias lá fora
    rclone delete "$RCLONE_REMOTE" --min-age 30d || true
else
    echo "AVISO: RCLONE_REMOTE vazio — backup só neste servidor. Configure o envio externo!"
fi
find "$DIR" -type f -mtime +14 -delete
