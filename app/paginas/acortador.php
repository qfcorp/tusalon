<?php
/**
 * «🔗 Achicar enlaces» (src/tukan_acortador.php, 12 dic 2026). La ruta ya exige sesión y el módulo «acortador» encendido (public/index.php
 * y Modulos::RUTAS); apagado, sale «No está en tu plan».
 *   POST: los pedidos de la pantalla y del botón bajo las cajas de texto (con el CSRF del programa) → JSON. CSRF malo → JSON 403.
 *   GET:  la pantalla dentro del diseño de TuSalón.
 */
if (es_post()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!hash_equals(token_csrf(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'La página caducó. Recárguela e intente otra vez.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(tukan_acortador_atender($_POST), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
vista('acortador', [], 'Achicar enlaces · TuSalón');
