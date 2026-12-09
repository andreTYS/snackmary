#!/usr/bin/env bash
# Snack Mary - restaurar una copia (para mudarse de VPS o recuperar datos).
#
# Uso (en el VPS NUEVO, con el sistema ya levantado con docker compose up -d):
#   ./scripts/restaurar.sh respaldos/bd_2026-12-09_0320.sql.gz [respaldos/fotos_2026-12-09_0320.tar.gz]
#
# ¡Reemplaza TODOS los datos actuales de la base por los de la copia!
set -euo pipefail
cd "$(dirname "$0")/.."
set -a; . ./.env; set +a
PREFIJO="${PREFIJO:-snackmary}"
BD="${1:?Indica el archivo bd_*.sql.gz}"
FOTOS="${2:-}"

read -r -p "Se reemplazarán los datos de '$DB_NAME' en ${PREFIJO}-db. Escribe SI para continuar: " ok
[ "$ok" = "SI" ] || { echo "Cancelado"; exit 1; }

docker exec -i "${PREFIJO}-db" mariadb -uroot -p"$DB_ROOT_PASS" \
  -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8 COLLATE utf8_spanish_ci; GRANT ALL ON \`$DB_NAME\`.* TO '$DB_USER'@'%';"
gunzip -c "$BD" | docker exec -i "${PREFIJO}-db" mariadb -uroot -p"$DB_ROOT_PASS" "$DB_NAME"

# Por si la copia es de una versión anterior: las migraciones se pueden repetir sin problema
for m in database/migracion_v*.sql; do
  docker exec -i "${PREFIJO}-db" mariadb -uroot -p"$DB_ROOT_PASS" "$DB_NAME" < "$m"
done

if [ -n "$FOTOS" ]; then
  docker run --rm -v "${PREFIJO}_uploads:/datos" -v "$(realpath "$(dirname "$FOTOS")"):/origen:ro" alpine \
    sh -c "tar xzf /origen/$(basename "$FOTOS") -C /datos && chown -R 33:33 /datos"
fi
echo "Listo. Revisa el sistema en el navegador."
