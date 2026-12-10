#!/usr/bin/env bash
# Copia de seguridad de la base de datos y de las imágenes subidas.
# Uso:  bash backup.sh
# Se guardan en ./backups y se borran las de más de 14 días.
set -euo pipefail

cd "$(dirname "$0")"

BACKUP_DIR="backups"
KEEP_DAYS=14
STAMP="$(date +%F_%H%M)"

# Lee un valor del .env sin ejecutarlo
env_value() {
    grep -E "^$1=" .env | head -n1 | cut -d= -f2- | tr -d '"'
}

DB_USER="$(env_value DB_USERNAME)"
DB_NAME="$(env_value DB_DATABASE)"

mkdir -p "$BACKUP_DIR"

# Que Git ignore la carpeta de copias
[ -f "$BACKUP_DIR/.gitignore" ] || printf '*\n' > "$BACKUP_DIR/.gitignore"

echo "[$(date '+%F %T')] Copia de la base de datos..."
docker compose exec -T db pg_dump -U "$DB_USER" -d "$DB_NAME" --no-owner | gzip > "$BACKUP_DIR/db-$STAMP.sql.gz"

echo "[$(date '+%F %T')] Copia de las imágenes subidas..."
docker run --rm \
    -v carnes4you_storage_public:/data:ro \
    -v "$(pwd)/$BACKUP_DIR":/backup \
    alpine tar czf "/backup/storage-$STAMP.tar.gz" -C /data .

find "$BACKUP_DIR" -type f \( -name 'db-*.sql.gz' -o -name 'storage-*.tar.gz' \) -mtime +"$KEEP_DAYS" -delete

echo "[$(date '+%F %T')] Hecho."