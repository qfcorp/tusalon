<?php
// Solo pruebas (tests/prueba_web_acortador.sh): el acortador (YOURLS) es FALSO. Se carga (tests/router_acortador.php) antes del
// programa; la pieza guarda la opción 'http' y app/bootstrap.php solo cambia las demás. Anota cada enlace en TKA_FALSO_LOG (una línea JSON).
require_once dirname(__DIR__) . '/src/tukan_acortador.php';
tukan_acortador_config(['http' => function (array $d): array {
    if (($d['action'] ?? '') === 'db-stats') return [200, ['db-stats' => ['total_links' => 0]]];
    if ($f = getenv('TKA_FALSO_LOG')) file_put_contents($f, json_encode(['keyword' => $d['keyword'] ?? '', 'url' => $d['url'] ?? '']) . "\n", FILE_APPEND | LOCK_EX);
    return [200, ['status' => 'success', 'url' => ['keyword' => (string) ($d['keyword'] ?? ''), 'url' => (string) ($d['url'] ?? '')]]];
}]);
