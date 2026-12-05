<?php
declare(strict_types=1);
/**
 * Pruebas de los 5 idiomas (español, inglés, francés, portugués e italiano): cada diccionario carga, el inglés tiene todas las claves
 * de idiomas/claves.txt, los {n} y {s} coinciden, las claves salen de textos que de verdad están en el código, los textos de JavaScript
 * están envueltos en TR(), los mensajes de WhatsApp y Telegram salen en el idioma del salón y los textos de muestra se traducen
 * (con números, con nombres, con íconos, partes con «·», meses y días).
 * Uso: php tests/prueba_idiomas.php
 */
$raiz = dirname(__DIR__);
require $raiz . '/src/tukan_idiomas.php';
spl_autoload_register(function (string $c) use ($raiz): void {
    if (str_starts_with($c, 'TuSalon\\') && is_file($f = $raiz . '/src/' . substr($c, 8) . '.php')) require $f;
});
$ok = 0; $fallos = [];
function check(string $n, $e, $r): void { global $ok, $fallos; if ($e === $r) { $ok++; echo "  OK    $n\n"; } else { $fallos[] = $n; echo "  FALLA $n — esperado " . var_export($e, true) . ', salió ' . var_export($r, true) . "\n"; } }
$dir = $raiz . '/idiomas';
tukan_idioma_config(['dir' => $dir]);
$claves = array_values(array_filter(array_map('rtrim', file("$dir/claves.txt") ?: []), fn($l) => $l !== ''));
check('La pieza de idiomas es la versión 2', 2, TUKAN_IDIOMAS_VERSION);
if (is_file($c = $raiz . '/../tukan-central/compartido/tukan_idiomas.php')) check('La pieza es igual a la de Tukán Central (sin cambios)', md5_file($c), md5_file($raiz . '/src/tukan_idiomas.php'));
check('Cinco idiomas', ['es', 'en', 'fr', 'pt', 'it'], array_keys(tukan_idiomas()));
foreach (['en', 'fr', 'pt', 'it'] as $l) {
    $d = tukan_idioma_diccionario($l);
    check("$l: el diccionario carga", true, count($d) > 100);
    if ($l === 'en') check("$l: tiene todas las claves", [], array_values(array_diff($claves, array_keys($d))));
    else echo "  (info) $l: " . count(array_intersect($claves, array_keys($d))) . ' de ' . count($claves) . " claves traducidas\n";
    $mal = [];
    foreach ($d as $es => $tr) foreach (['{n}', '{s}'] as $p) if (substr_count((string) $es, $p) !== substr_count((string) $tr, $p)) $mal[] = $es;
    check("$l: {n} y {s} coinciden", [], $mal);
    check("$l: ninguna traducción vacía", [], array_keys(array_filter($d, fn($v) => trim((string) $v) === '')));
}
// Las claves salen del código: la parte más larga de cada clave (sin {s}) debe estar en algún archivo del programa
$todo = '';
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $p = $f->getPathname();
    if (preg_match('#/(\.git|vendor|node_modules|idiomas|docs|tests|db|deploy)/#', $p) || !preg_match('/\.(php|js|html)$/', $p)) continue;
    $todo .= ' ' . file_get_contents($p);
}
$todo = preg_replace('/\s+/u', ' ', str_replace(['\\\'', '\\"', '&nbsp;', '&iquest;', '&amp;'], ["'", '"', ' ', '¿', '&'], html_entity_decode($todo, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
$fechas = '/^(\{n\} de |\{s\} a las)?(domingo|lunes|martes|miércoles|jueves|viernes|sábado|enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre|dom|lun|mar|mié|jue|vie|sáb)\b/iu';
$sueltas = [];
foreach ($claves as $k) {
    if (preg_match($fechas, $k) || $k === '{s} a las {s}') continue;   // fechas armadas con los nombres de meses y días
    $partes = preg_split('/\{[sn]\}/', $k);
    usort($partes, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    $p = trim(preg_replace('/\s+/u', ' ', $partes[0]));
    if (mb_strlen($p) >= 4 && !str_contains($todo, $p)) $sueltas[] = $k;
}
$tolera = (int) ceil(count($claves) * 0.06);
check('Las claves salen de textos del código (menos del 6 % sueltas)', true, count($sueltas) <= $tolera);
if ($sueltas) echo '  (info) ' . count($sueltas) . " claves sin texto igual en el código, p. ej.: " . implode(' | ', array_slice($sueltas, 0, 5)) . "\n";
// Frases de JavaScript
$frases = array_values(array_filter(array_map('rtrim', file("$dir/frases_js.txt") ?: []), fn($l) => $l !== ''));
$en = tukan_idioma_diccionario('en');
check('JavaScript: todas las frases de frases_js.txt tienen traducción al inglés', [], array_values(array_filter($frases, fn($f) => !isset($en[$f]))));
$enJs = '';
foreach (glob($raiz . '/public/assets/*.js') as $f) $enJs .= file_get_contents($f);
foreach (glob($raiz . '/app/vistas/*.php') as $f) $enJs .= file_get_contents($f);
preg_match_all("/\\bTRf?\\('((?:[^'\\\\]|\\\\.)*)'/u", $enJs, $m);
check('JavaScript: cada TR(\'…\') del código está en frases_js.txt', [], array_values(array_diff(array_map('stripcslashes', array_unique($m[1])), $frases)));
// Textos de muestra
check('Inglés: texto exacto', 'Appointment cancelled.', tukan_tr('Cita cancelada.', 'en'));
check('Inglés: ícono adelante', '💵 Charge', tukan_tr('💵 Cobrar', 'en'));
check('Inglés: con números y nombre', 'Schedule of Ana', tukan_tr('Agenda de Ana', 'en'));
check('Inglés: día y fecha', 'Monday 5 December', tukan_tr('lunes 5 de diciembre', 'en'));
check('Inglés: día con fecha corta y hora', 'Monday 5/12 at 10:00', tukan_tr('lunes 5/12 a las 10:00', 'en'));
check('Inglés: mes y año', 'April 2026', tukan_tr('Abril 2026', 'en'));
check('Inglés: nombres de los meses', 'January', tukan_tr('enero', 'en'));
check('Francés: mes', 'janvier', tukan_tr('enero', 'fr'));
check('Portugués: día', 'segunda-feira', tukan_tr('lunes', 'pt'));
check('Italiano: mes', 'gennaio', tukan_tr('enero', 'it'));
check('Un nombre que escribió la persona no se toca', 'Zxqw Nombre Inventado', tukan_tr('Zxqw Nombre Inventado', 'en'));
$html = tukan_traducir_html('<html lang="es"><body><h1>Anular plan</h1><input type="text" placeholder="Correo"><script>var x = "Anular plan";</script><!--notr-->Anular plan<!--/notr--></body></html>', 'en');
check('HTML: traduce, cambia lang, no toca el script ni lo marcado «notr»', true,
      str_contains($html, '<html lang="en"') && str_contains($html, 'placeholder="Email"') && str_contains($html, 'var x = "Anular plan"') && str_contains($html, '<!--notr-->Anular plan<!--/notr-->'));
// Mensajes de WhatsApp y Telegram: salen en el idioma del salón, línea por línea; lo que no tiene traducción se queda en español
$ini = new DateTimeImmutable('2026-12-07 10:00:00');   // lunes
$rec = TuSalon\WhatsApp::recordatorio('Ana Pérez', 'Salón Luna', $ini, 'Pedro');
check('WhatsApp: el recordatorio en español no cambia', 'Hola Ana, te recordamos tu cita en Salón Luna el lunes 7/12 a las 10:00 con Pedro. Responde SÍ para confirmar. ¡Te esperamos!', $rec);
foreach (['en' => 'Hello Ana, we remind you of your appointment at Salón Luna on Monday 7/12 at 10:00 with Pedro. Reply YES to confirm. We look forward to seeing you!'] as $l => $esperado) {
    check("WhatsApp ($l): recordatorio", $esperado, TuSalon\Idioma::tr($rec, $l));
}
$wa = TuSalon\WhatsApp::enlace('0991234567', $rec, 'en');
check('WhatsApp: el enlace lleva el mensaje traducido', true, str_contains(rawurldecode((string) $wa), 'Hello Ana, we remind you'));
check('WhatsApp: sin idioma el mensaje sale igual', true, str_contains(rawurldecode((string) TuSalon\WhatsApp::enlace('0991234567', $rec, 'es')), 'Hola Ana, te recordamos'));
$cita = ['inicio' => '2026-12-07 10:00:00', 'cliente' => 'Ana Pérez', 'salon' => 'Salón Luna', 'profesional' => 'Pedro', 'token' => 'abc123',
         'lista_servicios' => [['nombre' => 'Corte', 'precio' => '6.00'], ['nombre' => 'Barba', 'precio' => '4.00']]];
$auto = (new ReflectionClass(TuSalon\Automaticas::class))->newInstanceWithoutConstructor();
$agenda = (new ReflectionClass(TuSalon\Agenda::class))->newInstanceWithoutConstructor();
$mensajes = [
    'recordatorio de mañana' => $auto->textoRecordatorio($cita, 'https://x.ec'),
    'confirmación' => $agenda->mensajeConfirmacion($cita, 'Salón Luna', 'https://x.ec'),
    'cumpleaños' => $auto->textoCumple('Ana Pérez', 'Salón Luna'),
    'pedir calificación' => TuSalon\Automaticas::textoPedirCalificacion($cita, 'https://x.ec'),
];
foreach ($mensajes as $nombre => $msg) {
    foreach (['en'] as $l) {
        $t = TuSalon\Idioma::tr($msg, $l);
        $quedan = array_values(array_filter(explode("\n", $t), fn($x) => preg_match('/\b(Hola|Servicio|Valor|Confirma|cita|para|con|tu)\b/u', $x)));
        check("Mensaje [$nombre] ($l): todo traducido", [], $quedan);
    }
    check("Mensaje [$nombre]: en español no cambia", $msg, TuSalon\Idioma::tr($msg, 'es'));
}
$rep = TuSalon\Automaticas::textoReporte(['mes' => '2026-11', 'total' => 100.0, 'ventas' => 5, 'propinas' => 3.0, 'gastos' => 0, 'clientes_nuevos' => 2, 'reservas_online' => 1,
    'faltas' => 0, 'cancelaciones' => 1, 'estrellas' => 4.5, 'calificaciones' => 2, 'servicios' => [['nombre' => 'Corte', 'cantidad' => 3, 'total' => 18.0]],
    'equipo' => [['nombre' => 'Pedro', 'vendido' => 50.0, 'estrellas' => 4.8]], 'horas_muertas' => [['hora' => '09:00–10:00', 'citas' => 1]], 'dia_flojo' => ['dia' => 'Martes', 'citas' => 2]], 'Salón Luna');
$t = TuSalon\Idioma::tr($rep, 'en');
check('Reporte del mes en inglés', true, str_contains($t, 'Report of November 2026') && str_contains($t, 'Best sellers:') && str_contains($t, 'Sales: $100,00 in 5 payments') && str_contains($t, 'Slowest day: Tuesday'));
echo "\n==================================================\n";
echo "Resultado: $ok correctas, " . count($fallos) . " fallidas\n";
foreach ($fallos as $f) echo "  - $f\n";
exit($fallos ? 1 : 0);
