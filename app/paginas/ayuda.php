<?php
use TuSalon\Ia;

/**
 * Ayuda («¿En qué le ayudamos?») para TODOS los planes: responde con las preguntas frecuentes guardadas, la IA con el
 * manual (src/Ia.php, compartido/tukan_ia.php) o el manual tal cual. Nunca dice por qué no usó la IA.
 */
$sid = (int) $u['salon_id'];
$pregunta = '';
$respuesta = null;
$error = null;
if (es_post()) {
    verificar_csrf();
    $pregunta = trim(mb_substr((string) ($_POST['pregunta'] ?? ''), 0, 500));
    if ($pregunta === '') {
        $error = 'Escriba su pregunta.';
    } elseif (!Ia::puedePreguntar($_SESSION)) {
        $error = 'Espere un minuto antes de preguntar otra vez, por favor.';
    } else {
        $respuesta = Ia::ayuda(db(), $sid, $pregunta);
        // App de iPhone (regla 3.1.1 de Apple, 29 nov 2026): la Ayuda no contesta con precios, planes ni cómo pagar o contratar Tukán
        if (en_app_ios() && preg_match(AYUDA_VENTA_IOS, (string) $respuesta['respuesta'])) $respuesta['respuesta'] = AYUDA_NEUTRA_IOS;
    }
}
vista('ayuda', compact('pregunta', 'respuesta', 'error'), 'Ayuda · TuSalón');
