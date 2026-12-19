<?php
require_once dirname(__DIR__, 2) . '/src/TukanLegal.php';
use TuSalon\ListaEspera;

/**
 * Lista de espera, página pública (módulo «lista_espera»):
 *   /?r=espera&s=<salón>  el cliente se anota (necesita también «Reservas en línea» encendido)
 *   /?r=espera&t=<token>  su enlace: ver si hay una hora para él, tomar el turno (el primero que confirma se lo queda) o salir de la lista
 */
$lista = new ListaEspera(db());
$token = (string) ($_GET['t'] ?? '');

if ($token !== '') {
    $e = $lista->porToken($token);
    if (!$e) {
        http_response_code(404);
        vista_publica('espera', ['modo' => 'no'], 'Lista de espera · TuSalón');
        return;
    }
    $volver = '/?r=espera&t=' . rawurlencode($token);
    if (es_post()) {
        verificar_csrf();
        try {
            if (($_POST['accion'] ?? '') === 'tomar') {
                $citaId = $lista->tomar($token);
                $st = db()->prepare('SELECT token FROM citas WHERE id = ?');
                $st->execute([$citaId]);
                $_SESSION['aviso_cliente'] = '¡Listo! La hora es tuya. Te esperamos.';
                header('Location: /?r=confirmar&t=' . rawurlencode((string) $st->fetchColumn()));
                exit;
            }
            if (($_POST['accion'] ?? '') === 'salir') {
                $lista->salir($token);
                $_SESSION['aviso_cliente'] = 'Saliste de la lista de espera.';
            }
        } catch (RuntimeException $ex) {
            $_SESSION['aviso_cliente_error'] = $ex->getMessage();
        }
        header('Location: ' . $volver);
        exit;
    }
    $aviso = $_SESSION['aviso_cliente'] ?? (isset($_GET['nuevo']) ? '¡Listo! Quedaste en la lista de espera.' : null);
    $avisoError = $_SESSION['aviso_cliente_error'] ?? null;
    unset($_SESSION['aviso_cliente'], $_SESSION['aviso_cliente_error']);
    $vigente = $e['estado'] === 'avisado' && $e['oferta_inicio'] && new DateTimeImmutable($e['oferta_inicio']) > new DateTimeImmutable();
    $conReservas = modulos()->activo((int) $e['salon_id'], 'reservas_linea');
    vista_publica('espera', ['e' => $e, 'aviso' => $aviso, 'avisoError' => $avisoError, 'vigente' => $vigente, 'conReservas' => $conReservas,
                             'modo' => 'enlace'], 'Lista de espera · ' . $e['salon']);
    return;
}

// Anotarse desde la página de reservas
$slug = (string) ($_GET['s'] ?? '');
$st = db()->prepare('SELECT id, nombre, slug, telefono, plan_codigo, estado, prueba_hasta, activo_hasta FROM salones WHERE slug = ?');
$st->execute([$slug]);
$salon = $st->fetch();
if (!$salon || !modulos()->activo((int) $salon['id'], 'reservas_linea') || !planes()->alDia($salon)) {
    http_response_code($salon ? 200 : 404);
    vista_publica('reservar_no', ['salon' => $salon], 'Lista de espera · TuSalón');
    return;
}
$sid = (int) $salon['id'];
$st = db()->prepare('SELECT id, nombre, duracion_minutos FROM servicios WHERE salon_id = ? AND activo AND reserva_online AND profesional_id IS NULL ORDER BY nombre');
$st->execute([$sid]);
$servicios = $st->fetchAll();
$st = db()->prepare("SELECT id, nombre FROM profesionales WHERE salon_id = ? AND activo ORDER BY tipo = 'dueno' DESC, nombre");
$st->execute([$sid]);
$profesionales = $st->fetchAll();
$d = ['nombre' => '', 'telefono' => '', 'fecha' => (string) ($_GET['f'] ?? date('Y-m-d')), 'servicio_id' => (int) ($_GET['serv'] ?? 0),
      'profesional_id' => (int) ($_GET['p'] ?? 0), 'desde' => '', 'hasta' => ''];
$error = null;
if (es_post()) {
    verificar_csrf();
    $d = array_merge($d, array_intersect_key($_POST, $d));
    try {
        if (!empty($_POST['sitio_web'])) throw new RuntimeException('No se pudo anotar.');   // campo trampa para robots
        if (empty($_POST['acepta_privacidad'])) throw new RuntimeException('Para anotarte, acepta la política de privacidad.');
        $veces = array_filter($_SESSION['espera_online'] ?? [], fn($t) => $t > time() - 3600);
        if (count($veces) >= 3) throw new RuntimeException('Ya te anotaste varias veces. Si necesitas algo más, escribe al salón por WhatsApp.');
        $e = $lista->anotar($sid, $d, 'online');
        TukanLegal::consentimiento(db(), (string) $sid, trim($d['nombre'] . ' ' . $d['telefono']), 'privacidad_lista_espera');
        $veces[] = time();
        $_SESSION['espera_online'] = array_values($veces);
        header('Location: /?r=espera&t=' . rawurlencode($e['token']) . '&nuevo=1');
        exit;
    } catch (RuntimeException $ex) {
        $error = $ex->getMessage();
    }
}
vista_publica('espera', compact('salon', 'servicios', 'profesionales', 'd', 'error') + ['modo' => 'anotar'], 'Lista de espera · ' . $salon['nombre']);
