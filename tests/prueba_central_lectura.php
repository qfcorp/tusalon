<?php
declare(strict_types=1);

/**
 * Operaciones de SOLO LECTURA del conector con el Panel Tukán Central para el bot de soporte (29 nov 2026):
 * consultar_agenda_dia (ver src/TukanCentralLectura.php). Firmadas y pedidas como las de prueba_central_v2.php
 * (token v2 + ejecutar, procesadas por TukanCentralV2). Revisa: ok y resultado.mensajes (textos de WhatsApp de 3500 letras o menos,
 * máximo 6), citas del día con cliente, servicios, profesional y estado, fecha opcional, «No hay …» sin citas, acotado al salón del
 * cliente, operación desconocida rechazada, fecha mala, que NINGUNA tabla del negocio cambie (ni registro_admin) y que las
 * operaciones de siempre sigan en capacidades.
 *
 * Uso:
 *   TUSALON_DB_NAME=tusalon_prueba TUSALON_DB_USER=tusalon TUSALON_DB_PASS=prueba php tests/prueba_central_lectura.php
 */
define('RAIZ', dirname(__DIR__));
date_default_timezone_set('America/Guayaquil');
spl_autoload_register(function (string $clase): void {
    if (str_starts_with($clase, 'TuSalon\\')) {
        $archivo = RAIZ . '/src/' . substr($clase, 8) . '.php';
        if (is_file($archivo)) require $archivo;
    }
});

use TuSalon\{Altas, Db, PanelTukan, Planes, TukanCentral, TukanCentralError, TukanCentralV2};

$ok = 0;
$fallos = [];
function check(string $nombre, mixed $esperado, mixed $real): void
{
    global $ok, $fallos;
    $igual = is_float($esperado) || is_float($real)
        ? abs((float) $esperado - (float) $real) < 0.001
        : $esperado === $real;
    if ($igual) {
        $ok++;
        echo "  OK    $nombre\n";
    } else {
        $fallos[] = $nombre;
        echo "  FALLA $nombre — esperado " . var_export($esperado, true) . ', salió ' . var_export($real, true) . "\n";
    }
}
function titulo(string $t): void
{
    echo "\n$t\n";
}

if (!str_contains((string) getenv('TUSALON_DB_NAME'), 'prueba')) {
    exit("Por seguridad, las pruebas solo corren en una base cuyo nombre contenga 'prueba'.\n");
}
$db = Db::conectar();
$db->exec('DROP SCHEMA public CASCADE; CREATE SCHEMA public;');
$db->exec(file_get_contents(RAIZ . '/db/schema.sql'));
foreach (glob(RAIZ . '/db/migraciones/*.sql') ?: [] as $m) $db->exec(file_get_contents($m));   // se pueden correr muchas veces
// Precios y Básica como antes de la migración 011 ($25 solo la base, $35 todo; extras a su precio del catálogo): las cuentas de
// abajo usan esos números. Los planes de $20 y $45 se prueban en tests/prueba_modulos.php (sección 12) y tests/prueba_web_modulos.sh.
$db->exec("UPDATE planes SET precio_mensual = 25, modulos_elegir = 0, precio_modulo_extra = NULL WHERE codigo = 'basica'; UPDATE planes SET precio_mensual = 35 WHERE codigo = 'completa'");

$hoy = new DateTimeImmutable('today');
$d = fn(string $m) => $hoy->modify($m)->format('Y-m-d');
$SECRETO = str_repeat('ab12', 16);
putenv('TUKAN_CENTRAL_ID=tusalon');
putenv("TUKAN_CENTRAL_SECRET=$SECRETO");
putenv('TUKAN_CENTRAL_URL=https://panel.prueba.ec');
putenv('TUSALON_URL=https://tusalon.prueba.ec');
$cuenta = fn(string $sql) => (int) $db->query($sql)->fetchColumn();
$b64 = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
const QUITAR = '__quitar__';
const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

/** Token v2 como lo arma el Central (§13.1). $cambios con QUITAR borra la clave. */
$token = function (string $tipo, string $cuerpo, array $cambios = [], ?string $secreto = null) use ($SECRETO, $b64): string {
    $t = time();
    $p = array_merge(['v' => 2, 'tipo' => $tipo, 'inst' => 'tusalon', 'email' => 'dimitryfierro@gmail.com', 'nombre' => 'Dimitry', 'rol' => 'dueno',
                      'iat' => $t, 'exp' => $t + ($tipo === 'ejecutar' ? 30 : 60), 'nonce' => bin2hex(random_bytes(16)),
                      'bh' => $b64(hash('sha256', $cuerpo, true))], $cambios);
    $p = array_filter($p, fn($v) => $v !== QUITAR);
    $a = $b64(json_encode($p, FLAGS));
    return $a . '.' . $b64(hash_hmac('sha256', $a, $secreto ?? $SECRETO, true));
};
/**
 * Pedido v2 completo: $pedir('clientes', ['pagina' => 1]) -> [http, json, cabeceras].
 * $o: metodo, ct, ip, hoy, cambios (del token), token (ya armado), enviado (cuerpo distinto al firmado), secreto
 */
$pedir = function (string $accion, array|string $cuerpo = [], array $o = []) use ($db, $token): array {
    $c = is_string($cuerpo) ? $cuerpo : json_encode($cuerpo === [] ? new stdClass() : $cuerpo, FLAGS);
    if (!isset($o['ip'])) $db->exec('DELETE FROM tukan_central_pedidos');
    $t = $o['token'] ?? $token($o['tipo'] ?? $accion, $c, $o['cambios'] ?? [], $o['secreto'] ?? null);
    return (new TukanCentralV2($db, $o['hoy'] ?? null))->procesar($accion, $o['metodo'] ?? 'POST', $o['ct'] ?? 'application/json; charset=utf-8',
                                                                 $o['enviado'] ?? $c, $t, $o['ip'] ?? '198.51.100.20');
};
/** ejecutar: $ej('registrar_pago', [...datos], cliente_id, operacion_id) -> [http, json] */
$ej = function (string $op, array $datos = [], int|string|null $cliente = null, ?string $opId = null, array $o = []) use ($pedir): array {
    $cuerpo = ['operacion_id' => $opId ?? bin2hex(random_bytes(16)), 'accion' => $op];
    if ($cliente !== null) $cuerpo['cliente_id'] = (string) $cliente;
    $cuerpo['datos'] = $datos === [] ? new stdClass() : $datos;
    return $pedir('ejecutar', $cuerpo, $o);
};
$codigo = fn(array $r) => [$r[0], $r[1]['codigo'] ?? null];
$sols = function (array $filtro = [], ?DateTimeImmutable $h = null) use ($pedir): array {
    $r = $pedir('solicitudes', $filtro + ['por_pagina' => 200], $h ? ['hoy' => $h] : []);
    return $r[1]['solicitudes'] ?? [];
};
$ids = fn(array $lista) => array_column($lista, 'id');


// ---------------------------------------------------------------------------------------------
titulo('1. Salones con citas (uno con muchas, uno vacío y uno ajeno)');
$nuevo = function (string $nombre) use ($db): int {
    $a = (new Altas($db))->crearSalonConDueno($nombre, 'Dueño ' . $nombre, '0990000000', 'd' . bin2hex(random_bytes(4)) . '@prueba.ec', 'claveSegura1', 'completa', 'central');
    return $a['salon_id'];
};
$S1 = $nuevo('Salón Lectura Uno');
$S2 = $nuevo('Salón Lectura Vacío');
$S3 = $nuevo('Salón Lectura Ajeno');
$prof = fn(int $s, string $n) => (int) $db->query("INSERT INTO profesionales (salon_id, nombre, tipo) VALUES ($s, '$n', 'empleado') RETURNING id")->fetchColumn();
$serv = fn(int $s, string $n, float $p) => (int) $db->query("INSERT INTO servicios (salon_id, nombre, precio) VALUES ($s, '$n', $p) RETURNING id")->fetchColumn();
$cli = fn(int $s, string $n, string $t) => (int) $db->query("INSERT INTO clientes (salon_id, nombre, telefono) VALUES ($s, '$n', '$t') RETURNING id")->fetchColumn();
$cita = function (int $s, int $p, ?int $c, string $ini, string $fin, string $estado, array $servicios) use ($db): int {
    $id = (int) $db->query("INSERT INTO citas (salon_id, cliente_id, profesional_id, inicio, fin, estado) VALUES ($s, " . ($c ?? 'NULL') . ", $p, '$ini', '$fin', '$estado') RETURNING id")->fetchColumn();
    foreach ($servicios as [$sv, $pr]) $db->exec("INSERT INTO cita_servicios (cita_id, servicio_id, precio) VALUES ($id, $sv, $pr)");
    return $id;
};
$ana = $prof($S1, 'Ana Estilista');
$luis = $prof($S1, 'Luis Barbero');
$corte = $serv($S1, 'Corte', 10);
$tinte = $serv($S1, 'Tinte', 40);
$c1 = $cli($S1, 'María Pérez', '0991110001');
$c2 = $cli($S1, 'Juan Torres', '0991110002');
$hoyS = date('Y-m-d');
$manS = date('Y-m-d', strtotime('+1 day'));
$cita($S1, $luis, $c2, "$hoyS 11:00", "$hoyS 11:30", 'reservada', [[$corte, 10]]);
$cita($S1, $ana, $c1, "$hoyS 09:00", "$hoyS 10:30", 'confirmada', [[$corte, 10], [$tinte, 40]]);
$cita($S1, $ana, null, "$hoyS 15:00", "$hoyS 15:30", 'pendiente', [[$corte, 10]]);
$cita($S1, $ana, $c1, "$hoyS 16:00", "$hoyS 16:30", 'cancelada', [[$corte, 10]]);
$cita($S1, $luis, $c2, "$manS 10:00", "$manS 10:30", 'reservada', [[$corte, 10]]);
$pr3 = $prof($S3, 'Profesional Ajena'); $sv3 = $serv($S3, 'Servicio Ajeno', 99); $cl3 = $cli($S3, 'Cliente Ajeno', '0990000009');
$cita($S3, $pr3, $cl3, "$hoyS 12:00", "$hoyS 12:30", 'reservada', [[$sv3, 99]]);

$ver = fn(int $s, array $datos = [], ?string $op = null) => $ej('consultar_agenda_dia', $datos, $s, $op);
$textos = fn(array $r) => implode("\n", $r[1]['resultado']['mensajes'] ?? []);
$bien = fn(array $r) => ($r[1]['resultado']['mensajes'] ?? null) !== null && count($r[1]['resultado']['mensajes']) >= 1 && count($r[1]['resultado']['mensajes']) <= 6
    && count(array_filter($r[1]['resultado']['mensajes'], fn($m) => is_string($m) && $m !== '' && mb_strlen($m) <= 3500)) === count($r[1]['resultado']['mensajes']);

// foto de todas las tablas del negocio (menos el registro de operaciones, los pedidos por minuto y los nonces del conector: son su propia contabilidad)
$foto = function () use ($db): array {
    $o = [];
    foreach ($db->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN) as $t) {
        if (in_array($t, ['tukan_central_operaciones', 'tukan_central_pedidos', 'tukan_central_nonces'], true)) continue;
        $o[$t] = md5((string) $db->query("SELECT COALESCE(string_agg(x::text, '|' ORDER BY x::text), '') FROM \"$t\" x")->fetchColumn());
    }
    return $o;
};
$antes = $foto();

titulo('2. consultar_agenda_dia: citas de hoy');
$r = $ver($S1);
$t = $textos($r);
check('200 ok, sin cambios y con mensajes de WhatsApp (≤ 3500 letras, ≤ 6)', [200, true, true, true], [$r[0], $r[1]['ok'] ?? null, $r[1]['sin_cambios'] ?? null, $bien($r)]);
check('3 citas activas de hoy (la cancelada no sale en la lista)', 3, $r[1]['resultado']['total']);
check('Con cliente, servicios, profesional y estado', [true, true, true, true, true], [str_contains($t, 'María Pérez'), str_contains($t, 'Corte + Tinte'), str_contains($t, 'Ana Estilista'), str_contains($t, 'confirmada'), str_contains($t, 'por aceptar')]);
check('Ordenadas por hora', true, strpos($t, '09:00') < strpos($t, '11:00') && strpos($t, '11:00') < strpos($t, '15:00'));
check('Dice cuántas se cancelaron y el total ($10 + $50 + $10 = $70)', [true, true], [str_contains($t, '1 cancelada'), str_contains($t, '$70.00')]);
check('Sin citas de mañana ni de otro salón', [false, false, false], [str_contains($t, '10:00–10:30'), str_contains($t, 'Ajeno'), str_contains($t, '12:00')]);
check('El resultado trae la lista estructurada', [3, '09:00', 'confirmada'], [count($r[1]['resultado']['citas']), $r[1]['resultado']['citas'][0]['inicio'], $r[1]['resultado']['citas'][0]['estado']]);

titulo('3. Fecha opcional, salón vacío, acotado al salón y errores');
$r = $ver($S1, ['fecha' => $manS]);
check('Con fecha de mañana: 1 cita', [1, true], [$r[1]['resultado']['total'], str_contains($textos($r), '10:00–10:30')]);
$r = $ver($S2);
check('Salón sin citas: «No hay citas…»', [0, true], [$r[1]['resultado']['total'], str_contains($textos($r), 'No hay citas')]);
$r = $ver($S2, ['fecha' => '2030-01-01']);
check('Día lejano sin citas: «No hay citas…»', true, str_contains($textos($r), 'No hay citas agendadas para ese día'));
$r = $ver($S3);
check('Solo ve su salón', [1, true, false], [$r[1]['resultado']['total'], str_contains($textos($r), 'Cliente Ajeno'), str_contains($textos($r), 'María')]);
check('Fecha mala → 422 invalido datos.fecha', [422, 'invalido', 'datos.fecha'], [$ver($S1, ['fecha' => 'mañana'])[0], $ver($S1, ['fecha' => 'mañana'])[1]['codigo'], $ver($S1, ['fecha' => 'mañana'])[1]['campo']]);
check('Fecha imposible (2026-02-31) → 422', 422, $ver($S1, ['fecha' => '2026-02-31'])[0]);
check('Operación desconocida → 403 no_permitido', [403, 'no_permitido'], $codigo($ej('consultar_cosas_raras', [], $S1)));
check('Cliente que no existe → 404 no_encontrado', [404, 'no_encontrado'], $codigo($ver(999999)));
check('Sin cliente_id → 422', 422, $ej('consultar_agenda_dia', [], null)[0]);
check('Firma mala → 401 firma', [401, 'firma'], $codigo($pedir('ejecutar', ['operacion_id' => bin2hex(random_bytes(16)), 'accion' => 'consultar_agenda_dia', 'cliente_id' => (string) $S1, 'datos' => new stdClass()], ['secreto' => str_repeat('00', 32)])));
$opR = bin2hex(random_bytes(16));
$a1 = $ver($S1, [], $opR); $a2 = $ver($S1, [], $opR);
check('Repetir la misma operación: 200 repetida con los mismos mensajes', [200, true, $a1[1]['resultado']['mensajes']], [$a2[0], $a2[1]['repetida'] ?? null, $a2[1]['resultado']['mensajes']]);

titulo('4. Muchas citas: los mensajes caben en WhatsApp (≤ 6 de 3500 letras)');
$cB = $cli($S2, 'Cliente Con Nombre Muy Largo Para Llenar Mensajes De WhatsApp', '0998887766');
$pB = $prof($S2, 'Profesional Con Nombre Largo'); $sB = $serv($S2, 'Servicio De Nombre Bastante Largo Para Llenar', 12.5);
for ($i = 0; $i < 400; $i++) {
    $h = sprintf('%02d:%02d', 6 + intdiv($i, 24), ($i % 24) * 2 + 0);
    $db->exec("INSERT INTO citas (salon_id, cliente_id, profesional_id, inicio, fin, estado) VALUES ($S2, $cB, $pB, '$hoyS $h', '$hoyS $h'::timestamp + interval '1 minute', 'reservada')");
}
$r = $ver($S2);
check('400 citas: máximo 6 mensajes, todos ≤ 3500 letras, y avisa «…y N más»', [true, true], [$bien($r) && count($r[1]['resultado']['mensajes']) <= 6, str_contains($textos($r), 'más (se ven completas')]);
check('El total sigue siendo el real (400)', 400, $r[1]['resultado']['total']);
$db->exec("DELETE FROM citas WHERE salon_id = $S2");
$antes = $foto();   // (400 citas de relleno borradas: se vuelve a fotografiar antes de las lecturas finales)

titulo('5. No escribe nada y deja todo lo de siempre');
foreach ([$S1, $S2, $S3] as $s) { $ver($s); $ver($s, ['fecha' => $manS]); }
$despues = $foto();
$cambiaron = array_keys(array_filter($despues, fn($h, $t) => ($antes[$t] ?? null) !== $h, ARRAY_FILTER_USE_BOTH));
check('NINGUNA tabla del negocio cambió (incluido registro_admin)', [], $cambiaron);
check('La operación queda en el registro de operaciones (idempotencia)', true, $cuenta("SELECT count(*) FROM tukan_central_operaciones WHERE accion = 'consultar_agenda_dia'") >= 8);
$cap = $pedir('capacidades')[1];
check('capacidades lista la operación nueva y las de siempre', [true, true, true, true], [in_array('consultar_agenda_dia', $cap['ejecutar'], true), in_array('registrar_pago', $cap['ejecutar'], true), in_array('crear_demo', $cap['ejecutar'], true), $cap['ejecutar'] === TukanCentralV2::OPERACIONES]);
$rn = $ej('nota_interna', ['texto' => 'sigue funcionando'], $S1);
check('Una operación de siempre sigue andando (nota_interna → 200 y escribe en registro_admin)', [200, 1], [$rn[0], $cuenta("SELECT count(*) FROM registro_admin WHERE salon_id = $S1")]);

foreach (['TUKAN_CENTRAL_ID', 'TUKAN_CENTRAL_SECRET', 'TUKAN_CENTRAL_URL', 'TUSALON_URL'] as $v) putenv($v);
echo "\n==================================================\n";
echo "Resultado: $ok correctas, " . count($fallos) . " fallidas\n";
foreach ($fallos as $f) echo "  - $f\n";
exit($fallos ? 1 : 0);
