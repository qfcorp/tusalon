#!/usr/bin/env bash
# Pantallas de los módulos del 19 dic 2026, de punta a punta por HTTP (lo corre tests/run_web.sh):
#   - 🚫 Cobro por no venir: política (Faltas y multas), texto al reservar y en el enlace de la cita, «No asistió» con multa,
#     cancelar tarde con el enlace aceptando la multa, aviso y cobro de la multa en la próxima visita, ficha y reporte.
#   - ⏳ Lista de espera: el cliente se anota desde la página de reservas, la cita que se libera muestra a quién avisar, «Avisar»
#     deja el WhatsApp de un toque con el enlace, el cliente toma el turno con su enlace (y queda la cita), limpiar la lista.
#   - Con los módulos apagados: «No está en tu plan», sin menú y la página pública no está disponible.
# Uso suelto: BASE=http://127.0.0.1:8099 DB=tusalon_web_prueba bash tests/prueba_web_lista_espera_multas.sh
set -u
cd "$(dirname "$0")/.."
BASE=${BASE:-http://127.0.0.1:8099}
DB=${DB:-tusalon_web_prueba}
export PGPASSWORD=${PGPASSWORD:-prueba}
export TZ=America/Guayaquil
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
JAR="$TMP/cookies"
OK=0; FALLAS=0
sql() { psql -h 127.0.0.1 -U tusalon -d "$DB" -tAc "$1"; }
check() { if [ "$2" == "$3" ]; then OK=$((OK+1)); echo "  OK    $1"; else FALLAS=$((FALLAS+1)); echo "  FALLA $1 — esperado [$2], salió [$3]"; fi; }
contiene() { if grep -q -- "$3" "$2"; then OK=$((OK+1)); echo "  OK    $1"; else FALLAS=$((FALLAS+1)); echo "  FALLA $1 — no aparece [$3]"; fi; }
no_contiene() { if grep -qi -- "$3" "$2"; then FALLAS=$((FALLAS+1)); echo "  FALLA $1 — aparece [$3]"; else OK=$((OK+1)); echo "  OK    $1"; fi; }
get() { curl -s -b "$JAR" -c "$JAR" -o "$TMP/pag.html" -w "%{http_code}" "$BASE/?$1"; }
csrf() { grep -o 'name="csrf" value="[^"]*"' "$TMP/pag.html" | head -1 | sed 's/.*value="//;s/"$//'; }
token() { get "$1" > /dev/null; local t; t=$(csrf); if [ -z "$t" ]; then get "r=login" > /dev/null; t=$(csrf); fi; echo "$t"; }
post() { local ruta=$1; shift; local t; t=$(token "$ruta")
  curl -s -b "$JAR" -c "$JAR" -o "$TMP/post.html" -w "%{http_code} %{redirect_url}" --data-urlencode "csrf=$t" "$@" "$BASE/?$ruta"; }
seguir() { get "${1#*\?}" > /dev/null; }
registrar() { # salón plan [pagado] -> SID, EMAIL y la sesión del dueño en un JAR nuevo
  JAR="$TMP/c_$RANDOM$RANDOM"
  EMAIL="d$RANDOM$RANDOM@prueba.ec"
  TUSALON_DB_NAME=$DB TUSALON_DB_USER=tusalon TUSALON_DB_PASS=$PGPASSWORD php tests/demo_web.php "$1" "Dueña Prueba" 0990002222 "$EMAIL" claveSegura1 "$2" "" "${3:-}" > /dev/null
  post "r=login" --data-urlencode "email=$EMAIL" -d clave=claveSegura1 > /dev/null
  SID=$(sql "SELECT salon_id FROM usuarios WHERE email='$EMAIL'")
}
# Un día de trabajo (lunes a sábado) dentro de 3 a 9 días
D=$(php -r '$d=new DateTimeImmutable("today +3 days"); while((int)$d->format("w")===0) $d=$d->modify("+1 day"); echo $d->format("Y-m-d");')
nueva_cita() { # cliente inicio(AAAA-MM-DD HH:MM) -> id
  local id; id=$(sql "INSERT INTO citas (salon_id, cliente_id, profesional_id, inicio, fin) VALUES ($SID, $1, $PROF, '$2', '$2'::timestamp + interval '30 minutes') RETURNING id" | head -1)
  sql "INSERT INTO cita_servicios (cita_id, servicio_id, precio) VALUES ($id, $CORTE, 6)" > /dev/null; echo "$id"; }

echo "1. Los dos módulos en el menú y la política"
registrar "Barbería Espera Web" completa
SLUG=$(sql "SELECT slug FROM salones WHERE id=$SID")
PROF=$(sql "SELECT id FROM profesionales WHERE salon_id=$SID LIMIT 1")
CORTE=$(sql "SELECT id FROM servicios WHERE salon_id=$SID AND nombre='Corte de caballero'")
sql "UPDATE salones SET anticipacion_minutos = 0 WHERE id=$SID" > /dev/null
get "r=inicio" > /dev/null
contiene "Menú: ⏳ Lista de espera" "$TMP/pag.html" "Lista de espera"
contiene "Menú: 🚫 Faltas y multas" "$TMP/pag.html" "Faltas y multas"
check "Faltas y multas abre" "200" "$(get "r=multas")"
contiene "Sin multa: los clientes no ven ninguna política" "$TMP/pag.html" "Sin multa: tus clientes no ven ninguna política"
r=$(post "r=multas" -d accion=guardar -d horas_cancelacion=2 -d multa_tipo=fijo -d multa_valor=5 -d multa_cancela_tarde=1 --data-urlencode "multa_texto=Si tienes una emergencia, escríbenos.")
check "Guardar la política redirige" "302" "${r%% *}"
seguir "${r#* }"
contiene "… y avisa «Política guardada»" "$TMP/pag.html" "Política guardada"
contiene "Así la ven tus clientes" "$TMP/pag.html" "Puedes cancelar sin multa hasta 2 horas antes de tu cita. Si no llegas o cancelas después, se cobra \$5,00."
check "Guardado en el salón" "fijo|5.00|true|2" "$(sql "SELECT multa_tipo||'|'||multa_valor||'|'||multa_cancela_tarde||'|'||horas_cancelacion FROM salones WHERE id=$SID")"
r=$(post "r=multas" -d accion=guardar -d horas_cancelacion=2 -d multa_tipo=porcentaje -d multa_valor=150)
contiene "Porcentaje de más de 100: error en la pantalla" "$TMP/post.html" "entre 0 % y 100 %"

echo "2. El cliente ve la política al reservar y se anota en la lista de espera"
DUENO_JAR=$JAR
JAR="$TMP/c_cliente"
check "Página de reservas" "200" "$(get "r=reservar&s=$SLUG")"
contiene "La política se ve antes de reservar" "$TMP/pag.html" "data-politica"
contiene "… con el plazo y la multa" "$TMP/pag.html" "se cobra \$5,00"
contiene "Enlace «Anótate en la lista de espera»" "$TMP/pag.html" "r=espera&amp;s=$SLUG"
check "Página para anotarse" "200" "$(get "r=espera&s=$SLUG")"
contiene "… con su formulario" "$TMP/pag.html" "Anotarme en la lista de espera"
r=$(post "r=espera&s=$SLUG" --data-urlencode "nombre=Carla Web" -d telefono=0994440000 -d fecha=$D -d servicio_id=$CORTE -d desde=10:00 -d hasta=10:30)
contiene "Sin aceptar la privacidad no se anota" "$TMP/post.html" "acepta la política de privacidad"
r=$(post "r=espera&s=$SLUG" --data-urlencode "nombre=Carla Web" -d telefono=0994440000 -d fecha=$D -d servicio_id=$CORTE -d desde=10:00 -d hasta=10:30 -d acepta_privacidad=1)
check "Anotarse redirige a su enlace" "302" "${r%% *}"
TOK_CARLA=$(sql "SELECT token FROM lista_espera WHERE salon_id=$SID AND nombre='Carla Web'")
check "Queda en la lista, en línea" "esperando|online|0994440000" "$(sql "SELECT estado||'|'||origen||'|'||telefono FROM lista_espera WHERE token='$TOK_CARLA'")"
seguir "${r#* }"
contiene "Su enlace: «Quedaste en la lista de espera»" "$TMP/pag.html" "Quedaste en la lista de espera"
contiene "… y puede salir de la lista" "$TMP/pag.html" "salir de la lista"
check "Enlace inventado: 404" "404" "$(get "r=espera&t=0123456789abcdef0123456789abcdef")"

echo "3. No vino: multa, y la hora libre se ofrece a la lista de espera"
JAR=$DUENO_JAR
ANA=$(sql "INSERT INTO clientes (salon_id, nombre, telefono) VALUES ($SID, 'Ana Web', '0991110000') RETURNING id" | head -1)
C1=$(nueva_cita "$ANA" "$D 10:00")
get "r=lista_espera" > /dev/null
contiene "Lista de espera: Carla está esperando" "$TMP/pag.html" "Carla Web"
contiene "… todavía sin hora que le sirva" "$TMP/pag.html" "Todavía no hay una hora libre que le sirva"
get "r=cita&id=$C1" > /dev/null
contiene "La cita ofrece «Canceló tarde» con la multa" "$TMP/pag.html" "Canceló tarde (multa \$5,00)"
r=$(post "r=cita&id=$C1" -d estado=no_asistio)
seguir "${r#* }"
contiene "«No asistió» avisa la multa" "$TMP/pag.html" "Multa de \$5,00: por cobrar en su próxima visita."
check "Multa pendiente en la base" "no_vino|5.00|pendiente" "$(sql "SELECT motivo||'|'||pendiente||'|'||estado FROM multas WHERE cita_id=$C1")"
contiene "La cita muestra quién de la lista puede tomar la hora" "$TMP/pag.html" "data-lista-espera-cita"
contiene "… con el botón para avisar a Carla" "$TMP/pag.html" "Avisar a Carla Web · 10:00"
ESP=$(sql "SELECT id FROM lista_espera WHERE token='$TOK_CARLA'")
r=$(post "r=lista_espera" -d accion=avisar -d espera=$ESP -d profesional=$PROF -d hora=10:00)
check "Avisar redirige a la lista" "302" "${r%% *}"
seguir "${r#* }"
contiene "Queda avisada, con el WhatsApp de un toque" "$TMP/pag.html" "data-wa-espera"
contiene "… al celular de Carla" "$TMP/pag.html" "https://wa.me/593994440000?text="
contiene "… con su enlace para tomar el turno" "$TMP/pag.html" "r%3Despera%26t%3D$TOK_CARLA"
check "Oferta guardada" "avisado|$D 10:00:00" "$(sql "SELECT estado||'|'||oferta_inicio FROM lista_espera WHERE id=$ESP")"

echo "4. Carla toma el turno con su enlace"
JAR="$TMP/c_cliente"
get "r=espera&t=$TOK_CARLA" > /dev/null
contiene "Su enlace: «Se liberó una hora para ti»" "$TMP/pag.html" "Se liberó una hora para ti"
r=$(post "r=espera&t=$TOK_CARLA" -d accion=tomar)
check "Tomar el turno lleva a su cita" "302" "${r%% *}"
case "${r#* }" in *"r=confirmar&t="*) check "… al enlace de su cita nueva" "si" "si";; *) check "… al enlace de su cita nueva" "si" "${r#* }";; esac
seguir "${r#* }"
contiene "«La hora es tuya»" "$TMP/pag.html" "La hora es tuya"
check "Cita reservada a las 10:00 y Carla con ficha" "reservada|Carla Web" "$(sql "SELECT c.estado||'|'||cl.nombre FROM lista_espera e JOIN citas c ON c.id=e.cita_id JOIN clientes cl ON cl.id=c.cliente_id WHERE e.id=$ESP")"
check "En la lista: tomó el turno" "tomo" "$(sql "SELECT estado FROM lista_espera WHERE id=$ESP")"
r=$(post "r=espera&t=$TOK_CARLA" -d accion=tomar)
seguir "${r#* }"
contiene "Volver a tomar: «Ya tomaste tu turno»" "$TMP/pag.html" "Ya tomaste tu turno"

echo "5. Ana vuelve: aviso de la multa al cobrar y se cobra con su visita"
JAR=$DUENO_JAR
get "r=cliente&id=$ANA" > /dev/null
contiene "La ficha dice que debe la multa" "$TMP/pag.html" "debe \$5,00"
C2=$(sql "INSERT INTO citas (salon_id, cliente_id, profesional_id, inicio, fin) VALUES ($SID, $ANA, $PROF, now() - interval '1 hour', now() - interval '30 minutes') RETURNING id" | head -1)
sql "INSERT INTO cita_servicios (cita_id, servicio_id, precio) VALUES ($C2, $CORTE, 6)" > /dev/null
get "r=cobrar&cita=$C2" > /dev/null
contiene "Cobrar avisa la multa pendiente" "$TMP/pag.html" "tiene una multa pendiente"
contiene "… con la casilla marcada para cobrarla" "$TMP/pag.html" 'name="cobrar_multas" value="1" checked'
r=$(post "r=cobrar&cita=$C2" -d cita=$C2 -d profesional_id=$PROF -d "servicio[]=$CORTE" -d "precio[$CORTE]=6" -d metodo_pago=efectivo -d cobrado_por=local -d propina=0 -d cobrar_multas=1)
check "Cobro registrado" "302" "${r%% *}"
seguir "${r#* }"
contiene "El aviso dice que se cobró la multa" "$TMP/pag.html" "También se cobró la multa pendiente de \$5,00"
check "Multa cobrada y en la caja de hoy" "cobrada|5.00" "$(sql "SELECT m.estado||'|'||i.monto FROM multas m JOIN ingresos i ON i.id=m.ingreso_id WHERE m.cita_id=$C1")"
contiene "La caja muestra el ingreso de la multa" "$TMP/pag.html" "Multa de Ana Web"

echo "6. Cancelar tarde con el enlace de la cita"
BETO=$(sql "INSERT INTO clientes (salon_id, nombre, telefono) VALUES ($SID, 'Beto Web', '0992220000') RETURNING id" | head -1)
C3=$(sql "INSERT INTO citas (salon_id, cliente_id, profesional_id, inicio, fin) VALUES ($SID, $BETO, $PROF, date_trunc('minute', now()) + interval '1 hour', date_trunc('minute', now()) + interval '90 minutes') RETURNING id" | head -1)
sql "INSERT INTO cita_servicios (cita_id, servicio_id, precio) VALUES ($C3, $CORTE, 6)" > /dev/null
TOK3=$(sql "SELECT token FROM citas WHERE id=$C3")
JAR="$TMP/c_beto"
get "r=confirmar&t=$TOK3" > /dev/null
contiene "Fuera del plazo: «Cancelar con multa»" "$TMP/pag.html" "Cancelar con multa (\$5,00)"
contiene "… con la política del salón" "$TMP/pag.html" "data-politica"
r=$(post "r=confirmar&t=$TOK3" -d accion=cancelar)
check "Sin aceptar la multa no se cancela" "reservada" "$(sql "SELECT estado FROM citas WHERE id=$C3")"
r=$(post "r=confirmar&t=$TOK3" -d accion=cancelar_con_multa)
seguir "${r#* }"
contiene "Cancelada, con el aviso de la multa" "$TMP/pag.html" "se aplica la multa por cancelar tarde"
check "Cancelada por el cliente con multa por cancelar tarde" "cancelada|cliente|cancelo_tarde|5.00" "$(sql "SELECT c.estado||'|'||c.cancelada_por||'|'||m.motivo||'|'||m.pendiente FROM citas c JOIN multas m ON m.cita_id=c.id WHERE c.id=$C3")"

echo "7. Reporte de faltas y multas"
JAR=$DUENO_JAR
MES=${D:0:7}
get "r=multas&mes=$MES" > /dev/null
contiene "El reporte lista a Ana (no vino)" "$TMP/pag.html" "Ana Web</a> · No vino"
get "r=multas&mes=$(date +%Y-%m)" > /dev/null
contiene "El reporte del mes de hoy lista a Beto (canceló tarde)" "$TMP/pag.html" "Beto Web</a> · Canceló tarde"
MID=$(sql "SELECT id FROM multas WHERE cita_id=$C3")
r=$(post "r=multas&mes=$(date +%Y-%m)" -d accion=perdonar -d multa=$MID)
check "El dueño perdona la multa de Beto" "perdonada" "$(sql "SELECT estado FROM multas WHERE id=$MID")"

echo "8. Limpiar la lista"
sql "INSERT INTO lista_espera (salon_id, nombre, fecha, servicio_id, token) VALUES ($SID, 'Día Pasado', current_date - 3, $CORTE, md5(random()::text))" > /dev/null
r=$(post "r=lista_espera" -d accion=limpiar)
seguir "${r#* }"
contiene "Limpiar avisa cuántas borró" "$TMP/pag.html" "se borraron 2"
check "Ya no quedan cerradas" "0" "$(sql "SELECT count(*) FROM lista_espera WHERE salon_id=$SID")"

echo "9. Con los módulos apagados"
registrar "Salón Sin Espera Web" basica pagado
SLUG2=$(sql "SELECT slug FROM salones WHERE id=$SID")
get "r=inicio" > /dev/null
no_contiene "Sin menú de Lista de espera" "$TMP/pag.html" "lista_espera"
no_contiene "Sin menú de Faltas y multas" "$TMP/pag.html" "r=multas"
check "Lista de espera: no está en tu plan (403)" "403" "$(get "r=lista_espera")"
contiene "… «No está en tu plan»" "$TMP/pag.html" "No está en tu plan"
check "Faltas y multas: no está en tu plan (403)" "403" "$(get "r=multas")"
JAR="$TMP/c_cliente2"
check "La página pública de la lista de espera no está disponible" "403" "$(get "r=espera&s=$SLUG2")"

echo "=================================================="
echo "Resultado: $OK correctas, $FALLAS fallidas"
[ "$FALLAS" -eq 0 ]
