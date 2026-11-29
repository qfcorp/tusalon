#!/usr/bin/env bash
# App de iPhone (App Store, regla 3.1.1 de Apple; 29 nov 2026): revisión ESTRICTA de todas las pantallas con «TukanIOS» y sin él
# (igual que TuGym y TuCondominio).
#  - Cuenta del revisor (deploy/demo_google.php crear con REVISOR_CLAVE: no se imprime; sin la variable, clave al azar que sale una vez).
#  - Recorre TODAS las pantallas (tests/prueba_app_iphone.py) como: revisor (salón de ejemplo), administrador, recepción, peluquero,
#    un salón en demo, uno con la Básica pagada (módulos que no tiene), uno vencido y el súper usuario de Tukán. En el iPhone: sin
#    precios, planes, contratar, mejorar, demo, Plux, pagos.tukanec, WhatsApp de ventas…; sin registro de negocios; con «Borrar mi
#    cuenta» y la privacidad. En la web todo sigue igual.
# Levanta su propia base (DB_IPHONE, por defecto tusalon_iphone_prueba) y su sitio (PUERTO, por defecto uno libre al azar).
# Uso: PGPASSWORD=prueba bash tests/prueba_app_iphone.sh      (o: bash tests/run_web.sh iphone)
set -u
export PGTZ=${PGTZ:-America/Guayaquil} TZ=America/Guayaquil
cd "$(dirname "$0")/.."
DB=${DB_IPHONE:-tusalon_iphone_prueba}   # base propia (no DB: run_web.sh exporta la suya)
export PGPASSWORD=${PGPASSWORD:-prueba}
PUERTO=${PUERTO:-$(php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); $n = stream_socket_get_name($s, false); echo substr($n, strrpos($n, ":") + 1);')}   # puerto libre al azar (otros sitios de prueba pueden estar corriendo)
BASE="http://127.0.0.1:$PUERTO"
TMP=$(mktemp -d)
OK=0; FALLAS=0
check() { if [ "$2" == "$3" ]; then OK=$((OK+1)); echo "  OK    $1"; else FALLAS=$((FALLAS+1)); echo "  FALLA $1 — esperado [$2], salió [$3]"; fi; }
sql() { psql -h 127.0.0.1 -U tusalon -d "$DB" -tAc "$1"; }

psql -h 127.0.0.1 -U tusalon -d postgres -qc "DROP DATABASE IF EXISTS $DB" > /dev/null 2>&1
psql -h 127.0.0.1 -U tusalon -d postgres -qc "CREATE DATABASE $DB" > /dev/null || { echo "No se pudo crear la base $DB"; exit 1; }
psql -h 127.0.0.1 -U tusalon -d "$DB" -q -v ON_ERROR_STOP=1 -f db/schema.sql > /dev/null 2>&1 || { echo "ERROR en schema.sql"; exit 1; }
export TUSALON_DB_NAME=$DB TUSALON_DB_USER=tusalon TUSALON_DB_PASS=$PGPASSWORD TUSALON_URL=$BASE TUSALON_UPLOADS=$TMP/uploads TUSALON_BORRADOS=$TMP/borrados
export TUKAN_IA_ENV="$TMP/no_existe_ia.env" TUKAN_CORREO_ENV="$TMP/no_existe_correo.env" GOOGLE_PLAY_ACTIVO=1
TUSALON_ADMIN_NOMBRE="Dimitry Fierro" TUSALON_ADMIN_EMAIL=dimitry@tukanec.com TUSALON_ADMIN_CLAVE=claveAdmin2026 php bin/crear_admin.php > /dev/null
php tests/demo_web.php "Salón Nuevo" "Dora Díaz" 0990000001 endemo@correo.ec claveSegura1 completa > /dev/null
php tests/demo_web.php "Salón Básico" "Bruno Básico" 0990000003 basica@correo.ec claveSegura1 basica "" pagado > /dev/null
php tests/demo_web.php "Salón Vencido" "Vera Vencida" 0990000002 vencido@correo.ec claveSegura1 completa "" pagado > /dev/null
sql "UPDATE salones SET activo_hasta = CURRENT_DATE - 30 WHERE nombre = 'Salón Vencido'" > /dev/null
php tests/demo_web.php "Salón Acceso Cerrado" "Tere Terminada" 0990000004 demofin@correo.ec claveSegura1 completa > /dev/null
sql "UPDATE salones SET prueba_hasta = CURRENT_DATE - 2 WHERE nombre = 'Salón Acceso Cerrado'" > /dev/null

echo "1. Cuenta del revisor: deploy/demo_google.php crear"
REVISOR_CLAVE=Revisoapp2026 php deploy/demo_google.php crear > "$TMP/rev1.txt" 2>&1; check "Con REVISOR_CLAVE termina bien" "0" "$?"
check "… y la clave NO se imprime" "0" "$(grep -c 'Revisoapp2026' "$TMP/rev1.txt")"
check "… dice que usa la clave de REVISOR_CLAVE" "1" "$(grep -c 'REVISOR_CLAVE' "$TMP/rev1.txt" | awk '{print ($1>0)?1:0}')"
check "… muestra el usuario revisor.google@tukanec.com" "1" "$(grep -c 'revisor.google@tukanec.com' "$TMP/rev1.txt" | awk '{print ($1>0)?1:0}')"
check "… la clave guardada es la de REVISOR_CLAVE" "1" "$(php -r '$h = $argv[1]; echo password_verify("Revisoapp2026", $h) ? 1 : 0;' "$(sql "SELECT password_hash FROM usuarios WHERE email = 'revisor.google@tukanec.com'")")"
REVISOR_CLAVE=corta php deploy/demo_google.php crear > "$TMP/rev2.txt" 2>&1
check "REVISOR_CLAVE de menos de 8 letras no se usa: sale una al azar" "1" "$(grep -cE 'Contrasena: [A-Za-z]+-[0-9]{6}' "$TMP/rev2.txt")"
php deploy/demo_google.php crear > "$TMP/rev3.txt" 2>&1; check "Sin REVISOR_CLAVE termina bien" "0" "$?"
CL=$(grep -oE 'Contrasena: [^ ]+' "$TMP/rev3.txt" | head -1 | sed 's/Contrasena: //')
check "… la clave al azar sale una sola vez" "1" "$(grep -c -- "$CL" "$TMP/rev3.txt")"
check "… y sirve" "1" "$(php -r '$h = $argv[1]; echo password_verify($argv[2], $h) ? 1 : 0;' "$(sql "SELECT password_hash FROM usuarios WHERE email = 'revisor.google@tukanec.com'")" "$CL")"
REVISOR_CLAVE=Revisoapp2026 php deploy/demo_google.php crear > /dev/null 2>&1
check "Un solo salón del revisor (se vuelve a crear, no se duplica)" "1" "$(sql "SELECT count(*) FROM usuarios WHERE email = 'revisor.google@tukanec.com'")"
check "El salón del revisor está activo y sin prueba" "activo|" "$(sql "SELECT s.estado || '|' || coalesce(s.prueba_hasta::text, '') FROM salones s JOIN usuarios u ON u.salon_id = s.id WHERE u.email = 'revisor.google@tukanec.com'")"
check "El teléfono del salón del revisor no es el de Tukán" "0" "$(sql "SELECT count(*) FROM salones s JOIN usuarios u ON u.salon_id = s.id WHERE u.email = 'revisor.google@tukanec.com' AND s.telefono LIKE '%983662181%'")"

# Equipo del salón del revisor con su propio usuario: administrador, recepción y un peluquero (cada rol ve otras pantallas)
SID=$(sql "SELECT salon_id FROM usuarios WHERE email = 'revisor.google@tukanec.com'")
H=$(php -r 'echo password_hash("claveSegura1", PASSWORD_DEFAULT);')
PRO=$(sql "SELECT id FROM profesionales WHERE salon_id = $SID AND activo ORDER BY id LIMIT 1")
sql "INSERT INTO usuarios (salon_id, profesional_id, nombre, email, password_hash, rol) VALUES
     ($SID, NULL, 'Ana Administradora', 'admin@correo.ec', '$H', 'admin'),
     ($SID, NULL, 'Rita Recepción', 'recepcion@correo.ec', '$H', 'recepcion'),
     ($SID, $PRO, 'Pedro Peluquero', 'peluquero@correo.ec', '$H', 'profesional')" > /dev/null

PEDIDOS0=$(sql "SELECT count(*) FROM pedidos_demo")
# Preguntas frecuentes de la Ayuda: una habla del precio del plan (no debe verse en el iPhone) y otra de cómo usar el sistema
sql "INSERT INTO tukan_ia_faq (pregunta, pregunta_normalizada, respuesta, origen, aprobada) VALUES
     ('¿Cuánto cuesta el plan Completo?', 'cuanto cuesta el plan completo', 'El plan Completo cuesta \$45 al mes.', 'manual', 1),
     ('¿Cómo agendo una cita?', 'como agendo una cita', 'Toca Agenda y luego Nueva cita.', 'manual', 1)" > /dev/null

php -S "127.0.0.1:$PUERTO" -t public tests/router.php > "$TMP/servidor.log" 2>&1 &
PID=$!
trap 'kill $PID 2>/dev/null; rm -rf "$TMP"' EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/?r=login" && break; sleep 0.1; done
kill -0 $PID 2>/dev/null || { echo "No arrancó el sitio de prueba en el puerto $PUERTO (¿ocupado?)"; cat "$TMP/servidor.log"; exit 1; }

cat > "$TMP/config.json" <<JSON
{
  "base": "$BASE",
  "max": 500,
  "pantallas_software": ["completa", "prueba_terminada", "no_en_plan", "ayuda"],
  "excepciones": [
    "Mi plan", "Tu plan", "Salón de Ejemplo Tukán", "Servicios y precios", "cambiar el precio", "Tarjeta Payphone Plux", "Tarjeta con Payphone",
    "precio al cliente", "Planes vendidos", "d[oó]lares fijos",
    "Paga \\\\\$[0-9.,]+ (al mes|por semana|por quincena|por d[ií]a|al d[ií]a|a la semana) · cobra",
    "(Valor|Total|Monto) \\\\(USD\\\\)",
    "\\\\bPrecio\\\\b(?=\\\\s*(\\\\(\\\\\$\\\\)|Te toca|Costo|Stock|Duraci|\\\\\$))",
    "data-plan-[a-z]+"
  ],
  "excepciones_literales": [],
  "ayuda": {"cuenta": 0, "pregunta": "¿Cuánto cuesta el plan Completo y cómo lo pago?", "neutra": "Esa información no está disponible en la app."},
  "publicas": {"extra": []},
  "cuentas": [
    {"nombre": "Revisor de Apple/Google (salón de ejemplo)", "correo": "revisor.google@tukanec.com", "clave": "Revisoapp2026", "marca_sesion": "Ejemplo",
     "minimo": 20, "ios_debe": {"/?r=completa": "Mi plan"}, "web_debe": {"/?r=inicio": "r=completa", "/?r=completa": "\\\\\$[0-9]"}},
    {"nombre": "Administrador", "correo": "admin@correo.ec", "clave": "claveSegura1", "marca_sesion": "Ana", "minimo": 15, "web": false},
    {"nombre": "Recepción", "correo": "recepcion@correo.ec", "clave": "claveSegura1", "marca_sesion": "Rita", "minimo": 3, "web": false},
    {"nombre": "Peluquero", "correo": "peluquero@correo.ec", "clave": "claveSegura1", "marca_sesion": "Pedro", "inicio": "/?r=mi_portal", "minimo": 2, "web": false},
    {"nombre": "Salón en demo", "correo": "endemo@correo.ec", "clave": "claveSegura1", "marca_sesion": "Dora", "minimo": 10,
     "web_debe": {"/?r=inicio": "Demo"}},
    {"nombre": "Salón con la Básica pagada (módulos que no tiene)", "correo": "basica@correo.ec", "clave": "claveSegura1", "marca_sesion": "Bruno", "minimo": 8,
     "extra": ["/?r=inventario", "/?r=paquetes", "/?r=puntos", "/?r=tarjetas", "/?r=reporte", "/?r=gastos", "/?r=recepcion", "/?r=asistente", "/?r=fotos", "/?r=tufactura"],
     "web_debe": {"/?r=completa": "\\\\\$[0-9]"}},
    {"nombre": "Salón con el plan vencido", "correo": "vencido@correo.ec", "clave": "claveSegura1", "inicio": "/?r=prueba_terminada", "minimo": 1,
     "ios_debe": {"/?r=prueba_terminada": "venci"}, "web_debe": {"/?r=prueba_terminada": "wa\\\\.me/"}},
    {"nombre": "Salón con la demo terminada", "correo": "demofin@correo.ec", "clave": "claveSegura1", "inicio": "/?r=prueba_terminada", "minimo": 1,
     "ios_debe": {"/?r=prueba_terminada": "Tu acceso terminó"}, "web_debe": {"/?r=prueba_terminada": "demo"}},
    {"nombre": "Súper usuario de Tukán (panel)", "correo": "dimitry@tukanec.com", "clave": "claveAdmin2026", "login": "admin_entrar", "inicio": "/?r=admin",
     "marca_sesion": "admin_salir", "minimo": 5, "menu_legal": false, "extra": ["/?r=admin_planes", "/?r=admin_nuevo", "/?r=admin_demo_correo"],
     "ios_debe": {"/?r=admin_planes": "Esta pantalla no está disponible en la app.", "/?r=admin_faq&filtro=manual": "agendo una cita"},
     "web_debe": {"/?r=admin_planes": "\\\\\$[0-9]", "/?r=admin": "Planes y precios", "/?r=admin_faq&filtro=manual": "cuesta el plan Completo"}}
  ]
}
JSON
python3 -c "import json,sys; json.load(open(sys.argv[1]))" "$TMP/config.json" || { echo "config.json mal armado"; exit 1; }
python3 tests/prueba_app_iphone.py "$TMP/config.json" | tee "$TMP/py.txt"
RC=${PIPESTATUS[0]}
check "Recorrido estricto de todas las pantallas (prueba_app_iphone.py)" "0" "$RC"
check "Desde el iPhone no se creó ningún pedido de demo (registro)" "$PEDIDOS0" "$(sql "SELECT count(*) FROM pedidos_demo")"
PY_OK=$(grep -oE 'Resultado: [0-9]+ bien' "$TMP/py.txt" | grep -oE '[0-9]+'); OK=$((OK + ${PY_OK:-0}))

echo
if grep -qiE "fatal|warning|deprecated|notice" "$TMP/servidor.log"; then
  FALLAS=$((FALLAS+1)); echo "  FALLA avisos de PHP:"; grep -iE "fatal|warning|deprecated|notice" "$TMP/servidor.log" | sort | uniq -c | head -20
fi
echo "prueba_app_iphone: $OK bien, $FALLAS con falla"
[ "$FALLAS" -eq 0 ]
