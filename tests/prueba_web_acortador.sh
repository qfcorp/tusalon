#!/usr/bin/env bash
# «🔗 Achicar enlaces» en TuSalón (12 dic 2026), por HTTP contra el programa de verdad (php -S) y una base nueva, con el acortador FALSO
# (tests/acortador_falso.php con tests/router_acortador.php; nunca se llama al de verdad).
# Comprueba: el módulo «acortador» va en todos los planes; GET ?r=acortador muestra la pantalla dentro del diseño; POST sin CSRF → JSON 403;
# POST con CSRF achica; el botón bajo las cajas de texto sale en las páginas internas (no en la de entrar); recepción y peluquero también;
# con el módulo apagado no hay menú, ni pantalla, ni botón; un correo con un enlace largo sale achicado y el correo de la demo (con la
# contraseña) NO; en la app de iPhone se ve igual (es una herramienta, no una venta).
# Uso: bash tests/prueba_web_acortador.sh      (variables: DB = base de prueba, se borra; TUSALON_DB_PORT / PGPORT si Postgres no está en 5432)
set -u
export PGTZ=${PGTZ:-America/Guayaquil}
cd "$(dirname "$0")/.."
DB=${DB:-tusalon_acortador_prueba}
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
export TKA_FALSO_LOG="$TMP/acortador.log"; : > "$TKA_FALSO_LOG"
ENTORNO="TUSALON_DB_NAME=$DB TUSALON_DB_USER=tusalon TUSALON_DB_PASS=$PGPASSWORD TUSALON_UPLOADS=$TMP/uploads TUSALON_BORRADOS=$TMP/borrados TUSALON_AVISOS=$TMP/avisos
         TUSALON_URL=http://127.0.0.1:$PF TELEGRAM_BOT_TOKEN=123:prueba TUKAN_SOLO_CENTRAL=0 TUKAN_IA_ENV=/no/existe TUKAN_CORREO_ENV=/no/existe
         TUKAN_ACORTADOR_ENV=/no/existe TUKAN_ACORTADOR_URL=https://ec.qfproducciones.com TUKAN_ACORTADOR_TOKEN=TokenDePrueba12345"
alta() { env $ENTORNO php tests/demo_web.php "$@"; }
S1=$(alta "Salón Enlaces" "Dueña Enlaces" 0990000001 duena@enlaces.test ClaveDuena2026 basica "" pagado)
S2=$(alta "Salón Sin Enlaces" "Dueño Apagado" 0990000002 apagado@enlaces.test ClaveApagado2026 completa "" pagado)
sql "UPDATE salones SET modulos_quitados = 'acortador' WHERE id = $S2" > /dev/null
env $ENTORNO php -r 'define("RAIZ", getcwd()); spl_autoload_register(fn($c) => is_file($f = "src/" . substr($c, 8) . ".php") ? require $f : null);
    $db = TuSalon\Db::conectar();
    $d = (int) $db->query("SELECT id FROM usuarios WHERE email = \x27duena@enlaces.test\x27")->fetchColumn();
    $db->exec("UPDATE salones SET modulos_extra = \x27recepcion\x27 WHERE id = " . (int) $argv[1]);
    (new TuSalon\Administradores($db))->crear((int) $argv[1], ["id" => $d, "rol" => "dueno", "salon_id" => (int) $argv[1]], "Rosa Recepción", "recepcion@enlaces.test", "RecepClave2026", "recepcion");' "$S1" || { echo "ERROR preparando"; exit 1; }
env $ENTORNO php -S "127.0.0.1:$PF" -t public tests/router_acortador.php > "$TMP/salon.log" 2>&1 & PIDS+=($!)
for _ in $(seq 1 60); do curl -s -o /dev/null "http://127.0.0.1:$PF/?r=login" && break; sleep 0.1; done
BASE="http://127.0.0.1:$PF"
UA_WEB='Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/120 Safari/537.36'
UA_IOS='Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 TukanIOS/1.0.0'
get() { curl -s -A "$UA" -H "CF-Connecting-IP: 198.51.100.8" -b "$JAR" -c "$JAR" -o "$2" -w '%{http_code}' "$BASE/?$1"; }
post() { curl -s -A "$UA" -H "CF-Connecting-IP: 198.51.100.8" -H "X-Requested-With: XMLHttpRequest" -b "$JAR" -c "$JAR" -o "$1" -w '%{http_code}' "${@:2}" "$BASE/?r=acortador"; }
csrf() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="//;s/"$//'; }
entrar() { # correo clave [ua]
  JAR="$TMP/c_$RANDOM$RANDOM"; UA=${3:-$UA_WEB}
  get "r=login" "$TMP/l.html" > /dev/null
  curl -s -A "$UA" -H "CF-Connecting-IP: 198.51.100.8" -b "$JAR" -c "$JAR" -o /dev/null --data-urlencode "csrf=$(csrf "$TMP/l.html")" --data-urlencode "email=$1" --data-urlencode "clave=$2" "$BASE/?r=login"; }
json() { php -r '$j = json_decode((string) file_get_contents($argv[1]), true); echo is_array($j) ? (string) ($j[$argv[2]] ?? "") : "NO-JSON";' "$1" "$2"; }

echo "1. El módulo"
PHPM='define("RAIZ", getcwd()); spl_autoload_register(fn($c) => is_file($f = "src/" . substr($c, 8) . ".php") ? require $f : null);'
check "acortador está en el catálogo, sin precio, en el grupo Extras" "🔗|Achicar enlaces|extras|0" "$(env $ENTORNO php -r "$PHPM"' $m = TuSalon\Modulos::CATALOGO["acortador"] ?? []; echo $m[0] . "|" . $m[1] . "|" . $m[2] . "|" . (int) ($m[4] + $m[5]);')"
check "va en todos los planes (INCLUIDOS_EN_TODOS): Básica y Completa lo traen" "si si si" "$(env $ENTORNO php -r "$PHPM"' $p = (new TuSalon\Modulos(TuSalon\Db::conectar()))->planes(); echo (in_array("acortador", TuSalon\Modulos::INCLUIDOS_EN_TODOS, true) ? "si" : "no") . " " . (in_array("acortador", $p["basica"]["modulos"], true) ? "si" : "no") . " " . (in_array("acortador", $p["completa"]["modulos"], true) ? "si" : "no");')"
check "la ruta es del módulo (Modulos::RUTAS)" "acortador" "$(env $ENTORNO php -r "$PHPM"' echo TuSalon\Modulos::RUTAS["acortador"] ?? "";')"

echo "2. Dueña: menú, pantalla y botón"
entrar duena@enlaces.test ClaveDuena2026
check "GET ?r=acortador → 200" "200" "$(get "r=acortador" "$TMP/p.html")"
contiene "la pantalla trae el formulario de la pieza" "$TMP/p.html" 'id="tka-form"'
contiene "dentro del diseño de TuSalón (menú)" "$TMP/p.html" 'class="tk-menu"'
contiene "con los Ajustes (es la dueña)" "$TMP/p.html" 'id="tka-ajustes"'
contiene "la opción del menú «🔗 Achicar enlaces»" "$TMP/p.html" 'r=acortador'
get "r=avisos_clientes" "$TMP/a.html" > /dev/null
contiene "otra página interna trae el botón bajo las cajas (data-modo=\"barra\")" "$TMP/a.html" 'data-modo="barra"'
contiene "…con el CSRF del programa (campo csrf)" "$TMP/a.html" 'data-campo="csrf"'
no_contiene "el token del acortador nunca sale en la página" "$TMP/a.html" 'TokenDePrueba12345'
check "el botón va una sola vez" "1" "$(grep -o 'data-modo="barra"' "$TMP/a.html" | wc -l | tr -d ' ')"
TOKEN=$(csrf "$TMP/p.html")
check "POST sin CSRF → 403" "403" "$(post "$TMP/r.json" --data-urlencode "accion=achicar" --data-urlencode "url=https://tusalon.tukanec.com/reservar?s=salon-enlaces&servicio=corte-y-barba")"
check "…y responde JSON con ok=false (no una página)" "" "$(json "$TMP/r.json" ok)"
contiene "…con un error claro" "$TMP/r.json" '"ok":false'
check "POST con CSRF malo → 403" "403" "$(post "$TMP/r.json" --data-urlencode "csrf=malo" --data-urlencode "accion=achicar" --data-urlencode "url=https://tusalon.tukanec.com/reservar?s=salon-enlaces")"
check "POST con CSRF → 200" "200" "$(post "$TMP/r.json" --data-urlencode "csrf=$TOKEN" --data-urlencode "accion=achicar" --data-urlencode "url=https://tusalon.tukanec.com/reservar?s=salon-enlaces&servicio=corte-y-barba" --data-urlencode "dominio=ir.tukansoftware.com")"
check "…achica (ok=1)" "1" "$(json "$TMP/r.json" ok)"
check "…con 7 letras en ir.tukansoftware.com" "1" "$(json "$TMP/r.json" corto | grep -cE '^https://ir\.tukansoftware\.com/[a-z2-9]{7}$')"
check "el acortador falso recibió el enlace largo" "1" "$(grep -c 'salon-enlaces&servicio=corte-y-barba' "$TKA_FALSO_LOG")"
post "$TMP/r.json" --data-urlencode "csrf=$TOKEN" --data-urlencode "accion=texto" --data-urlencode "texto=Reserve aquí: https://tusalon.tukanec.com/reservar?s=salon-enlaces&promo=diciembre-2026" > /dev/null
check "el botón de las cajas de texto achica el texto" "1" "$(json "$TMP/r.json" cuantos)"
get "r=acortador" "$TMP/p.html" > /dev/null
contiene "el historial del salón muestra el enlace" "$TMP/p.html" 'corte-y-barba'
get "r=acortador&lang=en" "$TMP/p.html" > /dev/null
contiene "en inglés el menú dice «Shorten links»" "$TMP/p.html" 'Shorten links'
JAR="$TMP/c_sin"; get "r=login" "$TMP/p.html" > /dev/null
no_contiene "pantalla de entrar (sin sesión): sin botón" "$TMP/p.html" 'data-modo="barra"'
check "sin sesión, POST → no achica (va a entrar)" "302" "$(post "$TMP/r.json" --data-urlencode "accion=achicar" --data-urlencode "url=https://tusalon.tukanec.com/x/y/z/muy/larga/para/achicar")"

echo "3. Recepción y app de iPhone"
entrar recepcion@enlaces.test RecepClave2026
check "recepción abre la pantalla" "200" "$(get "r=acortador" "$TMP/p.html")"
contiene "recepción tiene la opción en el menú" "$TMP/p.html" 'r=acortador'
no_contiene "recepción no ve los Ajustes" "$TMP/p.html" 'id="tka-ajustes"'
entrar duena@enlaces.test ClaveDuena2026 "$UA_IOS"
check "app de iPhone: la pantalla se abre" "200" "$(get "r=acortador" "$TMP/p.html")"
contiene "app de iPhone: con el formulario" "$TMP/p.html" 'id="tka-form"'

echo "4. Módulo apagado"
entrar apagado@enlaces.test ClaveApagado2026
check "GET ?r=acortador → 403 (No está en tu plan)" "403" "$(get "r=acortador" "$TMP/p.html")"
no_contiene "sin la pantalla" "$TMP/p.html" 'id="tka-form"'
get "r=inicio" "$TMP/p.html" > /dev/null
no_contiene "sin la opción en el menú" "$TMP/p.html" 'r=acortador'
no_contiene "sin el botón bajo las cajas" "$TMP/p.html" 'data-modo="barra"'
TOKEN=$(csrf "$TMP/p.html")
N=$(wc -l < "$TKA_FALSO_LOG")
post "$TMP/r.json" --data-urlencode "csrf=$TOKEN" --data-urlencode "accion=achicar" --data-urlencode "url=https://tusalon.tukanec.com/apagado/no/debe/achicar/nada" > /dev/null
check "POST con el módulo apagado: no llama al acortador" "$N" "$(wc -l < "$TKA_FALSO_LOG")"

echo "5. Correos"
CORREOS=$(env $ENTORNO php -r '
    $_SESSION = ["usuario_id" => (int) $argv[1]]; define("TUKAN_SIN_SESION", 1); require "app/bootstrap.php"; require "tests/acortador_falso.php";
    $largo = "https://tusalon.tukanec.com/mi_cuenta?s=salon-enlaces&cita=12345&ver=detalles";
    $h = tukan_acortador_auto_html("<p>Su cita: <a href=\"$largo\">$largo</a></p>", "correo");
    echo (str_contains($h, "https://ir.tukansoftware.com/") && !str_contains($h, $largo)) ? "achicado" : "igual", " ";
    $m = TuSalon\CorreoDemo::mensaje(["usuario" => "duena@enlaces.test", "clave" => "ClaveSecreta2026", "enlace" => "https://tusalon.tukanec.com/?r=login&desde=demo-de-prueba", "hasta" => "2026-12-31", "contacto" => "Ana", "negocio" => "Salón"]);
    echo (str_contains($m["html"], "r=login&amp;desde=demo-de-prueba") || str_contains($m["html"], "r=login&desde=demo-de-prueba")) && !str_contains($m["html"] . $m["texto"], "ir.tukansoftware.com") ? "largo" : "achicado";
' "$(sql "SELECT id FROM usuarios WHERE email = 'duena@enlaces.test'")" 2>&1)
check "un correo con un enlace largo (tukan_acortador_auto_html) sale achicado; el de la demo con la contraseña NO" "achicado largo" "$CORREOS"

echo
if grep -qiE "fatal|warning|deprecated|notice" "$TMP/salon.log"; then echo "AVISOS DE PHP:"; grep -hiE "fatal|warning|deprecated|notice" "$TMP/salon.log" | sort | uniq -c | head; FALLAS=$((FALLAS+1)); else echo "Sin avisos de PHP en el registro del servidor."; fi
echo "Resultado: $OK correctas, $FALLAS fallidas"
psql -h 127.0.0.1 -U tusalon -d postgres -qc "DROP DATABASE IF EXISTS $DB" > /dev/null 2>&1
[ "$FALLAS" -eq 0 ] && echo "TODO BIEN" && exit 0
exit 1
