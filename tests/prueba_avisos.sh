#!/usr/bin/env bash
# Prueba de Avisos de Tukán en TuSalón: Panel real de tukan-central (rama avisos-tukan) + PostgreSQL + el programa con "php -S" (puertos al azar).
# Comprueba: el administrador ve la ventana y la campanita; quien no es administrador y la pantalla de entrar no ven nada; el clic «Entendido»
# llega al Panel; el interruptor TUKAN_AVISOS=0 apaga todo; el Panel caído no rompe la página; recorre pantallas del administrador.
# Uso: PGPASSWORD=prueba bash tests/prueba_avisos.sh   (necesita el repositorio qfcorp/tukan-central en TUKAN_CENTRAL_DIR, por defecto ../tukan-central,
#      con la rama avisos-tukan; PostgreSQL local con el usuario tusalon; usa PGPORT y TUSALON_DB_PORT si el servidor no está en el 5432)
set -u
export PGTZ=${PGTZ:-America/Guayaquil} TZ=America/Guayaquil
cd "$(dirname "$0")/.."
RAIZ=$(pwd)
export CENTRAL=${TUKAN_CENTRAL_DIR:-$RAIZ/../tukan-central}
[ -f "$CENTRAL/public/avisos_api.php" ] || { echo "No encuentro $CENTRAL/public/avisos_api.php (clone qfcorp/tukan-central, rama avisos-tukan, o use TUKAN_CENTRAL_DIR)"; exit 1; }
export PGPASSWORD=${PGPASSWORD:-prueba}
PGHOST_=${PGHOST:-127.0.0.1}
export TUSALON_DB_PORT=${TUSALON_DB_PORT:-${PGPORT:-5432}}
puerto() { while :; do p=$((20000 + RANDOM % 20000)); (exec 3<>/dev/tcp/127.0.0.1/$p) 2>/dev/null || { echo $p; break; }; done; }
P_WEB=$(puerto); P_PANEL=$(puerto); P_MAL=$(puerto); P_MUERTO=$(puerto)
INST=avtusalon$RANDOM; INST=${INST:0:38}
DB=tusalon_avisos_$RANDOM
TMP=$(mktemp -d /tmp/avtusalon.XXXXXX); PIDS=(); ok=0; mal=0
sql_() { psql -h "$PGHOST_" -U tusalon -d "$1" -tAc "$2"; }
limpiar() { for p in "${PIDS[@]}"; do kill "$p" 2>/dev/null; done; [ -f "$TMP/panel/panel.pid" ] && kill "$(cat "$TMP/panel/panel.pid")" 2>/dev/null; wait 2>/dev/null
  psql -h "$PGHOST_" -U tusalon -d postgres -qc "DROP DATABASE IF EXISTS $DB" >/dev/null 2>&1; rm -rf "$TMP" /tmp/tukan-avisos-$INST; }
trap limpiar EXIT
chk() { if [ "$2" == "$3" ]; then ok=$((ok+1)); echo "  OK    $1"; else mal=$((mal+1)); echo "  FALLA $1 - esperado [$2], salio [$3]"; fi; }
tiene() { if grep -q -- "$3" "$2"; then ok=$((ok+1)); echo "  OK    $1"; else mal=$((mal+1)); echo "  FALLA $1 - no aparece [$3]"; fi; }
notiene() { if grep -q -- "$3" "$2"; then mal=$((mal+1)); echo "  FALLA $1 - aparece [$3]"; else ok=$((ok+1)); echo "  OK    $1"; fi; }

psql -h "$PGHOST_" -U tusalon -d postgres -qc "CREATE DATABASE $DB" >/dev/null || { echo "No se pudo crear la base $DB"; exit 1; }
psql -h "$PGHOST_" -U tusalon -d "$DB" -q -v ON_ERROR_STOP=1 -f db/schema.sql >/dev/null 2>&1 || { echo "ERROR en schema.sql"; exit 1; }
export TUSALON_DB_NAME=$DB TUSALON_DB_USER=tusalon TUSALON_DB_PASS=$PGPASSWORD TUSALON_URL=http://127.0.0.1:$P_WEB TUSALON_UPLOADS=$TMP/uploads TUSALON_BORRADOS=$TMP/borrados
php tests/demo_web.php "Salón Avisos" "Dueña Avisos" 0990001111 avisos@prueba.ec claveSegura1 completa "" pagado > /dev/null || { echo "No se pudo crear el salón"; exit 1; }
psql -h "$PGHOST_" -U tusalon -d "$DB" -qc "INSERT INTO usuarios (salon_id, nombre, email, password_hash, rol) SELECT id, 'Luis Avisos', 'luis.avisos@prueba.ec', '$(php -r 'echo password_hash("claveLuis1", PASSWORD_DEFAULT);')', 'profesional' FROM salones ORDER BY id LIMIT 1" > /dev/null
bash "$RAIZ/tests/avisos_panel.sh" "$P_PANEL" "$TMP/panel" "$INST" "$P_WEB" tusalon || { echo "No se pudo levantar el Panel"; exit 1; }
for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$P_PANEL/?r=login" && break; sleep 0.1; done
SEC=$(cat "$TMP/panel/datos/secreto")
arrancar() { # puerto url_panel [variables extra]
  env TUKAN_CENTRAL_ID=$INST TUKAN_CENTRAL_SECRET="$SEC" TUKAN_CENTRAL_URL="$2" ${3:-} php -S "127.0.0.1:$1" -t public tests/router.php > "$TMP/web_$1.log" 2>&1 & PIDS+=($!)
  for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$1/?r=login" && break; sleep 0.1; done; }
W=http://127.0.0.1:$P_WEB
csrf() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="//;s/"$//'; }
entrar() { # base jar email clave
  rm -f "$2"; curl -s -b "$2" -c "$2" -o "$TMP/l.html" "$1/?r=login"
  curl -s -b "$2" -c "$2" -o /dev/null --data-urlencode "csrf=$(csrf "$TMP/l.html")" --data-urlencode "email=$3" --data-urlencode "clave=$4" "$1/?r=login"; }
ver() { curl -s -b "$1" -c "$1" -o "$TMP/p.html" -w '%{http_code}' "${3:-$W}/?r=$2"; }
panel_sql() { php -r '$d=new PDO("sqlite:".$argv[1]); echo $d->query($argv[2])->fetchColumn();' "$TMP/panel/datos/central.sqlite" "$1"; }

arrancar $P_WEB "http://127.0.0.1:$P_PANEL"
echo "== El administrador ve la ventana y la campanita"
entrar $W "$TMP/j_admin" "avisos@prueba.ec" "claveSegura1"
chk "inicio abre" 200 "$(ver "$TMP/j_admin" inicio)"
tiene "ventana al centro" "$TMP/p.html" 'id="tka-ventana"'
tiene "con el titulo del aviso" "$TMP/p.html" 'AVISO DE PRUEBA'
tiene "campanita en la barra de arriba" "$TMP/p.html" 'class="tka-campana"'
tiene "con 1 sin leer" "$TMP/p.html" 'class="tka-num">1<'
tiene "todo va entre <!--notr--> (el aviso no se traduce)" "$TMP/p.html" '<!--notr--><style'
chk "el Panel recibio el pedido firmado (sin rechazos)" 0 "$(panel_sql "SELECT count(*) FROM auditoria WHERE accion='avisos_rechazado'")"
echo "== Quien no es administrador no ve nada (profesional)"
entrar $W "$TMP/j_otro" "luis.avisos@prueba.ec" "claveLuis1"
chk "mi_portal abre" 200 "$(ver "$TMP/j_otro" mi_portal)"
notiene "sin avisos para quien no es administrador" "$TMP/p.html" 'tka-'

echo "== La pantalla de entrar (sin sesion) no ve nada"
curl -s -o "$TMP/p.html" "$W/?r=login"; notiene "login sin avisos" "$TMP/p.html" 'tka-'
echo "== El clic del navegador llega al Panel"
ver "$TMP/j_admin" inicio > /dev/null; F=$(grep -o '"f":"[0-9a-f]*"' "$TMP/p.html" | sed 's/"f":"//;s/"//')
chk "«Entendido» se acepta (200)" 200 "$(curl -s -b "$TMP/j_admin" -H 'Content-Type: application/json' -o "$TMP/ev.json" -w '%{http_code}' --data "{\"aviso\":1,\"tipo\":\"cerrado\",\"f\":\"$F\"}" "$W/?r=inicio&tukan_avisos=evento")"
chk "clave equivocada (403)" 403 "$(curl -s -b "$TMP/j_admin" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' --data '{"aviso":1,"tipo":"cerrado","f":"00"}' "$W/?r=inicio&tukan_avisos=evento")"
chk "sin sesion no anota (403)" 403 "$(curl -s -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' --data "{\"aviso\":1,\"tipo\":\"cerrado\",\"f\":\"$F\"}" "$W/?r=inicio&tukan_avisos=evento")"
chk "en el Panel queda «cerrado»" 1 "$(panel_sql "SELECT count(*) FROM avisos_eventos WHERE tipo='cerrado'")"
echo "== Pantallas del administrador con campanita"
for r in agenda clientes completa caja servicios; do chk "$r 200" 200 "$(ver "$TMP/j_admin" "$r")"; tiene "$r con campanita" "$TMP/p.html" 'tka-campana'; done
echo "== Apagado en el servidor (TUKAN_AVISOS=0)"
P_OFF=$(puerto); rm -rf /tmp/tukan-avisos-$INST
arrancar $P_OFF "http://127.0.0.1:$P_PANEL" "TUKAN_AVISOS=0"
entrar "http://127.0.0.1:$P_OFF" "$TMP/j_off" "avisos@prueba.ec" "claveSegura1"
chk "la pagina abre" 200 "$(ver "$TMP/j_off" inicio "http://127.0.0.1:$P_OFF")"
notiene "apagado: nada" "$TMP/p.html" 'tka-'
echo "== El Panel no contesta: la pagina abre igual y rapido"
rm -rf /tmp/tukan-avisos-$INST
arrancar $P_MAL "http://127.0.0.1:$P_MUERTO"
entrar "http://127.0.0.1:$P_MAL" "$TMP/j_mal" "avisos@prueba.ec" "claveSegura1"
INI=$(date +%s%N)
chk "la pagina abre con el Panel caido" 200 "$(ver "$TMP/j_mal" inicio "http://127.0.0.1:$P_MAL")"
MS=$(( ($(date +%s%N) - INI) / 1000000 )); chk "...en menos de 4 s" 1 "$([ $MS -lt 4000 ] && echo 1 || echo 0)"
tiene "...con el contenido normal del programa" "$TMP/p.html" 'tk-contenido'
notiene "...sin ventana" "$TMP/p.html" 'id="tka-ventana"'
echo; echo "Avisos de TuSalón: $ok correctas, $mal fallas"; [ $mal -eq 0 ]
