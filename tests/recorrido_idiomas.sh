#!/usr/bin/env bash
# Recorre las pantallas de TuSalón en otro idioma y anota los textos que quedaron SIN traducir.
#   IDIOMA=en FALTANTES=/tmp/faltan_en.txt bash tests/recorrido_idiomas.sh
# Levanta una base PostgreSQL de prueba (usuario tusalon, clave prueba, con permiso para crear bases) y el servidor de PHP con un salón de
# ejemplo con todos los módulos (tests/demo_web.php). Al terminar borra la base.
set -u
cd "$(dirname "$0")/.."
IDIOMA="${IDIOMA:-en}"; FALTANTES="${FALTANTES:-/tmp/faltan_${IDIOMA}.txt}"; PUERTO="${PUERTO:-18391}"
export PGPASSWORD="${PGPASSWORD:-prueba}" PGTZ=America/Guayaquil
DB="tusalon_idiomas_$$"; TMP="$(mktemp -d)"; PIDS=""
trap 'kill $PIDS 2>/dev/null; psql -h 127.0.0.1 -U tusalon -d postgres -qc "DROP DATABASE IF EXISTS $DB" >/dev/null 2>&1; rm -rf "$TMP"' EXIT
psql -h 127.0.0.1 -U tusalon -d postgres -qc "CREATE DATABASE $DB" >/dev/null || { echo "No se pudo crear la base (¿PostgreSQL con el usuario tusalon?)"; exit 1; }
psql -h 127.0.0.1 -U tusalon -d "$DB" -q -v ON_ERROR_STOP=1 -f db/schema.sql >/dev/null || { echo "ERROR en schema.sql"; exit 1; }
export TUSALON_DB_NAME="$DB" TUSALON_DB_USER=tusalon TUSALON_DB_PASS="$PGPASSWORD" TUSALON_URL="http://127.0.0.1:$PUERTO" TUSALON_UPLOADS="$TMP/uploads" TUSALON_BORRADOS="$TMP/borrados"
EMAIL="dueno@prueba.ec"; CLAVE="claveSegura1"
php tests/demo_web.php "Salón Prueba" "Dimitry Prueba" 0990000000 "$EMAIL" "$CLAVE" completa > /dev/null || exit 1
[ -f tests/recorrido_datos.sql ] && psql -h 127.0.0.1 -U tusalon -d "$DB" -q -f tests/recorrido_datos.sql >/dev/null
: > "$FALTANTES"
IDIOMA_PRUEBA="$IDIOMA" IDIOMA_FALTANTES="$FALTANTES" GOOGLE_PLAY_ACTIVO=1 php -S "127.0.0.1:$PUERTO" -t public tests/router.php > "$TMP/web.log" 2>&1 & PIDS="$!"
for i in $(seq 1 40); do curl -s -o /dev/null "http://127.0.0.1:$PUERTO/?r=login" && break; sleep 0.25; done
B="http://127.0.0.1:$PUERTO"; J="$TMP/c"; ok=0; mal=0
tok(){ grep -o 'name="csrf" value="[^"]*"' "$TMP/p.html" | head -1 | sed 's/.*value="//;s/"$//'; }
curl -s -c "$J" -b "$J" -o "$TMP/p.html" "$B/?r=login&lang=$IDIOMA"
curl -s -c "$J" -b "$J" -o /dev/null --data-urlencode "csrf=$(tok)" --data-urlencode "email=$EMAIL" --data-urlencode "clave=$CLAVE" "$B/?r=login"
RUTAS="${RUTAS:-inicio agenda cita_nueva clientes servicios equipo caja cuentas completa horario solicitudes mi_portal fotos avisos_clientes reporte inventario paquetes tarjetas puntos gastos recepcion administradores ayuda asistente tufactura privacidad}"
for r in $RUTAS; do
  c=$(curl -s -c "$J" -b "$J" -o "$TMP/p.html" -w "%{http_code}" "$B/?r=$r"); if [ "$c" = "200" ] || [ "$c" = "302" ]; then ok=$((ok+1)); else mal=$((mal+1)); echo "  $r -> $c"; fi
done
SLUG=$(psql -h 127.0.0.1 -U tusalon -d "$DB" -tAc "SELECT slug FROM salones ORDER BY id LIMIT 1")
for p in "login" "registro" "reservar&s=$SLUG" "cliente_entrar&s=$SLUG" "privacidad"; do curl -s -c "$TMP/c2" -b "$TMP/c2" -o /dev/null "$B/?r=$p&lang=$IDIOMA"; done
echo "pantallas recorridas: $ok bien, $mal con error · textos sin traducir ($IDIOMA): $(sort -u "$FALTANTES" | wc -l) en $FALTANTES"
if grep -qiE "fatal|warning|deprecated|notice" "$TMP/web.log"; then echo "AVISOS DE PHP:"; grep -iE "fatal|warning|deprecated|notice" "$TMP/web.log" | sort | uniq -c | head; fi
