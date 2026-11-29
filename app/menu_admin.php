<?php
/**
 * Menú del SUPERADMINISTRADOR (Panel Tukán de TuSalón, 29 nov 2026): una sola definición para el menú lateral del kit común
 * y para los botones grandes del Inicio del panel. Formato: [título, [[ruta, texto, emoji, ayuda], …]].
 */
function tk_menu_admin(): array
{
    if (en_app_ios()) {   // App de iPhone (regla 3.1.1 de Apple, 29 nov 2026): sin Inicio (ingresos y demos), Nueva demo ni Planes y precios
        return [['Clientes', [['admin_salones', 'Salones', '🏢', 'Todos los clientes y entrar a su panel']]],
                ['Ajustes', [['admin_faq', 'Preguntas frecuentes (IA)', '🤖', 'Preguntas frecuentes del asistente de ayuda']]]];
    }
    return [
        ['Principal', [['admin', 'Inicio', '🏠', 'Cifras y pedidos de demo']]],
        ['Clientes', [['admin_salones', 'Salones', '🏢', 'Todos los clientes: plan, módulos y entrar a su panel'], ['admin_nuevo', 'Nueva demo', '➕', 'Crear una demo para un cliente']]],
        ['Ventas y ajustes', [['admin_planes', 'Planes y precios', '💳', 'Precios, módulos y planes del programa'], ['admin_faq', 'Preguntas frecuentes (IA)', '🤖', 'Preguntas frecuentes del asistente de ayuda']]],
    ];
}

/** A qué opción del menú del súper pertenece la pantalla actual. */
function tk_menu_admin_actual(string $ruta): string
{
    return ['admin_salon' => 'admin_salones', 'admin_entrar' => 'admin_salones'][$ruta] ?? $ruta;
}

/** Botones grandes con ícono para ir a cada sección, en una sola rejilla (3 columnas en celular, 6 en escritorio). $contadores: ruta => número. */
function tk_botones_ir(array $menu, array $contadores = [], string $sin = ''): string
{
    $h = '<section class="tk-ir-seccion"><h2 class="tk-ir-titulo">Ir a</h2><div class="tk-ir">';
    foreach ($menu as [, $opciones]) {
        foreach ($opciones as [$r, $texto, $emoji, $ayuda]) {
            if ($r === $sin) continue;
            $n = (int) ($contadores[$r] ?? 0);
            $h .= '<a class="tk-ir-boton" href="' . e(url($r)) . '"><span class="tk-ir-ico" aria-hidden="true">' . $emoji . '</span><b>' . e($texto) . '</b>'
                . ($ayuda !== '' ? '<small>' . e($ayuda) . '</small>' : '') . ($n > 0 ? '<span class="tk-globito">' . $n . '</span>' : '') . '</a>';
        }
    }
    return $h . '</div></section>';
}
