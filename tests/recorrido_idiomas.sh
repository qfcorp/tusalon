#!/bin/bash
# Recorre las pantallas de TuSalón en otro idioma y anota los textos que quedaron SIN traducir.
#   IDIOMA=en FALTANTES=/tmp/faltan_en.txt PGPASSWORD=prueba bash tests/recorrido_idiomas.sh
# Crea su propia base (tusalon_idiomas_prueba) con un salón de ejemplo y levanta el sitio en un puerto alto. Al terminar los borra.
set -u
cd "$(dirname "$0")/.."
IDIOMA="${IDIOMA:-en}"; FALTANTES="${FALTANTES:-/tmp/faltan_${IDIOMA}.txt}"; PUERTO="${PUERTO:-18431}"
DB=tusalon_idiomas_prueba; export PGPASSWORD="${PGPASSWORD:-prueba}"
BASE="http://127.0.0.1:$PUERTO"; TMP="$(mktemp -d "${TMPDIR:-/tmp}/ts_idiomas.XXXXXX")"
psql -h 127.0.0.1 -U tusalon -d postgres -qc "DROP DATABASE IF EXISTS $DB" > /dev/null 2>&1
psql -h 127.0.0.1 -U tusalon -d postgres -qc "CREATE DATABASE $DB" > /dev/null || { echo "No se pudo crear la base $DB"; exit 1; }
psql -h 127.0.0.1 -U tusalon -d "$DB" -q -v ON_ERROR_STOP=1 -f db/schema.sql > /dev/null 2>&1 || { echo "ERROR en schema.sql"; exit 1; }
export TUSALON_DB_NAME=$DB TUSALON_DB_USER=tusalon TUSALON_DB_PASS=$PGPASSWORD TUSALON_URL=$BASE TUSALON_UPLOADS=$TMP/uploads TUSALON_BORRADOS=$TMP/borrados
mkdir -p "$TMP/uploads" "$TMP/borrados"
php tests/demo_web.php "Salon Prueba" "Dora Diaz" 0990000001 idiomas@correo.ec claveSegura1 completa > /dev/null || exit 1
: > "$FALTANTES"
IDIOMA_PRUEBA="$IDIOMA" IDIOMA_FALTANTES="$FALTANTES" php -S "127.0.0.1:$PUERTO" -t public tests/router.php > "$TMP/servidor.log" 2>&1 &
PID=$!; trap 'kill $PID 2>/dev/null; psql -h 127.0.0.1 -U tusalon -d postgres -qc "DROP DATABASE IF EXISTS $DB" >/dev/null 2>&1; rm -rf "$TMP"' EXIT
for i in $(seq 1 40); do curl -s -o /dev/null "$BASE/?r=login" && break; sleep 0.25; done
J="$TMP/c"; ok=0; mal=0
tok(){ grep -o 'name="csrf" value="[^"]*"' "$TMP/p.html" | head -1 | sed 's/.*value="//;s/"$//'; }
curl -s -c "$J" -b "$J" -o "$TMP/p.html" "$BASE/?r=login"
curl -s -c "$J" -b "$J" -o /dev/null --data-urlencode "csrf=$(tok)" --data-urlencode "email=idiomas@correo.ec" --data-urlencode "clave=claveSegura1" "$BASE/?r=login"
for r in login registro privacidad inicio agenda cita_nueva clientes servicios equipo caja cobrar inventario paquetes tarjetas puntos gastos horario solicitudes fotos reporte administradores recepcion ayuda asistente mi_cuenta cuentas completa tufactura telegram avisos_clientes horas; do
  c=$(curl -s -c "$J" -b "$J" -o "$TMP/p.html" -w "%{http_code}" "$BASE/?r=$r"); if [ "$c" = "200" ] || [ "$c" = "302" ]; then ok=$((ok+1)); else mal=$((mal+1)); echo "  $r -> $c"; fi
done
# Salón de ejemplo con clientes y citas (deploy/demo_google.php): se recorren también las pantallas con datos
REVISOR_CLAVE=Revisoidiomas26 php deploy/demo_google.php crear > /dev/null 2>&1
CORREO=$(php -r 'require "src/DemoGoogle.php"; echo TuSalon\DemoGoogle::CORREO;' 2>/dev/null)
J2="$TMP/c2"; curl -s -c "$J2" -b "$J2" -o "$TMP/p.html" "$BASE/?r=login"
curl -s -c "$J2" -b "$J2" -o /dev/null --data-urlencode "csrf=$(tok)" --data-urlencode "email=$CORREO" --data-urlencode "clave=Revisoidiomas26" "$BASE/?r=login"
for r in inicio agenda clientes "cliente&id=1" "cliente&id=2" "cita&id=1" "cita&id=2" caja cobrar "cobrar&cita=1" servicios equipo inventario paquetes tarjetas puntos gastos horario solicitudes fotos "ficha&cliente=1" reporte mis_clientes mi_portal horas recepcion; do
  c=$(curl -s -c "$J2" -b "$J2" -o "$TMP/p.html" -w "%{http_code}" "$BASE/?r=$r"); if [ "$c" = "200" ] || [ "$c" = "302" ]; then ok=$((ok+1)); else mal=$((mal+1)); echo "  $r -> $c"; fi
done
# páginas públicas de reservar y confirmar (sin entrar)
for r in "reservar&s=salon-de-ejemplo-tukan" "reservar" privacidad; do curl -s -o /dev/null "$BASE/?r=$r"; done
echo "pantallas recorridas: $ok bien, $mal con error · textos sin traducir ($IDIOMA): $(sort -u "$FALTANTES" | wc -l) en $FALTANTES"
