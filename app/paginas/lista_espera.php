<?php
/**
 * ⏳ Lista de espera (módulo «lista_espera»): quién quiere un día sin hora libre, qué horas libres le sirven ahora mismo y el
 * botón para avisarle por WhatsApp (un toque) con su enlace para tomar el turno. Dueño, administradores y recepción.
 */
use TuSalon\ListaEspera;

$sid = (int) $u['salon_id'];
$pdo = db();
$lista = new ListaEspera($pdo);
$error = null;
$d = ['cliente_id' => 0, 'nombre' => '', 'telefono' => '', 'fecha' => date('Y-m-d'), 'servicio_id' => 0, 'profesional_id' => 0, 'desde' => '', 'hasta' => '', 'notas' => ''];

if (es_post()) {
    verificar_csrf();
    $accion = (string) ($_POST['accion'] ?? '');
    try {
        if ($accion === 'anotar') {
            $d = array_merge($d, array_intersect_key($_POST, $d));
            $e = $lista->anotar($sid, $d, 'local');
            aviso('Listo: ' . $e['nombre'] . ' quedó en la lista de espera del ' . (new DateTimeImmutable($e['fecha']))->format('d/m') . '.');
            redirigir('lista_espera');
        } elseif ($accion === 'avisar') {
            $e = $lista->ofrecer($sid, (int) ($_POST['espera'] ?? 0), (int) ($_POST['profesional'] ?? 0), (string) ($_POST['hora'] ?? ''));
            $_SESSION['espera_wa'] = ['id' => (int) $e['id'], 'wa' => $e['whatsapp']];
            aviso('Hora ofrecida a ' . $e['nombre'] . '. ' . ($e['whatsapp'] ? 'Toca «Enviar por WhatsApp» para mandarle el mensaje.' : 'No tiene celular: pásale el enlace.')
                  . ($e['telegram'] ? ' También le llegó por Telegram.' : ''));
            redirigir('lista_espera', ['ver' => (int) $e['id']]);
        } elseif ($accion === 'quitar') {
            $lista->quitar($sid, (int) ($_POST['espera'] ?? 0));
            aviso('Quitado de la lista.');
            redirigir('lista_espera');
        } elseif ($accion === 'limpiar') {
            $n = $lista->limpiar($sid);
            aviso($n ? "Lista limpia: se borraron $n de días pasados o ya cerradas." : 'No había nada que limpiar.');
            redirigir('lista_espera');
        }
    } catch (RuntimeException $ex) {
        $error = $ex->getMessage();
    }
}

$activas = $lista->activas($sid);
foreach ($activas as &$e) {
    $e['huecos'] = $lista->huecos($e);
    $e['wa_oferta'] = ListaEspera::whatsappDeOferta($e);
}
unset($e);
$cerradas = $lista->cerradas($sid, null, 15);
$recienAvisado = $_SESSION['espera_wa'] ?? null;
unset($_SESSION['espera_wa']);

$st = $pdo->prepare('SELECT id, nombre, duracion_minutos FROM servicios WHERE salon_id = ? AND activo AND profesional_id IS NULL ORDER BY nombre');
$st->execute([$sid]);
$servicios = $st->fetchAll();
$st = $pdo->prepare('SELECT id, nombre FROM profesionales WHERE salon_id = ? AND activo ORDER BY nombre');
$st->execute([$sid]);
$profesionales = $st->fetchAll();
$clientes = clientes_para_elegir($sid);
$st = $pdo->prepare('SELECT slug FROM salones WHERE id = ?');
$st->execute([$sid]);
$enlacePublico = modulo('reservas_linea') ? TuSalon\Agenda::urlBase() . '/?r=espera&s=' . rawurlencode((string) $st->fetchColumn()) : null;
vista('lista_espera', compact('activas', 'cerradas', 'servicios', 'profesionales', 'clientes', 'd', 'error', 'recienAvisado', 'enlacePublico'), 'Lista de espera · TuSalón');
