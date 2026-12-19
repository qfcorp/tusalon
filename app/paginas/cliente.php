<?php
$sid = (int) $u['salon_id'];
$pdo = db();
$id = (int) ($_GET['id'] ?? 0);
$cliente = ['nombre' => '', 'telefono' => '', 'email' => '', 'cedula' => '', 'pais' => 'Ecuador', 'ciudad' => '', 'direccion' => '', 'cumple_mes' => null, 'cumple_dia' => null, 'alergias' => '', 'notas' => ''];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM clientes WHERE id = ? AND salon_id = ? AND profesional_privado_id IS NULL');
    $st->execute([$id, $sid]);
    $cliente = $st->fetch();
    if (!$cliente) {
        aviso('No se encontró el cliente.', 'error');
        redirigir('clientes');
    }
}
$error = null;
$agenda = new TuSalon\Agenda($pdo);
if (es_post() && ($_POST['accion'] ?? '') === 'perdonar' && $id) {
    verificar_csrf();
    $agenda->perdonarFaltas($sid, $id);
    aviso('Listo. Sus faltas anteriores ya no cuentan y puede volver a reservar en línea.');
    redirigir('cliente', ['id' => $id]);
}
// Cobro por no venir: cobrar o perdonar las multas pendientes desde la ficha
if (es_post() && $id && in_array($_POST['accion'] ?? '', ['multa_cobrar', 'multa_perdonar'], true) && modulo('cobro_no_show')) {
    verificar_csrf();
    try {
        $mul = new TuSalon\Multas($pdo);
        if ($_POST['accion'] === 'multa_cobrar') {
            $cobrado = $mul->cobrar($sid, $id, (string) ($_POST['metodo'] ?? 'efectivo'));
            aviso($cobrado > 0 ? 'Multa cobrada: ' . dinero($cobrado) . '. Entró a la caja de hoy.' : 'No tenía multas por cobrar.');
        } else {
            if (!es_dueno_o_admin($u)) throw new RuntimeException('Solo el dueño puede perdonar una multa.');
            $mul->perdonar($sid, (int) ($_POST['multa'] ?? 0));
            aviso('Multa perdonada.');
        }
    } catch (RuntimeException $e) {
        aviso($e->getMessage(), 'error');
    }
    redirigir('cliente', ['id' => $id]);
}
if (es_post()) {
    verificar_csrf();
    foreach (['nombre', 'telefono', 'email', 'alergias', 'notas'] as $k) {
        $cliente[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    foreach (['cedula', 'ciudad', 'direccion'] as $k) $cliente[$k] = trim((string) ($_POST[$k] ?? ''));
    $cliente['ciudad'] = mb_substr($cliente['ciudad'], 0, 80);
    $cliente['direccion'] = mb_substr($cliente['direccion'], 0, 255);
    $cliente['pais'] = mb_substr(trim((string) ($_POST['pais'] ?? '')), 0, 60) ?: 'Ecuador';
    $cliente['cumple_mes'] = (int) ($_POST['cumple_mes'] ?? 0) ?: null;
    $cliente['cumple_dia'] = (int) ($_POST['cumple_dia'] ?? 0) ?: null;
    try {
        TuSalon\CuentaCliente::validarCumple($cliente['cumple_mes'], $cliente['cumple_dia']);
        if ($cliente['cedula'] !== '') $cliente['cedula'] = TuSalon\CuentaCliente::validarIdentificacion($cliente['cedula'], $cliente['pais']);
        $errorCumple = null;
    } catch (RuntimeException $e) {
        $errorCumple = $e->getMessage();
    }
    if ($errorCumple) {
        $error = str_replace(['tu cumpleaños', 'Esa fecha'], ['el cumpleaños', 'Esa fecha'], $errorCumple);
    } elseif (mb_strlen($cliente['nombre']) < 2) {
        $error = 'Escribe el nombre del cliente.';
    } elseif ($cliente['email'] !== '' && !filter_var($cliente['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'El correo no es válido.';
    } else {
        $vals = [$cliente['nombre'], $cliente['telefono'] ?: null, $cliente['email'] ?: null,
                 $cliente['cumple_mes'], $cliente['cumple_dia'], $cliente['alergias'] ?: null, $cliente['notas'] ?: null,
                 $cliente['cedula'] ?: null, $cliente['pais'], $cliente['ciudad'] ?: null, $cliente['direccion'] ?: null];
        if ($id) {
            $pdo->prepare('UPDATE clientes SET nombre=?, telefono=?, email=?, cumple_mes=?, cumple_dia=?, alergias=?, notas=?,
                              cedula=?, pais=?, ciudad=?, direccion=?
                            WHERE id = ? AND salon_id = ?')->execute(array_merge($vals, [$id, $sid]));
            aviso('Cliente guardado.');
        } else {
            $pdo->prepare('INSERT INTO clientes (nombre, telefono, email, cumple_mes, cumple_dia, alergias, notas, cedula, pais, ciudad, direccion, salon_id)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')->execute(array_merge($vals, [$sid]));
            aviso('Cliente creado.');
        }
        redirigir('clientes');
    }
}
$historial = [];
if ($id) {
    $st = $pdo->prepare(
        "SELECT c.inicio, c.estado, p.nombre AS profesional,
                (SELECT string_agg(s.nombre, ' + ') FROM cita_servicios cs JOIN servicios s ON s.id = cs.servicio_id WHERE cs.cita_id = c.id) AS servicios
           FROM citas c JOIN profesionales p ON p.id = c.profesional_id
          WHERE c.cliente_id = ? AND c.salon_id = ? ORDER BY c.inicio DESC LIMIT 20"
    );
    $st->execute([$id, $sid]);
    $historial = $st->fetchAll();
}
$faltas = $id ? $agenda->faltas($sid, $id) : 0;
$st = $pdo->prepare('SELECT max_faltas FROM salones WHERE id = ?');
$st->execute([$sid]);
$maxFaltas = (int) $st->fetchColumn();
$fidelidad = null;
if ($id && !es_recepcion($u) && (modulo('ficha_tecnica') || modulo('paquetes_regalo') || modulo('puntos'))) {
    $fidObj = new TuSalon\Fidelidad($pdo);
    $st = $pdo->prepare('SELECT count(*) FROM fichas_tecnicas WHERE salon_id = ? AND cliente_id = ?');
    $st->execute([$sid, $id]);
    $fidelidad = [
        'paquetes' => $fidObj->paquetesDeCliente($sid, $id, false),
        'puntos'   => (int) $cliente['puntos'],
        'config'   => $fidObj->configPuntos($sid),
        'movs'     => $fidObj->movimientosPuntos($sid, $id, 8),
        'fichas'   => (int) $st->fetchColumn(),
    ];
}
$multasCliente = $id && modulo('cobro_no_show') ? (new TuSalon\Multas($pdo))->deCliente($sid, $id) : [];
vista('cliente', compact('cliente', 'id', 'error', 'historial', 'faltas', 'maxFaltas', 'fidelidad', 'multasCliente'), 'Cliente · TuSalón');
