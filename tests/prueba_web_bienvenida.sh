#!/usr/bin/env bash
# Bienvenida de Tukán en TuSalón (11 dic 2026), por HTTP contra el programa de verdad (php -S) y una base nueva.
# Comprueba: el módulo «bienvenida_tukan» existe y va en todos los planes; el dueño de un salón recién creado ve la ventana (id="tkb") con el
# enlace wa.me/593983662181; NO la ven: un salón viejo (más de 30 días), recepción, el salón de ejemplo del revisor de Google, el súper usuario
# mirando un salón, ni el salón con el módulo apagado; en la app de iPhone SÍ sale; tampoco sale en la pantalla de entrar.
# Uso: bash tests/prueba_web_bienvenida.sh      (variables: DB = base de prueba, se borra; TUSALON_DB_PORT / PGPORT si Postgres no está en 5432)
set -u
export PGTZ=${PGTZ:-America/Guayaquil}
cd "$(dirname "$0")/.."
DB=${DB:-tusalon_bienvenida_prueba}
export PGPASSWORD=${PGPASSWORD:-prueba}
TMP=$(mktemp -d)
libre() { php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); $n = stream_socket_get_name($s, false); echo substr($n, strrpos($n, ":") + 1);'; }
PF=$(libre); PIDS=()
trap 'for p in "${PIDS[@]}"; do kill "$p" 2>/dev/null; done; rm -rf "$TMP"' EXIT
OK=0; FALLAS=0
sql() { psql -h 127.0.0.1 -U tusalon -d "$DB" -tAc "$1"; }
check() { if [ "$2" == "$3" ]; then OK=$((OK+1)); echo "  OK    $1"; else FALLAS=$((FALLAS+1)); echo "  FALLA $1 — esperado [$2], salió [$3]"; fi; }
contiene() { if grep -q -- "$3" "$2"; then OK=$((OK+1)); echo "  OK    $1"; else FALLAS=$((FALLAS+1)); echo "  FALLA $1 — no aparece [$3]"; fi; }
no_contiene() { if grep -q -- "$3" "$2"; then FALLAS=$((FALLAS+1)); echo "  FALLA $1 — aparece [$3]"; else OK=$((OK+1)); echo "  OK    $1"; fi; }

psql -h 127.0.0.1 -U tusalon -d postgres -qc "DROP DATABASE IF EXISTS $DB" > /dev/null 2>&1
psql -h 127.0.0.1 -U tusalon -d postgres -qc "CREATE DATABASE $DB" > /dev/null || { echo "ERROR: no se pudo crear la base $DB"; exit 1; }
psql -h 127.0.0.1 -U tusalon -d "$DB" -q -v ON_ERROR_STOP=1 -f db/schema.sql > /dev/null || { echo "ERROR en schema.sql"; exit 1; }
ENTORNO="TUSALON_DB_NAME=$DB TUSALON_DB_USER=tusalon TUSALON_DB_PASS=$PGPASSWORD TUSALON_UPLOADS=$TMP/uploads TUSALON_BORRADOS=$TMP/borrados TUSALON_AVISOS=$TMP/avisos
         TUSALON_URL=http://127.0.0.1:$PF TELEGRAM_BOT_TOKEN=123:prueba TUKAN_SOLO_CENTRAL=0 TUKAN_IA_ENV=/no/existe TUKAN_CORREO_ENV=/no/existe"
alta() { env $ENTORNO php tests/demo_web.php "$@"; }
S_NUEVO=$(alta "Salón Nuevo Ana" "Dueña Nueva" 0990000001 nueva@salon.test ClaveNueva2026 basica "" pagado)
S_VIEJO=$(alta "Salón Viejo Beto" "Beto Viejo" 0990000002 viejo@salon.test ClaveViejo2026 completa "" pagado)
S_APAGADO=$(alta "Salón Apagado" "Dueña Apagada" 0990000003 apagado@salon.test ClaveApagado2026 completa "" pagado)
S_EJEMPLO=$(alta "Salón de Ejemplo Tukán" "Revisor" 0990000004 revisor.google@tukanec.com ClaveRevisor2026 completa "" pagado)
sql "UPDATE salones SET creado_en = now() - interval '40 days' WHERE id = $S_VIEJO" > /dev/null
sql "UPDATE salones SET modulos_quitados = 'bienvenida_tukan' WHERE id = $S_APAGADO" > /dev/null
env $ENTORNO php -r 'define("RAIZ", getcwd()); spl_autoload_register(fn($c) => is_file($f = "src/" . substr($c, 8) . ".php") ? require $f : null);
    $db = TuSalon\Db::conectar();
    $d = (int) $db->query("SELECT id FROM usuarios WHERE email = \x27nueva@salon.test\x27")->fetchColumn();
    (new TuSalon\Administradores($db))->crear((int) $argv[1], ["id" => $d, "rol" => "dueno", "salon_id" => (int) $argv[1]], "Rosa Recepción", "recepcion@salon.test", "RecepClave2026", "recepcion");
    (new TuSalon\Administradores($db))->crear((int) $argv[1], ["id" => $d, "rol" => "dueno", "salon_id" => (int) $argv[1]], "Ana Administradora", "admin@salon.test", "AdminClave2026", "admin");
    $db->prepare("INSERT INTO superadmins (nombre, email, password_hash) VALUES (?,?,?)")->execute(["Dimitry", "super@tukan.prueba", password_hash("SuperClave2026", PASSWORD_DEFAULT)]);' "$S_NUEVO" || { echo "ERROR preparando"; exit 1; }
env $ENTORNO php -S "127.0.0.1:$PF" -t public tests/router.php > "$TMP/salon.log" 2>&1 & PIDS+=($!)
for _ in $(seq 1 60); do curl -s -o /dev/null "http://127.0.0.1:$PF/?r=login" && break; sleep 0.1; done
BASE="http://127.0.0.1:$PF"
UA_WEB='Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/120 Safari/537.36'
UA_IOS='Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 TukanIOS/1.0.0'
get() { curl -s -A "$UA" -H "CF-Connecting-IP: 198.51.100.7" -b "$JAR" -c "$JAR" -o "$2" "$BASE/?$1"; }
csrf() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="//;s/"$//'; }
entrar() { # correo clave [ua] [ruta de entrar]
  JAR="$TMP/c_$RANDOM$RANDOM"; UA=${3:-$UA_WEB}; local ruta=${4:-login}
  get "r=$ruta" "$TMP/l.html"
  curl -s -A "$UA" -H "CF-Connecting-IP: 198.51.100.7" -b "$JAR" -c "$JAR" -o /dev/null --data-urlencode "csrf=$(csrf "$TMP/l.html")" --data-urlencode "email=$1" --data-urlencode "clave=$2" "$BASE/?r=$ruta"; }

echo "1. El módulo"
check "bienvenida_tukan está en el catálogo, sin precio, en el grupo Extras" "👋|Bienvenida de Tukán|extras|0" "$(env $ENTORNO php -r 'define("RAIZ", getcwd()); spl_autoload_register(fn($c) => is_file($f = "src/" . substr($c, 8) . ".php") ? require $f : null); $m = TuSalon\Modulos::CATALOGO["bienvenida_tukan"] ?? []; echo $m[0] . "|" . $m[1] . "|" . $m[2] . "|" . (int) ($m[4] + $m[5]);')"
check "va en todos los planes (INCLUIDOS_EN_TODOS)" "si" "$(env $ENTORNO php -r 'define("RAIZ", getcwd()); spl_autoload_register(fn($c) => is_file($f = "src/" . substr($c, 8) . ".php") ? require $f : null); echo in_array("bienvenida_tukan", TuSalon\Modulos::INCLUIDOS_EN_TODOS, true) ? "si" : "no";')"
check "Básica y Completa lo traen" "si si" "$(env $ENTORNO php -r 'define("RAIZ", getcwd()); spl_autoload_register(fn($c) => is_file($f = "src/" . substr($c, 8) . ".php") ? require $f : null); $p = (new TuSalon\Modulos(TuSalon\Db::conectar()))->planes(); echo (in_array("bienvenida_tukan", $p["basica"]["modulos"], true) ? "si" : "no") . " " . (in_array("bienvenida_tukan", $p["completa"]["modulos"], true) ? "si" : "no");')"

echo "2. Dueña de un salón recién creado"
entrar nueva@salon.test ClaveNueva2026; get "r=inicio" "$TMP/p.html"
contiene "la página de inicio trae la ventana (id=\"tkb\")" "$TMP/p.html" 'id="tkb"'
contiene "con el WhatsApp de soporte de Tukán" "$TMP/p.html" 'wa.me/593983662181'
contiene "el mensaje nombra el programa (TuSalón)" "$TMP/p.html" 'TuSal%C3%B3n'
contiene "…y el nombre del salón" "$TMP/p.html" 'Nuevo%20Ana'
get "r=agenda" "$TMP/p.html"; contiene "también en otra página interna (Agenda)" "$TMP/p.html" 'id="tkb"'
contiene "una sola vez en la página" "$TMP/p.html" 'id="tkb"'
check "id=\"tkb\" sale una sola vez" "1" "$(grep -o 'id="tkb"' "$TMP/p.html" | wc -l | tr -d ' ')"
get "r=inicio&lang=en" "$TMP/p.html"; contiene "en inglés sigue saliendo" "$TMP/p.html" 'id="tkb"'

echo "3. Administradora del mismo salón"
entrar admin@salon.test AdminClave2026; get "r=inicio" "$TMP/p.html"
contiene "el administrador también la ve" "$TMP/p.html" 'id="tkb"'

echo "4. Quien NO la ve"
entrar recepcion@salon.test RecepClave2026; get "r=inicio" "$TMP/p.html"
no_contiene "recepción (empleado): nada" "$TMP/p.html" 'id="tkb"'
no_contiene "recepción: sin el WhatsApp de soporte" "$TMP/p.html" 'wa.me/593983662181'
entrar viejo@salon.test ClaveViejo2026; get "r=inicio" "$TMP/p.html"
no_contiene "salón creado hace 40 días: nada" "$TMP/p.html" 'id="tkb"'
entrar apagado@salon.test ClaveApagado2026; get "r=inicio" "$TMP/p.html"
no_contiene "salón con el módulo apagado: nada" "$TMP/p.html" 'id="tkb"'
entrar revisor.google@tukanec.com ClaveRevisor2026; get "r=inicio" "$TMP/p.html"
no_contiene "salón de ejemplo del revisor de Google: nada" "$TMP/p.html" 'id="tkb"'
JAR="$TMP/c_sin"; get "r=login" "$TMP/p.html"
no_contiene "pantalla de entrar (sin sesión): nada" "$TMP/p.html" 'id="tkb"'
entrar super@tukan.prueba SuperClave2026 "$UA_WEB" admin_entrar
curl -s -A "$UA_WEB" -H "CF-Connecting-IP: 198.51.100.7" -b "$JAR" -c "$JAR" -o "$TMP/s.html" "$BASE/?r=admin_salon&id=$S_NUEVO"
curl -s -A "$UA_WEB" -H "CF-Connecting-IP: 198.51.100.7" -b "$JAR" -c "$JAR" -o /dev/null --data-urlencode "csrf=$(csrf "$TMP/s.html")" "$BASE/?r=admin_ver&id=$S_NUEVO"
get "r=inicio" "$TMP/p.html"
contiene "(el súper usuario sí está dentro del salón nuevo: con el botón de volver al panel)" "$TMP/p.html" "r=admin_volver"
no_contiene "súper usuario mirando el salón nuevo: nada" "$TMP/p.html" 'id="tkb"'

echo "5. App de iPhone (es soporte, no una compra: sí se muestra)"
entrar nueva@salon.test ClaveNueva2026 "$UA_IOS"; get "r=inicio" "$TMP/p.html"
contiene "con TukanIOS sale la ventana" "$TMP/p.html" 'id="tkb"'
contiene "con TukanIOS el diseño sigue marcado tukan-ios" "$TMP/p.html" 'tukan-ios'

echo "6. Apagar y encender el módulo en el salón nuevo"
sql "UPDATE salones SET modulos_quitados = 'bienvenida_tukan' WHERE id = $S_NUEVO" > /dev/null
entrar nueva@salon.test ClaveNueva2026; get "r=inicio" "$TMP/p.html"
no_contiene "apagado: nada" "$TMP/p.html" 'id="tkb"'
sql "UPDATE salones SET modulos_quitados = '' WHERE id = $S_NUEVO" > /dev/null
entrar nueva@salon.test ClaveNueva2026; get "r=inicio" "$TMP/p.html"
contiene "encendido otra vez: vuelve" "$TMP/p.html" 'id="tkb"'

echo
if grep -qiE "fatal|warning|deprecated|notice" "$TMP/salon.log"; then echo "AVISOS DE PHP:"; grep -hiE "fatal|warning|deprecated|notice" "$TMP/salon.log" | sort | uniq -c | head; FALLAS=$((FALLAS+1)); else echo "Sin avisos de PHP en el registro del servidor."; fi
echo "Resultado: $OK correctas, $FALLAS fallidas"
psql -h 127.0.0.1 -U tusalon -d postgres -qc "DROP DATABASE IF EXISTS $DB" > /dev/null 2>&1
[ "$FALLAS" -eq 0 ] && echo "TODO BIEN" && exit 0
exit 1
