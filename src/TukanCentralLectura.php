<?php
declare(strict_types=1);

namespace TuSalon;


/**
 * Operaciones de SOLO LECTURA del conector con el Panel Tukán Central, para el bot de soporte (29 nov 2026).
 * Devuelven resultado.mensajes = lista de textos listos para WhatsApp (máximo 6, cada uno de 3500 letras o menos), en español.
 * No escriben nada en las tablas del salón (ni siquiera en registro_admin: TukanCentralV2::ejecutar() salta la auditoría
 * cuando la operación dice 'solo_lectura'); solo ven el salón del cliente_id.
 *   consultar_agenda_dia   datos: fecha? (AAAA-MM-DD, por defecto hoy)   → citas del día (Agenda::delDia)
 * Se usa como trait dentro de TukanCentralV2.
 */
trait TukanCentralLectura
{
    private const WA_MAX_LETRAS = 3500;
    private const WA_MAX_MENSAJES = 6;

    /** Parte título + bloques en mensajes de WhatsApp (≤ 3500 letras, ≤ 6). */
    private static function waPaginar(string $titulo, array $bloques, string $pie = ''): array
    {
        $mensajes = [];
        $act = $titulo;
        $usados = 0;
        foreach ($bloques as $b) {
            $b = mb_substr($b, 0, 1200);
            if (mb_strlen($act . $b . $pie) > self::WA_MAX_LETRAS - 90) {
                if (count($mensajes) + 1 >= self::WA_MAX_MENSAJES) break;
                $mensajes[] = $act;
                $act = "*(continúa)*\n";
            }
            $act .= $b;
            $usados++;
        }
        $resto = count($bloques) - $usados;
        if ($resto > 0) $act .= "\n\n…y $resto más (se ven completas en el programa).";
        $mensajes[] = mb_substr($act . $pie, 0, self::WA_MAX_LETRAS);
        return $mensajes;
    }

    /** Citas de un día del salón, de la hora más temprana a la más tarde. datos: fecha? */
    private function opConsultarAgendaDia(int $id, array $d): array
    {
        $f = $d['fecha'] ?? null;
        if ($f !== null && $f !== '') {
            $ok = is_string($f) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && checkdate((int) substr($f, 5, 2), (int) substr($f, 8, 2), (int) substr($f, 0, 4));
            if (!$ok) throw TukanCentralError::campo('datos.fecha', 'La fecha debe ser AAAA-MM-DD.');
        }
        $hoy = $this->hoy->format('Y-m-d');
        $fecha = ($f === null || $f === '') ? $hoy : (string) $f;
        $salon = (string) $this->db->query("SELECT nombre FROM salones WHERE id = $id")->fetchColumn();
        $dia = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'][(int) date('w', strtotime($fecha))];
        $mes = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'][(int) date('n', strtotime($fecha))];
        $cuando = ($fecha === $hoy ? 'hoy, ' : '') . "$dia " . (int) date('j', strtotime($fecha)) . " de $mes";
        $titulo = '✂️ *' . mb_strtoupper($salon) . ' — AGENDA ' . ($fecha === $hoy ? 'DE HOY' : 'DEL DÍA') . "*\n$cuando\n";

        $todas = (new Agenda($this->db))->delDia($id, $fecha);
        $citas = array_values(array_filter($todas, fn($c) => !in_array($c['estado'], ['cancelada', 'rechazada'], true)));
        $canceladas = count($todas) - count($citas);
        if (!$citas) {
            $m = $titulo . "\nNo hay citas agendadas para " . ($fecha === $hoy ? 'hoy' : 'ese día') . '.'
                . ($canceladas ? "\n($canceladas cancelada" . ($canceladas === 1 ? '' : 's') . ')' : '');
            return $this->respuestaLectura('Sin citas ese día.', [$m], 0, ['fecha' => $fecha, 'citas' => []]);
        }
        $estados = ['pendiente' => '⏳ por aceptar', 'reservada' => '📅 reservada', 'confirmada' => '✅ confirmada', 'atendida' => '💈 atendida', 'no_asistio' => '🚫 no vino'];
        $bloques = [];
        $lista = [];
        $total = 0.0;
        foreach ($citas as $c) {
            $ini = substr((string) $c['inicio'], 11, 5);
            $fin = substr((string) $c['fin'], 11, 5);
            $precio = (float) $c['precio'];
            $total += $c['estado'] === 'no_asistio' ? 0 : $precio;
            $cli = trim((string) ($c['cliente'] ?? '')) !== '' ? (string) $c['cliente'] : 'Sin nombre';
            $bloques[] = "\n🕒 {$ini}–{$fin} · *$cli*" . ($c['servicios'] ? "\n   ✂️ " . $c['servicios'] : '')
                . "\n   👤 " . $c['profesional'] . ($precio > 0 ? ' · $' . number_format($precio, 2, '.', '') : '')
                . "\n   " . ($estados[$c['estado']] ?? $c['estado']) . (trim((string) ($c['telefono'] ?? '')) !== '' ? ' · 📞 ' . $c['telefono'] : '') . "\n";
            $lista[] = ['cita_id' => (int) $c['id'], 'inicio' => $ini, 'fin' => $fin, 'cliente' => $cli, 'servicios' => $c['servicios'], 'profesional' => $c['profesional'],
                        'estado' => $c['estado'], 'precio' => round($precio, 2)];
        }
        $titulo .= count($citas) . ' cita' . (count($citas) === 1 ? '' : 's') . ' · $' . number_format($total, 2, '.', '') . ' por servicios'
                 . ($canceladas ? " · $canceladas cancelada" . ($canceladas === 1 ? '' : 's') : '') . "\n";
        return $this->respuestaLectura(count($citas) . ' cita(s).', self::waPaginar($titulo, $bloques), count($citas),
            ['fecha' => $fecha, 'citas' => $lista, 'total_servicios' => round($total, 2)]);
    }

    private function respuestaLectura(string $mensaje, array $mensajes, int $total, array $extra = []): array
    {
        return ['mensaje' => $mensaje, 'sin_cambios' => true, 'solo_lectura' => true, 'auditoria' => '',
                'resultado' => ['mensajes' => $mensajes, 'total' => $total] + $extra];
    }
}
