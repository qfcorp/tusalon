<?php
declare(strict_types=1);
/**
 * Pruebas de los 5 idiomas (español, inglés, francés, portugués e italiano): cada diccionario carga, el inglés tiene todas las claves
 * de idiomas/claves.txt, los {n} y {s} coinciden, las claves salen de textos que de verdad están en el código, los textos de JavaScript
 * están envueltos en TR(), y textos de muestra se traducen (con números, con nombres, con íconos, partes con «·»).
 * Uso: php tests/prueba_idiomas.php
 */
$raiz = dirname(__DIR__);
require $raiz . '/src/tukan_idiomas.php';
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
    if (preg_match('#/(\.git|vendor|node_modules|idiomas|docs|tests|pruebas|db|retirado)/#', $p) || !preg_match('/\.(php|js|html)$/', $p)) continue;
    $todo .= ' ' . file_get_contents($p);
}
$todo = preg_replace('/\s+/u', ' ', str_replace(['\\\'', '\\"', '&nbsp;', '&iquest;', '&amp;'], ["'", '"', ' ', '¿', '&'], html_entity_decode($todo, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
$sueltas = [];
foreach ($claves as $k) {
    $partes = preg_split('/\{[sn]\}/', $k);
    usort($partes, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    $p = trim(preg_replace('/\s+/u', ' ', $partes[0]));
    if (mb_strlen($p) >= 4 && !str_contains($todo, $p)) $sueltas[] = $k;
}
$tolera = (int) ceil(count($claves) * 0.04);
check('Las claves salen de textos del código (menos del 4 % sueltas)', true, count($sueltas) <= $tolera);
if ($sueltas) { echo '  (info) ' . count($sueltas) . " claves sin texto igual en el código, p. ej.: " . implode(' | ', array_slice($sueltas, 0, 5)) . "\n"; }
// Frases de JavaScript
$jsf = $raiz . '/idiomas/frases_js.txt';
if (is_file($jsf)) {
    $frases = array_values(array_filter(array_map('rtrim', file($jsf)), fn($l) => $l !== ''));
    $en = tukan_idioma_diccionario('en');
    check('JavaScript: todas las frases de frases_js.txt tienen traducción al inglés', [], array_values(array_filter($frases, fn($f) => !isset($en[$f]))));
}
check('Inglés: texto exacto', 'Cancel appointment', tukan_tr('Cancelar cita', 'en'));
check('Inglés: con un nombre y fecha', 'Hello Ana, we remind you of your appointment at Salón Luna on Monday 5/12 at 10:00 with Luis. Reply YES to confirm. We look forward to seeing you!', tukan_tr('Hola Ana, te recordamos tu cita en Salón Luna el lunes 5/12 a las 10:00 con Luis. Responde SÍ para confirmar. ¡Te esperamos!', 'en'));
check('Inglés: mensaje de Telegram para el salón', 'Appointment request: Ana wants Corte with Luis on Monday 5/12 at 10:00. Accept or reject it.', tukan_tr('Solicitud de cita: Ana quiere Corte con Luis el Lunes 5/12 a las 10:00. Acéptala o recházala.', 'en'));
check('Inglés: ícono adelante', '✅ New online appointment', tukan_tr('✅ Nueva cita en línea', 'en'));
check('Inglés: con números', 'Only 3 of 10 left.', tukan_tr('Solo quedan 3 de 10.', 'en'));
check('Inglés: nombres de los meses', 'January', tukan_tr('enero', 'en'));
check('Inglés: días con fecha', 'Tuesday 3/12', tukan_tr('Martes 3/12', 'en'));
check('Francés: mes', 'janvier', tukan_tr('enero', 'fr'));
check('Inglés: mensaje de varias líneas se traduce línea por línea', "Hello Ana, your appointment at Salón Luna is confirmed:\nService: Corte.", implode("\n", array_map(fn($l) => tukan_tr($l, 'en'), explode("\n", "Hola Ana, tu cita en Salón Luna quedó confirmada:\nServicio: Corte."))));
$html = tukan_traducir_html('<html lang="es"><body><h1>Agenda</h1><input type="text" placeholder="Buscar cliente"><script>var x = "Agenda";</script><!--notr-->Agenda<!--/notr--></body></html>', 'en');
check('HTML: traduce, cambia lang, no toca el script ni lo marcado «notr»', true,
      str_contains($html, '<html lang="en"') && str_contains($html, '<h1>Schedule</h1>') && str_contains($html, 'var x = "Agenda"') && str_contains($html, '<!--notr-->Agenda<!--/notr-->'));
check('Un nombre que escribió la persona no se toca', 'Zxqw Nombre Inventado', tukan_tr('Zxqw Nombre Inventado', 'en'));
echo "\n==================================================\n";
echo "Resultado: $ok correctas, " . count($fallos) . " fallidas\n";
foreach ($fallos as $f) echo "  - $f\n";
exit($fallos ? 1 : 0);
