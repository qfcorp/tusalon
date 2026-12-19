<?php
use TuSalon\Agenda;

$sid = (int) $u['salon_id'];
$agenda = new Agenda(db());
$id = (int) ($_GET['id'] ?? 0);

if (es_post() && in_array($_POST['accion'] ?? '', ['anticipo_ok', 'anticipo_no'], true)) {
    verificar_csrf();
    try {
        $ant = new TuSalon\Anticipos(db());
        if ($_POST['accion'] === 'anticipo_ok') {
            $ant->confirmarPago($sid, $id, (string) ($_POST['metodo'] ?? ''));
            aviso('Anticipo confirmado. Entró a la caja de hoy y se descontará al cobrar.');
        } else {
            $ant->rechazarComprobante($sid, $id);
            aviso('Comprobante rechazado. El cliente puede subir otro desde su enlace.');
        }
    } catch (RuntimeException $e) {
        aviso($e->getMessage(), 'error');
    }
    redirigir('cita', ['id' => $id]);
}
if (es_post() && ($_POST['accion'] ?? '') === 'cancelo_tarde' && modulo('cobro_no_show') && !es_peluquero($u)) {
    // Cobro por no venir: el cliente avisó fuera del plazo de la política
    verificar_csrf();
    try {
        $m = $agenda->cancelarTarde($sid, $id);
        aviso('Cita cancelada por aviso tarde.' . ($m ? ' ' . texto_multa($m) : ''));
    } catch (RuntimeException $e) {
        aviso($e->getMessage(), 'error');
    }
    redirigir('cita', ['id' => $id]);
}
if (es_post()) {
    verificar_csrf();
    $estado = (string) ($_POST['estado'] ?? '');
    try {
        // "atendida" solo se pone al cobrar
        if (!in_array($estado, ['reservada', 'confirmada', 'no_asistio', 'cancelada'], true)) {
            throw new RuntimeException('Acción no válida.');
        }
        $agenda->cambiarEstado($sid, $id, $estado);
        $textos = ['confirmada' => 'Cita confirmada.', 'no_asistio' => 'Marcada como no asistió.',
                   'cancelada' => 'Cita cancelada.', 'reservada' => 'Cita reabierta.'];
        $msg = $textos[$estado] ?? 'Cita actualizada.';
        if ($estado === 'no_asistio' && modulo('cobro_no_show') && ($m = (new TuSalon\Multas(db()))->deCita($sid, $id))) $msg .= ' ' . texto_multa($m);
        aviso($msg);
    } catch (RuntimeException $e) {
        aviso($e->getMessage(), 'error');
    }
    redirigir('cita', ['id' => $id]);
}

$cita = $agenda->cita($sid, $id);
if ($cita) $cita = ocultar_cliente_privado($cita, $u);
if (!$cita) {
    aviso('No se encontró la cita.', 'error');
    redirigir('agenda');
}
$calificacion = (new TuSalon\Calificaciones(db()))->deCita($id);
// Cobro por no venir: la multa de esta cita y cuánto sería; Lista de espera: quién puede tomar la hora que quedó libre
$multaObj = modulo('cobro_no_show') ? new TuSalon\Multas(db()) : null;
$multa = $multaObj ? $multaObj->deCita($sid, $id) : null;
$multaPosible = $multaObj && $multaObj->activa($sid) && $cita['cliente_id']
    ? $multaObj->montoPara($sid, array_sum(array_map(fn($s) => (float) $s['precio'], $cita['lista_servicios']))) : 0.0;
$enEspera = modulo('lista_espera') && !es_peluquero($u) ? (new TuSalon\ListaEspera(db()))->paraCitaLibre($sid, $id) : [];
vista('cita', ['cita' => $cita, 'calificacion' => $calificacion, 'multa' => $multa, 'multaPosible' => $multaPosible, 'enEspera' => $enEspera], 'Cita · TuSalón');
