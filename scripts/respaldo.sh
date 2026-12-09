#!/usr/bin/env bash
# Snack Mary - copia de seguridad de la base de datos y de las fotos.
#
# Uso (en el VPS, dentro de la carpeta del sistema):
#   ./scripts/respaldo.sh                 -> guarda en ./respaldos
#   RESPALDOS=/ruta ./scripts/respaldo.sh -> guarda en otra carpeta
#
# Programarlo todos los días a las 3:20 a. m.:
#   (crontab -l 2>/dev/null; echo '20 3 * * * cd /opt/snackmary && ./scripts/respaldo.sh >> respaldos/respaldo.log 2>&1') | crontab -
#
# Copia fuera del VPS (recomendado): si existe el remoto de rclone en RCLONE_DESTINO
# (ej. "gdrive:snackmary"), se sube ahí también.
set -euo pipefail
cd "$(dirname "$0")/.."
set -a; . ./.env; set +a

PREFIJO="${PREFIJO:-snackmary}"
DESTINO="${RESPALDOS:-./respaldos}"
DIAS="${DIAS_RESPALDO:-14}"
FECHA="$(date +%F_%H%M)"
mkdir -p "$DESTINO"

# Base de datos (consistente sin detener el sistema)
docker exec "${PREFIJO}-db" mariadb-dump -uroot -p"$DB_ROOT_PASS" --single-transaction --routines "$DB_NAME" \
  | gzip > "$DESTINO/bd_${FECHA}.sql.gz"

# Fotos de productos
docker run --rm -v "${PREFIJO}_uploads:/datos:ro" -v "$(realpath "$DESTINO"):/destino" alpine \
  tar czf "/destino/fotos_${FECHA}.tar.gz" -C /datos .

# Borrar copias antiguas
find "$DESTINO" -name 'bd_*.sql.gz' -mtime +"$DIAS" -delete
find "$DESTINO" -name 'fotos_*.tar.gz' -mtime +"$DIAS" -delete

if [ -n "${RCLONE_DESTINO:-}" ] && command -v rclone >/dev/null; then
  rclone copy "$DESTINO" "$RCLONE_DESTINO" --include 'bd_*' --include 'fotos_*' --max-age 2d
fi
echo "$(date '+%F %T') OK: $DESTINO/bd_${FECHA}.sql.gz y fotos_${FECHA}.tar.gz"
