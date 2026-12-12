<?php
// Solo para tests/prueba_web_acortador.sh: el router de pruebas (tests/router.php) con el acortador FALSO cargado antes del programa.
$ruta = __DIR__ . '/../public' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($ruta !== __DIR__ . '/../public/' && is_file($ruta)) return false;
require __DIR__ . '/acortador_falso.php';
require __DIR__ . '/router.php';
