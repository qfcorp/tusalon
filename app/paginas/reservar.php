<?php
require_once dirname(__DIR__, 2) . '/src/TukanLegal.php';
use TuSalon\Agenda;

/**
 * Portal público de reservas: /?r=reservar&s=<salón>
 * El cliente elige peluquero, servicio, día y una hora libre (calculada en el momento).
 */
$slug = (string) ($_GET['s'] ?? '');
$st = db()->prepare("SELECT id, nombre, slug, telefono, plan_codigo, estado, prueba_hasta, activo_hasta FROM salones WHERE slug = ?");
$st->execute([$slug]);
$salon = $st->fetch();

$disponible = $salon && modulos()->activo((int) $salon['id'], 'reservas_linea')
    && planes()->alDia($salon);
if (!$disponible) {
    http_response_code($salon ? 200 : 404);
    vista_publica('reservar_no', ['salon' => $salon], 'Reservas · TuSalón');
    return;
}
$sid = (int) $salon['id'];
$agenda = new Agenda(db());
$cuentas = new \TuSalon\CuentaCliente(db());
$clienteSesion = isset($_SESSION['cliente'][$sid]) ? $cuentas->datos($sid, (int) $_SESSION['cliente'][$sid]) : null;

$st = db()->prepare("SELECT id, nombre, tipo FROM profesionales WHERE salon_id = ? AND activo ORDER BY tipo = 'dueno' DESC, nombre");
$st->execute([$sid]);
$profesionales = $st->fetchAll();
$st = db()->prepare('SELECT id, nombre, descripcion, precio, duracion_minutos FROM servicios
                      WHERE salon_id = ? AND activo AND reserva_online AND profesional_id IS NULL ORDER BY nombre');
$st->execute([$sid]);
$servicios = $st->fetchAll();
$horario = $agenda->horario($sid);

// Qué servicios hace cada peluquero (con su precio) y qué días trabaja
$porProfesional = [];
$diasProfesional = [];
foreach ($profesionales as $p) {
    $pid = (int) $p['id'];
    foreach ($agenda->serviciosDe($sid, $pid, true) as $sv) {
        $porProfesional[$pid][(int) $sv['id']] = (float) $sv['precio'];
    }
    $propio = $agenda->horarioProfesional($pid);
    $diasProfesional[$pid] = array_map('intval', array_keys($propio ?: $horario));
}

// Cambio de hora desde el enlace de la cita: la anterior se cancela al reservar la nueva
$citaVieja = null;
if (!empty($_GET['cambia'])) {
    $cv = $agenda->porToken((string) $_GET['cambia']);
    if ($cv && (int) $cv['salon_id'] === $sid && $agenda->motivoNoCancelar($cv) === null) {
        $citaVieja = $cv;
    }
}

$error = null;
$d = [
    'profesional' => (int) ($_POST['profesional'] ?? $_GET['p'] ?? $citaVieja['profesional_id'] ?? 0),
    'servicio'    => (int) ($_POST['servicio'] ?? $citaVieja['lista_servicios'][0]['id'] ?? 0),
    'fecha'       => (string) ($_POST['fecha'] ?? date('Y-m-d')),
    'hora'        => (string) ($_POST['hora'] ?? ''),
    'nombre'      => trim((string) ($_POST['nombre'] ?? $citaVieja['cliente'] ?? '')),
    'telefono'    => trim((string) ($_POST['telefono'] ?? $citaVieja['telefono'] ?? '')),
    'modo'        => (string) ($_POST['modo'] ?? 'invitado'),
    'email'       => trim((string) ($_POST['email'] ?? '')),
    'acepta_fotos'=> !empty($_POST['acepta_fotos']),
    'cumple_mes'  => (int) ($_POST['cumple_mes'] ?? 0),
    'cumple_dia'  => (int) ($_POST['cumple_dia'] ?? 0),
];

if (es_post()) {
    verificar_csrf();
    try {
        // (7 nov 2026) Ley de protección de datos: quien no tiene cuenta acepta la política de privacidad (src/TukanLegal.php)
        if (empty($clienteSesion) && empty($_POST['acepta_privacidad'])) {
            throw new RuntimeException('Para reservar, acepta la política de privacidad.');
        }
        if (empty($clienteSesion)) TukanLegal::consentimiento(db(), (string) $sid, trim(($d['nombre'] ?? '') . ' ' . ($d['telefono'] ?? '')), 'privacidad_reserva');
        if (!empty($_POST['sitio_web'])) {   // campo trampa para robots
            throw new RuntimeException('No se pudo reservar.');
        }
        $reservas = array_filter($_SESSION['reservas_online'] ?? [], fn($t) => $t > time() - 3600);
        if (count($reservas) >= 3) {
            throw new RuntimeException('Ya hiciste varias reservas. Si necesitas otra, escribe al salón por WhatsApp.');
        }
        if (!in_array($d['profesional'], array_map('intval', array_column($profesionales, 'id')), true)) {
            throw new RuntimeException('Elige con quién quieres tu cita.');
        }
        if (!in_array($d['servicio'], array_map('intval', array_column($servicios, 'id')), true)) {
            throw new RuntimeException('Elige un servicio.');
        }
        if (!isset($porProfesional[$d['profesional']][$d['servicio']])) {
            throw new RuntimeException('Ese servicio no lo hace el peluquero que elegiste. Elige otro servicio u otro peluquero.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['fecha']) || !preg_match('/^\d{2}:\d{2}$/', $d['hora'])) {
            throw new RuntimeException('Elige el día y la hora.');
        }
        if ($clienteSesion) {
            $citaId = $agenda->reservarConCuenta($sid, (int) $clienteSesion['id'], $d['profesional'], $d['fecha'], $d['hora'], [$d['servicio']]);
        } elseif ($d['modo'] === 'cuenta') {
            // Crea la cuenta y reserva con ella (si la hora ya no está libre, la cuenta queda creada igual)
            $nuevo = $cuentas->crear($sid, $d['nombre'], $d['telefono'], $d['email'], (string) ($_POST['clave'] ?? ''), $d['acepta_fotos'],
                                     $d['cumple_mes'] ?: null, $d['cumple_dia'] ?: null);
            session_regenerate_id(true);
            $_SESSION['cliente'][$sid] = $nuevo;
            $clienteSesion = $cuentas->datos($sid, $nuevo);
            $citaId = $agenda->reservarConCuenta($sid, $nuevo, $d['profesional'], $d['fecha'], $d['hora'], [$d['servicio']]);
        } else {
            $citaId = $agenda->reservarOnline($sid, $d['profesional'], $d['fecha'], $d['hora'], [$d['servicio']],
                                              $d['nombre'], $d['telefono']);
        }
        if ($citaVieja) {
            try {
                $agenda->cancelarPorCliente((int) $citaVieja['id']);
            } catch (RuntimeException $e) {
                error_log('TuSalón: no se pudo cancelar la cita anterior al cambiar: ' . $e->getMessage());
            }
        }
        $reservas[] = time();
        $_SESSION['reservas_online'] = array_values($reservas);
        $_SESSION['ultima_reserva'] = $citaId;
        header('Location: /?r=reservar&s=' . rawurlencode($slug) . '&ok=1');
        exit;
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$confirmada = null;
if (isset($_GET['ok']) && !empty($_SESSION['ultima_reserva'])) {
    $confirmada = $agenda->cita($sid, (int) $_SESSION['ultima_reserva']);
}
// Cobro por no venir: la política se ve al reservar. Lista de espera: «¿No encontraste hora? Anótate».
$politica = (new TuSalon\Multas(db()))->textoPolitica($sid);
$conEspera = modulos()->activo($sid, 'lista_espera');
vista_publica('reservar', compact('salon', 'profesionales', 'servicios', 'horario', 'd', 'error', 'confirmada', 'clienteSesion',
                                  'porProfesional', 'diasProfesional', 'citaVieja', 'politica', 'conEspera'),
              'Reserva tu cita · ' . $salon['nombre']);
