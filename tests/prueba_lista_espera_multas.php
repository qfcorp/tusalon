<?php
declare(strict_types=1);

/**
 * Pruebas de los módulos del 19 dic 2026:
 *  1. «🚫 Cobro por no venir» (cobro_no_show, src/Multas.php): política, multa al no venir, anticipo que se queda como multa,
 *     deuda que se cobra en la próxima visita (caja), cancelar tarde (cliente con su enlace y el salón), anular al reabrir,
 *     perdonar, reporte y módulo apagado.
 *  2. «⏳ Lista de espera» (lista_espera, src/ListaEspera.php): anotar (salón y en línea), horas libres que le sirven, quién
 *     puede tomar una hora que se liberó, avisar (WhatsApp de un toque con su enlace), el primero que confirma se queda con la
 *     hora, salir, quitar, limpiar y módulo apagado.
 * Borra y recrea la base de prueba (igual que run_tests.php).
 * Uso: TUSALON_DB_NAME=tusalon_prueba TUSALON_DB_USER=tusalon TUSALON_DB_PASS=prueba php tests/prueba_lista_espera_multas.php
 */

define('RAIZ', dirname(__DIR__));
date_default_timezone_set('America/Guayaquil');
spl_autoload_register(function (string $clase): void {
    if (str_starts_with($clase, 'TuSalon\\')) {
        $archivo = RAIZ . '/src/' . substr($clase, 8) . '.php';
        if (is_file($archivo)) require $archivo;
    }
});

use TuSalon\{Agenda, Altas, Anticipos, Caja, Cobro, Db, ListaEspera, Modulos, Multas};

$ok = 0;
$fallos = [];
function check(string $nombre, mixed $esperado, mixed $real): void
{
    global $ok, $fallos;
    $igual = is_float($esperado) || is_float($real) ? abs((float) $esperado - (float) $real) < 0.001 : $esperado === $real;
    if ($igual) { $ok++; echo "  OK    $nombre\n"; }
    else { $fallos[] = $nombre; echo "  FALLA $nombre — esperado " . var_export($esperado, true) . ', salió ' . var_export($real, true) . "\n"; }
}
function check_error(string $nombre, string $texto, callable $f): void
{
    global $ok, $fallos;
    try { $f(); $fallos[] = $nombre; echo "  FALLA $nombre — esperaba un error con [$texto]\n"; }
    catch (Throwable $e) {
        if (str_contains($e->getMessage(), $texto)) { $ok++; echo "  OK    $nombre\n"; }
        else { $fallos[] = $nombre; echo "  FALLA $nombre — el error fue [" . $e->getMessage() . "]\n"; }
    }
}

if (!str_contains((string) getenv('TUSALON_DB_NAME'), 'prueba')) exit("Por seguridad, las pruebas solo corren en una base cuyo nombre contenga 'prueba'.\n");
$db = Db::conectar();
$db->exec('DROP SCHEMA public CASCADE; CREATE SCHEMA public;');
$db->exec(file_get_contents(RAIZ . '/db/schema.sql'));
foreach (glob(RAIZ . '/db/migraciones/*.sql') ?: [] as $m) $db->exec(file_get_contents($m));   // se pueden correr muchas veces

echo "\n0. Catálogo\n";
foreach (['lista_espera' => ['⏳', 'Lista de espera'], 'cobro_no_show' => ['🚫', 'Cobro por no venir']] as $id => [$ico, $nom]) {
    $c = Modulos::CATALOGO[$id] ?? null;
    check("$nom: está en el catálogo, grupo Clientes y reservas, \$5 al mes, sin dependencias", [$ico, $nom, 'clientes', 5.0, []], $c ? [$c[0], $c[1], $c[2], $c[4], $c[6]] : null);
    check("$nom: módulo normal (no va en todos los planes, entra entre los «a elegir», viene en Completa)", [false, false, false],
          [in_array($id, Modulos::INCLUIDOS_EN_TODOS, true), in_array($id, Modulos::FUERA_DEL_CUPO, true), in_array($id, Modulos::FUERA_DE_PLANES, true)]);
}
check('Rutas de los módulos', ['lista_espera', 'lista_espera', 'cobro_no_show'], [Modulos::RUTAS['lista_espera'], Modulos::RUTAS['espera'], Modulos::RUTAS['multas']]);
check('Completa (*) trae los dos', true, (function () use ($db) {
    $m = (new Modulos($db))->planes()['completa']['modulos'];
    return in_array('lista_espera', $m, true) && in_array('cobro_no_show', $m, true);
})());

$a = (new Altas($db))->crearSalonConDueno('Barbería Espera', 'Dueño Prueba', '0990000000', 'espera' . bin2hex(random_bytes(3)) . '@prueba.ec', 'claveSegura1', 'completa');
$sid = (int) $a['salon_id'];
$db->exec("UPDATE salones SET anticipacion_minutos = 0 WHERE id = $sid");
$prof = (int) $db->query("SELECT id FROM profesionales WHERE salon_id = $sid")->fetchColumn();
$corte = (int) $db->query("SELECT id FROM servicios WHERE salon_id = $sid AND nombre = 'Corte de caballero'")->fetchColumn();   // $6, 30 min
$tinte = (int) $db->query("SELECT id FROM servicios WHERE salon_id = $sid AND nombre = 'Tinte'")->fetchColumn();                // $25, 90 min
$nuevoCliente = fn(string $n, string $t) => (int) $db->query("INSERT INTO clientes (salon_id, nombre, telefono) VALUES ($sid, '$n', '$t') RETURNING id")->fetchColumn();
$ana = $nuevoCliente('Ana Pérez', '0991111111');
// Un día de trabajo (lunes a sábado) dentro de 3 a 9 días
$dia = new DateTimeImmutable('today +3 days');
while ((int) $dia->format('w') === 0) $dia = $dia->modify('+1 day');
$D = $dia->format('Y-m-d');
$ag = new Agenda($db);
$mul = new Multas($db);
$cita = fn(int $cliente, string $hora, int $serv = 0) => $ag->crearCita($sid, $prof, $cliente, "$D $hora", [$serv ?: $corte]);
$multa = fn(int $citaId) => $mul->deCita($sid, $citaId);

// ------------------------------------------------------------------
echo "\n1. Cobro por no venir: política\n";
check('Sin multa configurada no cobra nada ni muestra política', [false, ''], [$mul->activa($sid), $mul->textoPolitica($sid)]);
$c0 = $cita($ana, '09:00');
$ag->cambiarEstado($sid, $c0, 'no_asistio');
check('Sin multa: «No asistió» solo cuenta la falta (como antes)', [null, 1], [$multa($c0), $ag->faltas($sid, $ana)]);
$ag->perdonarFaltas($sid, $ana);
check_error('Porcentaje de más de 100 se rechaza', 'entre 0 % y 100 %', fn() => $mul->guardarConfig($sid, ['multa_tipo' => 'porcentaje', 'multa_valor' => '150', 'horas_cancelacion' => 2]));
check_error('Horas fuera de rango se rechazan', 'entre 0 y 72', fn() => $mul->guardarConfig($sid, ['multa_tipo' => 'fijo', 'multa_valor' => '5', 'horas_cancelacion' => 100]));
$mul->guardarConfig($sid, ['multa_tipo' => 'fijo', 'multa_valor' => '5,00', 'horas_cancelacion' => 2, 'multa_cancela_tarde' => '1', 'multa_texto' => 'Si tienes una emergencia, escríbenos.']);
check('Multa fija de $5 con 2 horas', [true, 5.0, 2], [$mul->activa($sid), $mul->montoPara($sid, 6), $mul->config($sid)['horas_cancelacion']]);
$pol = $mul->textoPolitica($sid);
check('La política dice el plazo, la multa, lo del anticipo y el texto extra', [true, true, true, true],
      [str_contains($pol, 'sin multa hasta 2 horas antes'), str_contains($pol, 'se cobra $5,00'), str_contains($pol, 'anticipo, se queda como multa'), str_contains($pol, 'emergencia')]);
check('Sin «gratis» en la política', 0, preg_match('/gratis|gratuit|\bfree\b/i', $pol));

echo "\n2. No vino sin anticipo: deuda en su ficha y se cobra en la próxima visita\n";
$c1 = $cita($ana, '10:00');
$ag->cambiarEstado($sid, $c1, 'no_asistio');
$m1 = $multa($c1);
check('Queda una multa pendiente de $5', ['no_vino', 5.0, 0.0, 5.0, 'pendiente'], [$m1['motivo'], (float) $m1['monto'], (float) $m1['del_anticipo'], (float) $m1['pendiente'], $m1['estado']]);
check('La falta se sigue contando', 1, $ag->faltas($sid, $ana));
check('Pendiente en su ficha', [1, 5.0], [count($mul->pendientesDe($sid, $ana)), $mul->totalPendiente($sid, $ana)]);
$ag->cambiarEstado($sid, $c1, 'no_asistio');
check('Marcar otra vez no duplica la multa', 1, (int) $db->query("SELECT count(*) FROM multas WHERE cita_id = $c1")->fetchColumn());
$ag->cambiarEstado($sid, $c1, 'reservada');
check('Volver a abrir la cita anula la multa', ['anulada', 0.0], [$multa($c1)['estado'], $mul->totalPendiente($sid, $ana)]);
$ag->cambiarEstado($sid, $c1, 'no_asistio');
check('Marcar de nuevo «No asistió» la vuelve a poner', ['pendiente', 5.0], [$multa($c1)['estado'], (float) $multa($c1)['pendiente']]);
$hoy = date('Y-m-d');
$r = (new Cobro($db))->registrar(['salon_id' => $sid, 'profesional_id' => $prof, 'cliente_id' => $ana, 'servicios' => [$corte => 6],
                                 'metodo_pago' => 'efectivo', 'cobrado_por' => 'local', 'cobrar_multas' => true, 'fecha' => "$hoy 12:00:00"]);
check('Al cobrar su próxima visita se cobra la multa', [6.0, 5.0], [$r['total'], $r['multas']]);
check('La multa queda cobrada en efectivo con su ingreso en caja', ['cobrada', 'efectivo', 0.0, true],
      [$multa($c1)['estado'], $multa($c1)['metodo_pago'], (float) $multa($c1)['pendiente'], (bool) $multa($c1)['ingreso_id']]);
$caja = (new Caja($db))->resumenDia($sid, $hoy);
check('Caja del día: servicio $6 + multa $5 = $11 en efectivo', [11.0, 11.0], [$caja['cobrado_local'], $caja['efectivo_esperado']]);
check('El ingreso dice que es una multa', ['multa', true], [$caja['ingresos'][0]['concepto'] ?? null, str_contains($caja['ingresos'][0]['descripcion'] ?? '', 'Multa de Ana Pérez')]);
$r = (new Cobro($db))->registrar(['salon_id' => $sid, 'profesional_id' => $prof, 'cliente_id' => $ana, 'servicios' => [$corte => 6],
                                 'metodo_pago' => 'efectivo', 'cobrado_por' => 'local', 'cobrar_multas' => true, 'fecha' => "$hoy 12:30:00"]);
check('Sin multas pendientes no se cobra nada más', 0.0, $r['multas']);
$c1b = $cita($ana, '10:30');
$ag->cambiarEstado($sid, $c1b, 'no_asistio');
$r = (new Cobro($db))->registrar(['salon_id' => $sid, 'profesional_id' => $prof, 'cliente_id' => $ana, 'servicios' => [$corte => 6],
                                 'metodo_pago' => 'efectivo', 'cobrado_por' => 'local', 'cobrar_multas' => false, 'fecha' => "$hoy 13:00:00"]);
check('Si el salón no marca «cobrar la multa», sigue pendiente', [0.0, 'pendiente'], [$r['multas'], $multa($c1b)['estado']]);
$mul->perdonar($sid, (int) $multa($c1b)['id']);
check('El dueño la perdona', ['perdonada', 0.0], [$multa($c1b)['estado'], $mul->totalPendiente($sid, $ana)]);
check_error('No se perdona dos veces', 'ya no está por cobrar', fn() => $mul->perdonar($sid, (int) $multa($c1b)['id']));
$mul->registrar($sid, $c1b, 'no_vino');
check('Una multa perdonada no se vuelve a poner sola', 'perdonada', $multa($c1b)['estado']);

echo "\n3. No vino con anticipo: el anticipo se queda como multa\n";
$ant = new Anticipos($db);
$c2 = $cita($ana, '11:00');
$db->exec("UPDATE citas SET anticipo = 3, anticipo_estado = 'pendiente' WHERE id = $c2");
$ant->confirmarPago($sid, $c2, 'transferencia', null, "$hoy 09:00:00");
$mul->guardarConfig($sid, ['multa_tipo' => 'porcentaje', 'multa_valor' => '100', 'horas_cancelacion' => 2, 'multa_cancela_tarde' => '1']);
$ag->cambiarEstado($sid, $c2, 'no_asistio');
$m2 = $multa($c2);
check('Multa 100 % = $6: $3 del anticipo y $3 por cobrar', [6.0, 3.0, 3.0, 'pendiente'], [(float) $m2['monto'], (float) $m2['del_anticipo'], (float) $m2['pendiente'], $m2['estado']]);
check('El anticipo queda «retenido» (no se descuenta en otro cobro)', ['retenido', 0.0],
      [$db->query("SELECT anticipo_estado FROM citas WHERE id = $c2")->fetchColumn(), $ant->disponible($ag->cita($sid, $c2))]);
check('El anticipo no entra dos veces a la caja', 1, (int) $db->query("SELECT count(*) FROM ingresos WHERE salon_id = $sid AND referencia_id = $c2 AND concepto = 'anticipo'")->fetchColumn());
$ag->cambiarEstado($sid, $c2, 'reservada');
check('Reabrir: el anticipo vuelve a estar disponible y la multa se anula', ['pagado', 'anulada'],
      [$db->query("SELECT anticipo_estado FROM citas WHERE id = $c2")->fetchColumn(), $multa($c2)['estado']]);
$mul->guardarConfig($sid, ['multa_tipo' => 'fijo', 'multa_valor' => '2', 'horas_cancelacion' => 2, 'multa_cancela_tarde' => '1']);
$ag->cambiarEstado($sid, $c2, 'no_asistio');
$m2 = $multa($c2);
check('Multa de $2 con anticipo de $3: el anticipo entero se queda y no debe nada', [3.0, 3.0, 0.0, 'cobrada'],
      [(float) $m2['monto'], (float) $m2['del_anticipo'], (float) $m2['pendiente'], $m2['estado']]);
$mul->guardarConfig($sid, ['multa_tipo' => 'fijo', 'multa_valor' => '5', 'horas_cancelacion' => 2, 'multa_cancela_tarde' => '1']);

echo "\n4. Cancelar tarde\n";
$beto = $nuevoCliente('Beto Ruiz', '0992222222');
$c3 = $cita($beto, '15:00');
$antes = new DateTimeImmutable("$D 14:00");
$c3row = $ag->cita($sid, $c3);
check('Con más de 2 horas cancela sin multa (como siempre)', null, $ag->motivoNoCancelar($c3row, new DateTimeImmutable("$D 12:00")));
check('Fuera del plazo puede cancelar aceptando la multa de $5', 5.0, $mul->multaPorCancelarTarde($c3row, $antes));
check_error('Sin aceptar la multa no se cancela (mensaje de siempre)', 'Faltan menos de 2 horas', fn() => $ag->cancelarPorCliente($c3, $antes));
$ag->cancelarPorCliente($c3, $antes, true);
$m3 = $multa($c3);
check('Cancelada por el cliente con multa por cancelar tarde', ['cancelada', 'cliente', 'cancelo_tarde', 5.0],
      [$ag->cita($sid, $c3)['estado'], $ag->cita($sid, $c3)['cancelada_por'], $m3['motivo'], (float) $m3['pendiente']]);
check('Al salón le llega el aviso de la cancelación tarde', true,
      (bool) $db->query("SELECT 1 FROM notificaciones WHERE salon_id = $sid AND cita_id = $c3 AND texto LIKE '%canceló tarde (con multa)%'")->fetchColumn());
$c4 = $cita($beto, '16:00');
$mul->guardarConfig($sid, ['multa_tipo' => 'fijo', 'multa_valor' => '5', 'horas_cancelacion' => 2]);   // sin «cancelar tarde tiene multa»
check('Si cancelar tarde no tiene multa, el cliente no puede cancelar fuera del plazo', null, $mul->multaPorCancelarTarde($ag->cita($sid, $c4), new DateTimeImmutable("$D 15:00")));
check_error('… y se le pide escribir al salón', 'escribe al salón', fn() => $ag->cancelarPorCliente($c4, new DateTimeImmutable("$D 15:00"), true));
$mul->guardarConfig($sid, ['multa_tipo' => 'fijo', 'multa_valor' => '5', 'horas_cancelacion' => 2, 'multa_cancela_tarde' => '1']);
check('Ya empezada la cita, no se cancela con el enlace', null, $mul->multaPorCancelarTarde($ag->cita($sid, $c4), new DateTimeImmutable("$D 16:10")));
$m4 = $ag->cancelarTarde($sid, $c4);
check('El salón marca «Canceló tarde»: cancelada por el cliente con multa', ['cancelada', 'cliente', 'cancelo_tarde'],
      [$ag->cita($sid, $c4)['estado'], $ag->cita($sid, $c4)['cancelada_por'], $m4['motivo']]);
check_error('Una cita ya cancelada no se vuelve a cancelar', 'ya no está activa', fn() => $ag->cancelarTarde($sid, $c4));
$c5 = $cita($beto, '17:00');
$ag->cambiarEstado($sid, $c5, 'cancelada');
check('Cancelar normal desde el salón no pone multa', null, $multa($c5));
check('Beto debe $10 (dos cancelaciones tarde)', 10.0, $mul->totalPendiente($sid, $beto));
check('Cobrar desde la ficha: entran a la caja con transferencia', 10.0, $mul->cobrar($sid, $beto, 'transferencia'));
check('Ya no debe nada', 0.0, $mul->totalPendiente($sid, $beto));

echo "\n5. Reporte de faltas y multas\n";
$rep = $mul->reporte($sid, $dia->format('Y-m-01'), $dia->modify('first day of next month')->format('Y-m-d'));
check('Faltas del mes (no vinieron) y cancelaciones del cliente', [4, 2], [$rep['faltas'], $rep['cancelaciones_cliente']]);
check('Multas: 3 por no venir y 2 por cancelar tarde', [5, 3, 2], [$rep['multas'], $rep['no_vino'], $rep['cancelo_tarde']]);
check('Cobrado: $3 del anticipo + $15 en caja = $18; perdonado $5; nada por cobrar', [3.0, 15.0, 18.0, 5.0, 0.0],
      [$rep['del_anticipo'], $rep['cobrado_caja'], $rep['cobrado'], $rep['perdonado'], $rep['por_cobrar']]);

echo "\n6. Cobro por no venir apagado\n";
$b = (new Altas($db))->crearSalonConDueno('Salón Sin Multas', 'Otra', '0990000001', 'sinmultas' . bin2hex(random_bytes(3)) . '@prueba.ec', 'claveSegura1', 'basica');
$sid2 = (int) $b['salon_id'];
$db->exec("UPDATE salones SET estado = 'activo', modulos_extra = 'lista_espera', multa_valor = 5 WHERE id = $sid2");
(new Modulos($db))->olvidar();
check('Sin el módulo: no cobra ni muestra la política aunque tenga multa guardada', [false, ''], [$mul->activa($sid2), $mul->textoPolitica($sid2)]);
$prof2 = (int) $db->query("SELECT id FROM profesionales WHERE salon_id = $sid2")->fetchColumn();
$serv2 = (int) $db->query("SELECT id FROM servicios WHERE salon_id = $sid2 LIMIT 1")->fetchColumn();
$cli2 = (int) $db->query("INSERT INTO clientes (salon_id, nombre, telefono) VALUES ($sid2, 'Cliente Dos', '0993333333') RETURNING id")->fetchColumn();
$c6 = $ag->crearCita($sid2, $prof2, $cli2, "$D 10:00", [$serv2]);
$ag->cambiarEstado($sid2, $c6, 'no_asistio');
check('Sin el módulo, «No asistió» no pone multa (la falta sí se cuenta)', [null, 1], [$mul->deCita($sid2, $c6), $ag->faltas($sid2, $cli2)]);
check('Sin el módulo no se puede cancelar tarde con multa', null, $mul->multaPorCancelarTarde($ag->cita($sid2, $ag->crearCita($sid2, $prof2, $cli2, "$D 11:00", [$serv2])), new DateTimeImmutable("$D 10:30")));

// ------------------------------------------------------------------
echo "\n7. Lista de espera: anotar\n";
$le = new ListaEspera($db);
check_error('Un día que ya pasó no se puede', 'ya pasó', fn() => $le->anotar($sid, ['cliente_id' => $ana, 'fecha' => date('Y-m-d', strtotime('-1 day')), 'servicio_id' => $corte]));
check_error('Hay que elegir el servicio', 'Elige un servicio', fn() => $le->anotar($sid, ['cliente_id' => $ana, 'fecha' => $D]));
check_error('En línea hace falta un celular válido', 'celular válido', fn() => $le->anotar($sid, ['nombre' => 'Sin Cel', 'telefono' => '12', 'fecha' => $D, 'servicio_id' => $corte], 'online'));
check_error('La franja debe tener sentido', 'después de «desde»', fn() => $le->anotar($sid, ['cliente_id' => $ana, 'fecha' => $D, 'servicio_id' => $corte, 'desde' => '12:00', 'hasta' => '11:00']));
// El peluquero está ocupado de 12:00 a 13:00 (dos citas)
$ocupa1 = $cita($beto, '12:00');
$ocupa2 = $cita($beto, '12:30');
$eAna = $le->anotar($sid, ['cliente_id' => $ana, 'fecha' => $D, 'servicio_id' => $corte, 'desde' => '12:00', 'hasta' => '13:00', 'notas' => 'Prefiere temprano']);
check('Anotada desde el salón, con su celular y su token', ['Ana Pérez', '0991111111', 'esperando', 'local', 32],
      [$eAna['nombre'], $eAna['telefono'], $eAna['estado'], $eAna['origen'], strlen($eAna['token'])]);
check('Sin hora libre en su franja no hay nada que ofrecerle', [], $le->huecos($eAna));
$eCarla = $le->anotar($sid, ['nombre' => 'Carla Nueva', 'telefono' => '+593 99 444 4444', 'fecha' => $D, 'servicio_id' => $corte, 'desde' => '12:00', 'hasta' => '13:00'], 'online');
check('En línea: celular guardado como 09…, sin ficha de cliente todavía', ['0994444444', null, 'online'], [$eCarla['telefono'], $eCarla['cliente_id'], $eCarla['origen']]);
check('Al dueño le llega el aviso de que alguien se anotó', true, (bool) $db->query("SELECT 1 FROM notificaciones WHERE salon_id = $sid AND texto LIKE '%Carla Nueva se anotó en la lista de espera%'")->fetchColumn());
$eTinte = $le->anotar($sid, ['nombre' => 'Diana Tinte', 'telefono' => '0995555555', 'fecha' => $D, 'servicio_id' => $tinte, 'desde' => '12:00', 'hasta' => '13:00']);
check('Las tres están esperando ese día', 3, count(array_filter($le->activas($sid), fn($e) => $e['fecha'] === $D)));

echo "\n8. Se libera una hora\n";
$ag->cambiarEstado($sid, $ocupa1, 'cancelada');
check('Las 12:00 le sirven a Ana y a Carla (30 min de corte)', ['12:00'], array_values(array_unique(array_column($le->huecos($eAna), 'hora'))));
check('A Diana no: su tinte dura 90 minutos y no cabe en su franja', [], $le->huecos($le->fila($sid, (int) $eTinte['id'])));
$cand = $le->paraCitaLibre($sid, $ocupa1);
check('La cita cancelada muestra a quién avisar', [['Ana Pérez', '12:00'], ['Carla Nueva', '12:00']], array_map(fn($e) => [$e['nombre'], $e['hora']], $cand));
check('Texto para el aviso de la cancelación', ' ⏳ 2 personas de la lista de espera pueden tomar esa hora.', ListaEspera::textoParaAviso($db, $sid, $ocupa1));
check_error('No se ofrece una hora ocupada', 'ya no está libre', fn() => $le->ofrecer($sid, (int) $eAna['id'], $prof, '12:30'));
$o1 = $le->ofrecer($sid, (int) $eAna['id'], $prof, '12:00');
check('Avisar a Ana: queda «avisado» con la oferta', ['avisado', "$D 12:00:00"], [$o1['estado'], $o1['oferta_inicio']]);
check('El WhatsApp de un toque va a su celular con el enlace para tomar el turno', [true, true, true],
      [str_starts_with((string) $o1['whatsapp'], 'https://wa.me/593991111111?text='), str_contains(rawurldecode((string) $o1['whatsapp']), '/?r=espera&t=' . $eAna['token']),
       str_contains(rawurldecode((string) $o1['whatsapp']), 'se la queda el primero que confirma')]);
$o2 = $le->ofrecer($sid, (int) $eCarla['id'], $prof, '12:00');
check('También se puede avisar a Carla la misma hora', 'avisado', $o2['estado']);
$citaCarla = $le->tomar($eCarla['token']);
$cc = $ag->cita($sid, $citaCarla);
check('Carla confirma primero: su cita queda reservada a las 12:00 y se crea su ficha', ['reservada', "$D 12:00:00", 'Carla Nueva', 'Lista de espera'],
      [$cc['estado'], $cc['inicio'], $cc['cliente'], $cc['notas']]);
check('Carla queda «tomó el turno» con su cita', ['tomo', $citaCarla], [$le->porToken($eCarla['token'])['estado'], (int) $le->porToken($eCarla['token'])['cita_id']]);
check('Al salón le llega el aviso', true, (bool) $db->query("SELECT 1 FROM notificaciones WHERE cita_id = $citaCarla AND texto LIKE '%Carla Nueva tomó la hora%'")->fetchColumn());
check_error('Ana llega tarde: la hora ya la tomó otra persona', 'ya la tomó otra persona', fn() => $le->tomar($eAna['token']));
check('Ana sigue en la lista, esperando otra hora', ['esperando', null], [$le->porToken($eAna['token'])['estado'], $le->porToken($eAna['token'])['oferta_inicio']]);
check_error('Carla no puede tomarla dos veces', 'Ya tomaste', fn() => $le->tomar($eCarla['token']));
check_error('Sin oferta todavía no hay nada que tomar', 'Todavía no hay una hora', fn() => $le->tomar($eAna['token']));
check_error('Un enlace inventado no sirve', 'no es válido', fn() => $le->tomar(str_repeat('a', 32)));
check('Ya no hay a quién avisar por esa cita (la hora se ocupó)', [], $le->paraCitaLibre($sid, $ocupa1));

echo "\n9. Salir, quitar, límites y limpiar\n";
$le->salir($eAna['token']);
check('Ana sale con su enlace', 'salio', $le->porToken($eAna['token'])['estado']);
check_error('No se sale dos veces', 'Ya no estás', fn() => $le->salir($eAna['token']));
$le->quitar($sid, (int) $eTinte['id']);
check('El salón quita a Diana', 'quitado', $le->fila($sid, (int) $eTinte['id'])['estado']);
for ($i = 0; $i < 3; $i++) $le->anotar($sid, ['nombre' => 'Eva Muchas', 'telefono' => '0996666666', 'fecha' => $D, 'servicio_id' => $corte], 'online');
check_error('En línea, máximo 3 veces por celular', 'varias veces', fn() => $le->anotar($sid, ['nombre' => 'Eva Muchas', 'telefono' => '0996666666', 'fecha' => $D, 'servicio_id' => $corte], 'online'));
$db->exec("INSERT INTO lista_espera (salon_id, nombre, fecha, servicio_id, token) VALUES ($sid, 'Día Pasado', current_date - 2, $corte, md5(random()::text))");
check('Limpiar borra los días pasados y las cerradas (Ana, Carla, Diana y la vieja)', 4, $le->limpiar($sid));
check('Quedan las que siguen esperando', 3, count($le->activas($sid)));
check('Otro salón no ve esta lista', [], $le->activas($sid2));
check_error('Otro salón no puede avisar a esta gente', 'ya no está en la lista', fn() => $le->ofrecer($sid2, (int) $le->activas($sid)[0]['id'], $prof, '09:00'));

echo "\n10. Lista de espera apagada\n";
$db->exec("UPDATE salones SET modulos_extra = '' WHERE id = $sid2");
(new Modulos($db))->olvidar();
$c7 = $ag->crearCita($sid2, $prof2, $cli2, "$D 15:00", [$serv2]);
$db->exec("INSERT INTO lista_espera (salon_id, nombre, telefono, fecha, servicio_id, token) VALUES ($sid2, 'Fantasma', '0997777777', '$D', $serv2, md5(random()::text))");
$ag->cambiarEstado($sid2, $c7, 'cancelada');
check('Sin el módulo, la cancelación no menciona la lista de espera', '', ListaEspera::textoParaAviso($db, $sid2, $c7));

echo "\nResultado: $ok correctas, " . count($fallos) . " fallidas\n";
exit($fallos ? 1 : 0);
