<?php
declare(strict_types=1);

namespace TuSalon;

use PDO;

/**
 * Tukán Idiomas v2 en los mensajes que salen del programa (WhatsApp, Telegram): el idioma es el del salón (columna `idioma` de salones),
 * no el de quien mira la pantalla. Sirve también en las tareas automáticas (cron), donde no hay página ni sesión.
 */
final class Idioma
{
    /** Carga la pieza compartida y le dice dónde están los diccionarios (una sola vez). */
    public static function cargar(): void
    {
        static $listo = false;
        if ($listo) return;
        $listo = true;
        require_once __DIR__ . '/tukan_idiomas.php';
        if (!tukan_idioma_config()['dir']) tukan_idioma_config(['dir' => dirname(__DIR__) . '/idiomas']);
    }

    /** Idioma guardado del salón ('es' si no tiene o si la base todavía no tiene la columna). */
    public static function deNegocio(PDO $db, int $id): string
    {
        static $c = [];
        if (!isset($c[$id])) {
            try {
                $st = $db->prepare('SELECT idioma FROM salones WHERE id = ?');
                $st->execute([$id]);
                $l = (string) $st->fetchColumn();
            } catch (\Throwable) {
                $l = '';
            }
            self::cargar();
            $c[$id] = isset(tukan_idiomas()[$l]) ? $l : 'es';
        }
        return $c[$id];
    }

    /** Traduce un mensaje (de una o varias líneas) al idioma dado. Lo que no tiene traducción se queda en español. */
    public static function tr(string $texto, ?string $idioma): string
    {
        if ($idioma === null || $idioma === '' || $idioma === 'es') return $texto;
        self::cargar();
        return implode("\n", array_map(fn (string $l) => tukan_tr($l, $idioma), explode("\n", $texto)));
    }
}
