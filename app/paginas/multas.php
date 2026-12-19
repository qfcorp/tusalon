<?php
/**
 * 🚫 Faltas y multas (módulo «cobro_no_show»): la política del cobro por no venir y el reporte del mes (faltas, cancelaciones,
 * multas cobradas, por cobrar y perdonadas). Solo dueño y administradores.
 */
use TuSalon\Multas;

$sid = (int) $u['salon_id'];
$multas = new Multas(db());
$error = null;
if (es_post()) {
    verificar_csrf();
    try {
        if (($_POST['accion'] ?? '') === 'perdonar') {
            $multas->perdonar($sid, (int) ($_POST['multa'] ?? 0));
            aviso('Multa perdonada.');
        } else {
            $multas->guardarConfig($sid, $_POST);
            aviso('Política guardada.' . ($multas->activa($sid) ? '' : ' Con multa de 0 no se cobra nada.'));
        }
        redirigir('multas', array_filter(['mes' => $_GET['mes'] ?? null]));
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
}
$mes = (string) ($_GET['mes'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $mes)) $mes = date('Y-m');
$desde = new DateTimeImmutable("$mes-01");
$hasta = $desde->modify('+1 month');
$reporte = $multas->reporte($sid, $desde->format('Y-m-d'), $hasta->format('Y-m-d'));
$config = $multas->config($sid);
$politica = $multas->textoPolitica($sid);
vista('multas', compact('config', 'reporte', 'politica', 'desde', 'error'), 'Faltas y multas · TuSalón');
