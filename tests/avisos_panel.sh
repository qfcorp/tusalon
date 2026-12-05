#!/usr/bin/env bash
# Uso: avisos_panel.sh PUERTO_PANEL DIR INST_ID PUERTO_PROGRAMA [PRODUCTO] -> deja DIR/datos/secreto y DIR/panel.pid. Levanta el Panel real de tukan-central (rama avisos-tukan) con un aviso de prueba.
C=${CENTRAL:-${TUKAN_CENTRAL_DIR:-$(cd "$(dirname "$0")/../.." && pwd)/tukan-central}}
P=$1; D=$2; I=$3; PP=$4; PROD=${5:-$3}; export PROD
mkdir -p "$D/datos"
export TUKAN_CENTRAL_DATOS="$D/datos" TUKAN_CENTRAL_URL="http://127.0.0.1:$P" TUKAN_CENTRAL_ENV=/no/existe TELEGRAM_BOT_TOKEN= TUKAN_CORREO_ENV=/no/existe
export TUKAN_CENTRAL_KEY=$(php -r "echo bin2hex(random_bytes(32));")
cd "$C"
php -r '
require getcwd() . "/app/bootstrap.php";
$ins = instancias();
$s = $ins->crear(["id" => $argv[1], "producto" => getenv("PROD"), "url" => "http://127.0.0.1:" . $argv[2], "nombre" => $argv[1]]);
file_put_contents(getenv("TUKAN_CENTRAL_DATOS") . "/secreto", $s);
$av = new Tukan\Avisos(db(), getenv("TUKAN_CENTRAL_DATOS") . "/img");
$av->crear(["titulo" => "AVISO DE PRUEBA", "texto" => "Hola administrador", "tipo" => "novedad", "destino" => "todos", "cuando" => "ahora"], $ins, ["id" => 1, "nombre" => "Dimitry"]);
' "$I" "$PP" || exit 1
nohup php -S "127.0.0.1:$P" -t public > "$D/panel.log" 2>&1 &
echo $! > "$D/panel.pid"
