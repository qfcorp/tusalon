<?php
declare(strict_types=1);

namespace TuSalon;

use PDO;
use RuntimeException;

/**
 * Cobro por no venir (módulo «cobro_no_show», 19 dic 2026).
 *
 *  - Política: hasta cuántas horas antes se cancela sin multa (salones.horas_cancelacion, la misma de siempre del enlace de la cita)
 *    y cuánto se cobra (salones.multa_tipo fijo | porcentaje del valor de la cita, salones.multa_valor; 0 = sin multa).
 *  - Si el cliente NO VINO (el salón marca «No asistió») o CANCELÓ TARDE (desde su enlace, aceptando la multa, o el salón con
 *    «Canceló tarde»): se crea una multa para esa cita.
 *      · Si ya pagó un anticipo (módulo «Anticipo en línea»), el anticipo se queda como multa (ya entró a la caja el día que lo
 *        pagó; la cita pasa a anticipo «retenido»). Si la multa es mayor, lo que falta queda pendiente.
 *      · Si no hubo anticipo, la multa queda PENDIENTE en su ficha y se cobra en su próxima visita (aviso al cobrar): entra a la
 *        caja como ingreso «multa».
 *  - Volver a abrir la cita anula su multa (y el anticipo vuelve a estar disponible). El dueño puede perdonar una multa.
 *  - Lo que ya hacía TuSalón con las faltas sigue igual: contarlas, bloquear las reservas en línea tras N faltas, perdonarlas y
 *    pedir anticipo «solo a quienes ya faltaron». Este módulo agrega el cobro.
 */
final class Multas
{
    public const MOTIVOS = ['no_vino' => 'No vino', 'cancelo_tarde' => 'Canceló tarde'];
    public const ESTADOS = ['pendiente' => 'Por cobrar', 'cobrada' => 'Cobrada', 'perdonada' => 'Perdonada', 'anulada' => 'Anulada'];

    public function __construct(private PDO $db) {}

    private static function r(float $v): float
    {
        return round($v + 0.0000001, 2);
    }

    public function config(int $salonId): array
    {
        $st = $this->db->prepare('SELECT multa_tipo, multa_valor, multa_cancela_tarde, multa_texto, horas_cancelacion FROM salones WHERE id = ?');
        $st->execute([$salonId]);
        $c = $st->fetch() ?: ['multa_tipo' => 'fijo', 'multa_valor' => 0, 'multa_cancela_tarde' => true, 'multa_texto' => null, 'horas_cancelacion' => 0];
        $c['multa_valor'] = (float) $c['multa_valor'];
        $c['multa_cancela_tarde'] = (bool) $c['multa_cancela_tarde'];
        $c['horas_cancelacion'] = (int) $c['horas_cancelacion'];
        return $c;
    }

    public function guardarConfig(int $salonId, array $d): void
    {
        $tipo = (string) ($d['multa_tipo'] ?? 'fijo');
        $valor = round((float) str_replace(',', '.', (string) ($d['multa_valor'] ?? 0)), 2);
        $horas = (int) ($d['horas_cancelacion'] ?? 2);
        $texto = trim((string) ($d['multa_texto'] ?? ''));
        if (!in_array($tipo, ['fijo', 'porcentaje'], true)) throw new RuntimeException('Elige si la multa es un valor fijo o un porcentaje.');
        if ($valor < 0) throw new RuntimeException('La multa no puede ser negativa.');
        if ($tipo === 'porcentaje' && $valor > 100) throw new RuntimeException('El porcentaje de la multa debe estar entre 0 % y 100 %.');
        if ($tipo === 'fijo' && $valor > 500) throw new RuntimeException('La multa fija debe estar entre $0 y $500.');
        if ($horas < 0 || $horas > 72) throw new RuntimeException('Las horas para cancelar sin multa deben estar entre 0 y 72.');
        $this->db->prepare('UPDATE salones SET multa_tipo = ?, multa_valor = ?, multa_cancela_tarde = ?, multa_texto = ?, horas_cancelacion = ? WHERE id = ?')
                 ->execute([$tipo, $valor, !empty($d['multa_cancela_tarde']) ? 'true' : 'false', mb_substr($texto, 0, 300) ?: null, $horas, $salonId]);
    }

    /** ¿Cobra multas este salón? (módulo encendido y multa mayor a 0). */
    public function activa(int $salonId): bool
    {
        return (new Modulos($this->db))->activo($salonId, 'cobro_no_show') && $this->config($salonId)['multa_valor'] > 0;
    }

    /** Multa para una cita de este valor según la política. */
    public function montoPara(int $salonId, float $totalCita): float
    {
        $c = $this->config($salonId);
        if ($c['multa_valor'] <= 0) return 0.0;
        return self::r($c['multa_tipo'] === 'porcentaje' ? max(0, $totalCita) * $c['multa_valor'] / 100 : $c['multa_valor']);
    }

    /** Texto de la política para el cliente (al reservar y en el enlace de su cita). '' si el salón no cobra multas. */
    public function textoPolitica(int $salonId): string
    {
        if (!$this->activa($salonId)) return '';
        $c = $this->config($salonId);
        $cuanto = $c['multa_tipo'] === 'porcentaje'
            ? 'el ' . rtrim(rtrim(number_format($c['multa_valor'], 2, ',', '.'), '0'), ',') . ' % del valor de tu cita'
            : '$' . number_format($c['multa_valor'], 2, ',', '.');
        $h = $c['horas_cancelacion'];
        $t = $h > 0
            ? 'Puedes cancelar sin multa hasta ' . $h . ' ' . ($h === 1 ? 'hora' : 'horas') . ' antes de tu cita. '
              . ($c['multa_cancela_tarde'] ? 'Si no llegas o cancelas después, se cobra ' : 'Si no llegas, se cobra ') . $cuanto . '.'
            : 'Si no llegas a tu cita, se cobra ' . $cuanto . '.';
        if ((new Modulos($this->db))->activo($salonId, 'anticipos')) $t .= ' Si pagaste un anticipo, se queda como multa.';
        if (trim((string) $c['multa_texto']) !== '') $t .= ' ' . trim((string) $c['multa_texto']);
        return $t;
    }

    /** Valor de los servicios de la cita. */
    private function totalCita(int $citaId): float
    {
        $st = $this->db->prepare('SELECT COALESCE(sum(precio),0) FROM cita_servicios WHERE cita_id = ?');
        $st->execute([$citaId]);
        return (float) $st->fetchColumn();
    }

    /**
     * ¿Puede el cliente cancelar tarde desde su enlace pagando la multa? Devuelve el monto de la multa o null si no se puede.
     * (Solo con el módulo encendido, multa > 0, «cancelar tarde también tiene multa» y antes de que empiece la cita.)
     */
    public function multaPorCancelarTarde(array $cita, ?\DateTimeImmutable $ahora = null): ?float
    {
        $ahora ??= new \DateTimeImmutable();
        $sid = (int) $cita['salon_id'];
        if (!$this->activa($sid) || !$this->config($sid)['multa_cancela_tarde'] || empty($cita['cliente_id'])) return null;
        if (!in_array($cita['estado'], ['pendiente', 'reservada', 'confirmada'], true)) return null;
        if (new \DateTimeImmutable($cita['inicio']) <= $ahora) return null;
        return $this->montoPara($sid, $this->totalCita((int) $cita['id']));
    }

    /**
     * Crea la multa de una cita (no vino o canceló tarde). Devuelve la fila o null si no corresponde (módulo apagado, sin multa,
     * sin cliente). Si la cita ya tenía una multa anulada, la vuelve a poner.
     */
    public function registrar(int $salonId, int $citaId, string $motivo): ?array
    {
        if (!isset(self::MOTIVOS[$motivo])) throw new RuntimeException('Motivo de multa no válido.');
        if (!$this->activa($salonId)) return null;
        $st = $this->db->prepare('SELECT id, cliente_id, anticipo, anticipo_estado FROM citas WHERE id = ? AND salon_id = ?');
        $st->execute([$citaId, $salonId]);
        $c = $st->fetch();
        if (!$c || !$c['cliente_id']) return null;
        $st = $this->db->prepare('SELECT * FROM multas WHERE cita_id = ?');
        $st->execute([$citaId]);
        $antes = $st->fetch();
        if ($antes && $antes['estado'] !== 'anulada') return $antes;   // ya tenía su multa

        $monto = $this->montoPara($salonId, $this->totalCita($citaId));
        $delAnticipo = 0.0;
        if ($c['anticipo_estado'] === 'pagado' && (float) $c['anticipo'] > 0) {
            // El anticipo ya entró a la caja el día que se pagó: se queda como multa
            $delAnticipo = self::r((float) $c['anticipo']);
            $this->db->prepare("UPDATE citas SET anticipo_estado = 'retenido' WHERE id = ?")->execute([$citaId]);
        }
        $pendiente = self::r(max(0, $monto - $delAnticipo));
        $total = self::r($delAnticipo + $pendiente);
        $estado = $pendiente > 0 ? 'pendiente' : 'cobrada';
        if ($antes) {
            $this->db->prepare('UPDATE multas SET motivo = ?, monto = ?, del_anticipo = ?, pendiente = ?, estado = ?, creada_en = now(),
                                       cobrada_en = CASE WHEN ? = \'cobrada\' THEN now() END, metodo_pago = NULL, ingreso_id = NULL WHERE id = ?')
                     ->execute([$motivo, $total, $delAnticipo, $pendiente, $estado, $estado, $antes['id']]);
        } else {
            $this->db->prepare('INSERT INTO multas (salon_id, cliente_id, cita_id, motivo, monto, del_anticipo, pendiente, estado, cobrada_en)
                                VALUES (?,?,?,?,?,?,?,?, CASE WHEN ? = \'cobrada\' THEN now() END)')
                     ->execute([$salonId, $c['cliente_id'], $citaId, $motivo, $total, $delAnticipo, $pendiente, $estado, $estado]);
        }
        return $this->deCita($salonId, $citaId);
    }

    public function deCita(int $salonId, int $citaId): ?array
    {
        $st = $this->db->prepare('SELECT * FROM multas WHERE cita_id = ? AND salon_id = ?');
        $st->execute([$citaId, $salonId]);
        return $st->fetch() ?: null;
    }

    /** Al volver a abrir la cita: la multa se anula (el anticipo vuelve a estar disponible y un cobro hecho se anula en la caja). */
    public function anularDeCita(int $salonId, int $citaId): void
    {
        $m = $this->deCita($salonId, $citaId);
        if (!$m || $m['estado'] === 'anulada') return;
        if ((float) $m['del_anticipo'] > 0) {
            $this->db->prepare("UPDATE citas SET anticipo_estado = 'pagado' WHERE id = ? AND anticipo_estado = 'retenido'")->execute([$citaId]);
        }
        if ($m['ingreso_id']) $this->db->prepare('UPDATE ingresos SET anulado = true WHERE id = ?')->execute([$m['ingreso_id']]);
        $this->db->prepare("UPDATE multas SET estado = 'anulada' WHERE id = ?")->execute([$m['id']]);
    }

    /** Multas por cobrar de un cliente (con la fecha de la cita). */
    public function pendientesDe(int $salonId, int $clienteId): array
    {
        $st = $this->db->prepare("SELECT m.*, c.inicio FROM multas m JOIN citas c ON c.id = m.cita_id
                                   WHERE m.salon_id = ? AND m.cliente_id = ? AND m.estado = 'pendiente' AND m.pendiente > 0 ORDER BY c.inicio");
        $st->execute([$salonId, $clienteId]);
        return $st->fetchAll();
    }

    public function totalPendiente(int $salonId, int $clienteId): float
    {
        return self::r(array_sum(array_map(fn($m) => (float) $m['pendiente'], $this->pendientesDe($salonId, $clienteId))));
    }

    /** Todas las multas de un cliente (las más nuevas primero). */
    public function deCliente(int $salonId, int $clienteId, int $limite = 20): array
    {
        $st = $this->db->prepare('SELECT m.*, c.inicio FROM multas m JOIN citas c ON c.id = m.cita_id
                                   WHERE m.salon_id = ? AND m.cliente_id = ? ORDER BY c.inicio DESC LIMIT ' . (int) $limite);
        $st->execute([$salonId, $clienteId]);
        return $st->fetchAll();
    }

    /**
     * Cobra las multas pendientes del cliente (todas o las de $ids): cada una entra a la caja como ingreso «multa».
     * Devuelve el total cobrado.
     */
    public function cobrar(int $salonId, int $clienteId, string $metodo, ?array $ids = null, ?string $fecha = null): float
    {
        $metodo = in_array($metodo, Fidelidad::METODOS, true) ? $metodo : 'efectivo';
        $fecha ??= date('Y-m-d H:i:s');
        $st = $this->db->prepare('SELECT nombre FROM clientes WHERE id = ? AND salon_id = ?');
        $st->execute([$clienteId, $salonId]);
        $nombre = $st->fetchColumn();
        if ($nombre === false) throw new RuntimeException('No se encontró el cliente.');
        $propia = !$this->db->inTransaction();
        if ($propia) $this->db->beginTransaction();
        try {
            $total = 0.0;
            $sel = $this->db->prepare("SELECT m.*, c.inicio FROM multas m JOIN citas c ON c.id = m.cita_id
                                        WHERE m.salon_id = ? AND m.cliente_id = ? AND m.estado = 'pendiente' AND m.pendiente > 0 FOR UPDATE OF m");
            $sel->execute([$salonId, $clienteId]);
            $ins = $this->db->prepare("INSERT INTO ingresos (salon_id, fecha, concepto, referencia_id, cliente_id, descripcion, metodo_pago, monto)
                                       VALUES (?,?,'multa',?,?,?,?,?) RETURNING id");
            $upd = $this->db->prepare("UPDATE multas SET estado = 'cobrada', cobrada_en = ?, metodo_pago = ?, ingreso_id = ?, pendiente = 0 WHERE id = ?");
            foreach ($sel->fetchAll() as $m) {
                if ($ids !== null && !in_array((int) $m['id'], array_map('intval', $ids), true)) continue;
                $ins->execute([$salonId, $fecha, $m['id'], $clienteId,
                               mb_substr('Multa de ' . $nombre . ' · ' . mb_strtolower(self::MOTIVOS[$m['motivo']]) . ' el ' . (new \DateTimeImmutable($m['inicio']))->format('d/m'), 0, 200),
                               $metodo, $m['pendiente']]);
                $upd->execute([$fecha, $metodo, (int) $ins->fetchColumn(), $m['id']]);
                $total += (float) $m['pendiente'];
            }
            if ($propia) $this->db->commit();
            return self::r($total);
        } catch (\Throwable $e) {
            if ($propia) $this->db->rollBack();
            throw $e;
        }
    }

    public function perdonar(int $salonId, int $multaId): void
    {
        $st = $this->db->prepare("UPDATE multas SET estado = 'perdonada' WHERE id = ? AND salon_id = ? AND estado = 'pendiente'");
        $st->execute([$multaId, $salonId]);
        if ($st->rowCount() !== 1) throw new RuntimeException('Esa multa ya no está por cobrar.');
    }

    /**
     * Reporte de faltas y multas de un período [desde, hasta): faltas y cancelaciones (de la agenda), multas por motivo,
     * cobradas (del anticipo + cobradas en caja), por cobrar y perdonadas, y la lista.
     */
    public function reporte(int $salonId, string $desde, string $hasta): array
    {
        $q = function (string $sql, array $p) { $st = $this->db->prepare($sql); $st->execute($p); return $st; };
        $p = [$salonId, $desde, $hasta];
        $faltas = (int) $q("SELECT count(*) FROM citas WHERE salon_id = ? AND estado = 'no_asistio' AND inicio >= ? AND inicio < ?", $p)->fetchColumn();
        $cancel = (int) $q("SELECT count(*) FROM citas WHERE salon_id = ? AND estado = 'cancelada' AND cancelada_por = 'cliente' AND inicio >= ? AND inicio < ?", $p)->fetchColumn();
        $lista = $q("SELECT m.*, c.inicio, cl.nombre AS cliente, cl.id AS cliente_id, p.nombre AS profesional
                       FROM multas m JOIN citas c ON c.id = m.cita_id JOIN clientes cl ON cl.id = m.cliente_id JOIN profesionales p ON p.id = c.profesional_id
                      WHERE m.salon_id = ? AND c.inicio >= ? AND c.inicio < ? AND m.estado <> 'anulada' ORDER BY c.inicio DESC", $p)->fetchAll();
        $r = ['faltas' => $faltas, 'cancelaciones_cliente' => $cancel, 'multas' => count($lista),
              'no_vino' => 0, 'cancelo_tarde' => 0, 'monto' => 0.0, 'del_anticipo' => 0.0, 'cobrado_caja' => 0.0,
              'por_cobrar' => 0.0, 'perdonado' => 0.0, 'lista' => $lista];
        foreach ($lista as $m) {
            $r[$m['motivo']]++;
            $r['monto'] += (float) $m['monto'];
            $r['del_anticipo'] += (float) $m['del_anticipo'];
            if ($m['estado'] === 'cobrada') $r['cobrado_caja'] += (float) $m['monto'] - (float) $m['del_anticipo'];
            if ($m['estado'] === 'pendiente') $r['por_cobrar'] += (float) $m['pendiente'];
            if ($m['estado'] === 'perdonada') $r['perdonado'] += (float) $m['pendiente'];
        }
        foreach (['monto', 'del_anticipo', 'cobrado_caja', 'por_cobrar', 'perdonado'] as $k) $r[$k] = self::r($r[$k]);
        $r['cobrado'] = self::r($r['del_anticipo'] + $r['cobrado_caja']);
        return $r;
    }
}
