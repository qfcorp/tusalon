#!/usr/bin/env bash
# Avisos de Tukán en TuSalón, de punta a punta con un navegador de verdad (Chromium con Playwright) y un Panel Tukán Central DE PRUEBA
# (el de ../tukan-central, con "php -S"; sin internet). Comprueba: la ventana al entrar (una por día), la campanita, la franja, el urgente,
# quién NO los ve (peluquero, sin sesión, salón de ejemplo de Google, app de iPhone, súper usuario mirando un salón), el módulo «avisos_tukan»
# apagado y el Panel caído.
# Uso: PGPASSWORD=prueba bash tests/prueba_web_avisos.sh [carpeta de capturas]
# Variables: TUKAN_CENTRAL_DIR (carpeta de tukan-central, por defecto ../tukan-central), DB (base de prueba, se borra).
set -u
export PGTZ=${PGTZ:-America/Guayaquil}
cd "$(dirname "$0")/.."
RAIZ=$(pwd)
CENTRAL=${TUKAN_CENTRAL_DIR:-$RAIZ/../tukan-central}
[ -f "$CENTRAL/compartido/tukan_avisos.php" ] || { echo "No encuentro tukan-central en $CENTRAL (TUKAN_CENTRAL_DIR=...)"; exit 1; }
CENTRAL=$(cd "$CENTRAL" && pwd)
DB=${DB:-tusalon_avisos_prueba}
export PGPASSWORD=${PGPASSWORD:-prueba}
TMP=$(mktemp -d)
CAPTURAS="${1:-$TMP/capturas}"; mkdir -p "$CAPTURAS"
libre() { php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); $n = stream_socket_get_name($s, false); echo substr($n, strrpos($n, ":") + 1);'; }
PC=$(libre); PF=$(libre)
PIDS=()
trap 'for p in "${PIDS[@]}"; do kill "$p" 2>/dev/null; done; rm -rf "$TMP"' EXIT
esperar() { for _ in $(seq 1 60); do curl -s -o /dev/null "$1" && return 0; sleep 0.1; done; echo "No arrancó $1"; return 1; }
sql() { psql -h 127.0.0.1 -U tusalon -d "$DB" -tAc "$1"; }

# --- TuSalón: base nueva, dos salones reales (plan Completa pagado), el salón de ejemplo del revisor de Google, un administrador y un peluquero
psql -h 127.0.0.1 -U tusalon -d postgres -qc "DROP DATABASE IF EXISTS $DB" > /dev/null 2>&1
psql -h 127.0.0.1 -U tusalon -d postgres -qc "CREATE DATABASE $DB" > /dev/null || { echo "ERROR: no se pudo crear la base $DB"; exit 1; }
psql -h 127.0.0.1 -U tusalon -d "$DB" -q -v ON_ERROR_STOP=1 -f db/schema.sql > /dev/null || { echo "ERROR en schema.sql"; exit 1; }
ENTORNO="TUSALON_DB_NAME=$DB TUSALON_DB_USER=tusalon TUSALON_DB_PASS=$PGPASSWORD TUSALON_UPLOADS=$TMP/uploads TUSALON_BORRADOS=$TMP/borrados TUSALON_AVISOS=$TMP/avisos TUSALON_URL=http://127.0.0.1:$PF
         TELEGRAM_BOT_TOKEN=123:prueba TUKAN_SOLO_CENTRAL=0 TUKAN_IA_ENV=/no/existe TUKAN_CORREO_ENV=/no/existe"
alta() { env $ENTORNO php tests/demo_web.php "$@"; }
N1=$(alta "Salón Real Uno" "Dueña Uno" 0990000001 duena@salon.test ClaveDuena2026 completa "" pagado)
N2=$(alta "Salón Real Dos" "Beto Dos" 0990000002 beto@salon.test ClaveBeto2026 completa "" pagado)
NE=$(alta "Salón de Ejemplo Tukán" "Revisor" 0990000003 revisor.google@tukanec.com ClaveRevisor2026 completa "" pagado)
env $ENTORNO php -r 'define("RAIZ", getcwd()); spl_autoload_register(fn($c) => is_file($f = "src/" . substr($c, 8) . ".php") ? require $f : null);
    $db = TuSalon\Db::conectar();
    $d1 = (int) $db->query("SELECT id FROM usuarios WHERE email = \x27duena@salon.test\x27")->fetchColumn();
    $a = new TuSalon\Administradores($db);
    $a->crear((int) $argv[1], ["id" => $d1, "rol" => "dueno", "salon_id" => (int) $argv[1]], "Ana Administradora", "admin@salon.test", "AdminClave2026", "admin");
    $a->crear((int) $argv[1], ["id" => $d1, "rol" => "dueno", "salon_id" => (int) $argv[1]], "Rosa Recepción", "recepcion@salon.test", "RecepClave2026", "recepcion");
    $db->prepare("INSERT INTO superadmins (nombre, email, password_hash) VALUES (?,?,?)")->execute(["Dimitry", "super@tukan.prueba", password_hash("SuperClave2026", PASSWORD_DEFAULT)]);' "$N1" || { echo "ERROR preparando TuSalón"; exit 1; }
UID1=$(sql "SELECT id FROM usuarios WHERE email='duena@salon.test'"); UIDA=$(sql "SELECT id FROM usuarios WHERE email='admin@salon.test'"); UID2=$(sql "SELECT id FROM usuarios WHERE email='beto@salon.test'")

# --- Panel Tukán Central de prueba: el programa «tusalon» con sus dos salones y los avisos de siempre
export TUKAN_CENTRAL_DATOS="$TMP/central" TUKAN_CENTRAL_ENV=/no/existe TELEGRAM_BOT_TOKEN=
TUKAN_CENTRAL_KEY=$(php -r "echo bin2hex(random_bytes(32));"); export TUKAN_CENTRAL_KEY
( cd "$CENTRAL" && php tests/avisos_preparar_central.php tusalon "$N1,$N2" completa ) > "$TMP/central.txt" || { echo "ERROR preparando el Panel de prueba"; cat "$TMP/central.txt"; exit 1; }
SECRETO=$(sed -n 1p "$TMP/central.txt")
( cd "$CENTRAL" && TUKAN_CENTRAL_URL="http://127.0.0.1:$PC" exec php -S "127.0.0.1:$PC" -t public ) > "$TMP/central.log" 2>&1 & PIDS+=($!)
CENTRAL_PID=$!
esperar "http://127.0.0.1:$PC/" || exit 1

# --- TuSalón con el conector al Panel de prueba
env $ENTORNO TUKAN_CENTRAL_ID=tusalon TUKAN_CENTRAL_SECRET="$SECRETO" TUKAN_CENTRAL_URL="http://127.0.0.1:$PC" \
  php -S "127.0.0.1:$PF" -t public tests/router.php > "$TMP/salon.log" 2>&1 & PIDS+=($!)
esperar "http://127.0.0.1:$PF/?r=login" || exit 1

echo "== php src/tukan_avisos.php probar"
printf 'TUKAN_CENTRAL_ID=tusalon\nTUKAN_CENTRAL_SECRET=%s\nTUKAN_CENTRAL_URL=http://127.0.0.1:%s\n' "$SECRETO" "$PC" > "$TMP/prueba.env"
php src/tukan_avisos.php probar "$TMP/prueba.env" "$N1" | tail -4

export BASE="http://127.0.0.1:$PF" AVISOS_DIR="$TMP/avisos" SALIDA="$CAPTURAS" CENTRAL_DB="$TMP/central/central.sqlite" CENTRAL_PID="$CENTRAL_PID" PREFIJO=salon
export ESC=$(php -r 'echo json_encode([
  "login" => ["ruta" => "/?r=login", "email" => "#email", "clave" => "#clave", "enviar" => "button[type=submit]"],
  "home" => "/?r=inicio", "otra" => "/?r=agenda", "en" => "/?r=inicio&lang=en", "barra" => ".tk-usuario", "contenido" => ".tk-contenido",
  "duena" => ["email" => "duena@salon.test", "clave" => "ClaveDuena2026", "ref" => $argv[1], "uid" => $argv[3]],
  "admin" => ["email" => "admin@salon.test", "clave" => "AdminClave2026", "ref" => $argv[1], "uid" => $argv[4]],
  "otro" => ["email" => "beto@salon.test", "clave" => "ClaveBeto2026", "ref" => $argv[2], "uid" => $argv[5]],
  "no_admin" => [["nombre" => "Recepción", "email" => "recepcion@salon.test", "clave" => "RecepClave2026"]],
  "ejemplo" => ["email" => "revisor.google@tukanec.com", "clave" => "ClaveRevisor2026"],
  "ios" => true,
  "super" => ["ruta_login" => "/?r=admin_entrar", "email" => "super@tukan.prueba", "clave" => "SuperClave2026", "ir" => "/?r=admin_salon&id=" . $argv[1], "boton" => "form[action*=admin_ver] button", "franja" => ".franja-admin"],
  "apagar" => "psql -h 127.0.0.1 -U tusalon -d " . $argv[6] . " -qc \"UPDATE salones SET modulos_quitados = \x27avisos_tukan\x27 WHERE id = " . $argv[1] . "\"",
  "encender" => "psql -h 127.0.0.1 -U tusalon -d " . $argv[6] . " -qc \"UPDATE salones SET modulos_quitados = \x27\x27 WHERE id = " . $argv[1] . "\"",
]);' "$N1" "$N2" "$UID1" "$UIDA" "$UID2" "$DB")
python3 tests/prueba_web_avisos.py
RES=$?
if grep -qiE "fatal|warning|deprecated|notice" "$TMP/salon.log"; then echo "AVISOS DE PHP:"; grep -hiE "fatal|warning|deprecated|notice" "$TMP/salon.log" | sort | uniq -c | head; RES=1; else echo "Sin avisos de PHP."; fi
[ $RES -ne 0 ] && { echo "--- salon.log"; tail -15 "$TMP/salon.log"; echo "--- central.log"; tail -10 "$TMP/central.log"; }
exit $RES
