<?php
declare(strict_types=1);

namespace TuSalon;

use PDO;
use RuntimeException;

/**
 * Lista de espera (módulo «lista_espera», 19 dic 2026).
 *
 *  - Se anota quien quiere un día (y un servicio, y si quiere un peluquero y una franja de horas) que no tiene hora libre: el
 *    salón a mano (página Lista de espera) o el cliente solo desde la página de reservas (si «Reservas en línea» está encendido).
 *  - Cuando se cancela o se libera una cita, el programa calcula qué personas de la lista caben en las horas libres de ese día
 *    (con las mismas reglas de las reservas: horario, almuerzo, vacaciones, anticipación) y las muestra con el botón «Avisar».
 *  - «Avisar» guarda la oferta (peluquero + hora) y deja listo el WhatsApp de un toque (y, si el cliente conectó su Telegram y el
 *    módulo de Telegram está encendido, se lo manda también por ahí) con su enlace /?r=espera&t=<token>.
 *  - Con el enlace el cliente toma el turno: la cita se crea con el bloqueo de siempre (Agenda::crearCita), así que si varios
 *    tocan a la vez, el PRIMERO que confirma se queda con la hora y a los demás se les dice que sigan esperando.
 */
final class ListaEspera
{
    public const ESTADOS = ['esperando' => 'Esperando', 'avisado' => 'Avisado', 'tomo' => 'Tomó el turno', 'salio' => 'Se borró', 'quitado' => 'Quitado'];
    /** Máximo de anotaciones activas por celular desde la página pública. */
    public const MAX_ONLINE = 3;

    public function __construct(private PDO $db) {}

    public static function nuevoToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Anota a alguien. $d: cliente_id? | nombre + telefono, fecha (AAAA-MM-DD), servicio_id, profesional_id? (0 = cualquiera),
     * desde?, hasta? (HH:MM), notas?. $origen 'local' (el salón) u 'online' (el cliente desde la página de reservas).
     * Devuelve la fila guardada (con su token).
     */
    public function anotar(int $salonId, array $d, string $origen = 'local', ?\DateTimeImmutable $ahora = null): array
    {
        $ahora ??= new \DateTimeImmutable();
        $origen = $origen === 'online' ? 'online' : 'local';
        $clienteId = (int) ($d['cliente_id'] ?? 0) ?: null;
        $nombre = trim((string) ($d['nombre'] ?? ''));
        $tel = trim((string) ($d['telefono'] ?? ''));
        if ($clienteId) {
            $st = $this->db->prepare('SELECT nombre, telefono FROM clientes WHERE id = ? AND salon_id = ?');
            $st->execute([$clienteId, $salonId]);
            $c = $st->fetch();
            if (!$c) throw new RuntimeException('No se encontró el cliente.');
            $nombre = $c['nombre'];
            $tel = $tel !== '' ? $tel : (string) $c['telefono'];
        }
        if (mb_strlen($nombre) < 2) throw new RuntimeException('Escribe el nombre.');
        $telN = WhatsApp::normalizarTelefono($tel);
        if ($telN === null && ($origen === 'online' || $tel !== '')) throw new RuntimeException('Escribe un celular válido, por ejemplo 0991234567.');
        $fecha = (string) ($d['fecha'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !strtotime($fecha)) throw new RuntimeException('Elige el día.');
        if ($fecha < $ahora->format('Y-m-d')) throw new RuntimeException('Ese día ya pasó.');
        if ($fecha > $ahora->modify('+60 days')->format('Y-m-d')) throw new RuntimeException('Elige un día de los próximos 60 días.');
        $servicioId = (int) ($d['servicio_id'] ?? 0);
        $st = $this->db->prepare('SELECT id FROM servicios WHERE id = ? AND salon_id = ? AND activo' . ($origen === 'online' ? ' AND reserva_online' : ''));
        $st->execute([$servicioId, $salonId]);
        if (!$st->fetchColumn()) throw new RuntimeException('Elige un servicio.');
        $profId = (int) ($d['profesional_id'] ?? 0) ?: null;
        $agenda = new Agenda($this->db);
        if ($profId) {
            $st = $this->db->prepare('SELECT 1 FROM profesionales WHERE id = ? AND salon_id = ? AND activo');
            $st->execute([$profId, $salonId]);
            if (!$st->fetchColumn()) throw new RuntimeException('Ese peluquero no existe en este salón.');
            if (!in_array($servicioId, array_map('intval', array_column($agenda->serviciosDe($salonId, $profId), 'id')), true)) {
                throw new RuntimeException('Ese peluquero no hace ese servicio. Elige otro o «Con cualquiera».');
            }
        }
        $desde = trim((string) ($d['desde'] ?? '')) ?: null;
        $hasta = trim((string) ($d['hasta'] ?? '')) ?: null;
        foreach ([$desde, $hasta] as $h) if ($h !== null && !preg_match('/^\d{2}:\d{2}$/', $h)) throw new RuntimeException('Revisa las horas de la franja.');
        if ($desde && $hasta && $hasta <= $desde) throw new RuntimeException('La hora «hasta» debe ser después de «desde».');

        // Cliente: el elegido, o el que ya tiene ese celular (no se crean fichas nuevas al anotarse)
        if (!$clienteId && $telN) {
            $st = $this->db->prepare("SELECT id FROM clientes WHERE salon_id = ? AND profesional_privado_id IS NULL
                                       AND regexp_replace(COALESCE(telefono,''), '\\D', '', 'g') IN (?, ?) LIMIT 1");
            $st->execute([$salonId, $telN, '0' . substr($telN, 3)]);
            $clienteId = (int) $st->fetchColumn() ?: null;
        }
        $telGuardar = $telN ? (str_starts_with($telN, '593') ? '0' . substr($telN, 3) : $telN) : null;
        if ($origen === 'online') {
            $st = $this->db->prepare("SELECT count(*) FROM lista_espera WHERE salon_id = ? AND telefono = ? AND estado IN ('esperando','avisado') AND fecha >= ?");
            $st->execute([$salonId, $telGuardar, $ahora->format('Y-m-d')]);
            if ((int) $st->fetchColumn() >= self::MAX_ONLINE) throw new RuntimeException('Ya estás en la lista de espera varias veces. Escribe al salón por WhatsApp.');
        }
        $st = $this->db->prepare('INSERT INTO lista_espera (salon_id, cliente_id, nombre, telefono, fecha, desde, hasta, servicio_id, profesional_id, notas, origen, token)
                                  VALUES (?,?,?,?,?,?,?,?,?,?,?,?) RETURNING id');
        $st->execute([$salonId, $clienteId, mb_substr($nombre, 0, 120), $telGuardar, $fecha, $desde, $hasta, $servicioId, $profId,
                      mb_substr(trim((string) ($d['notas'] ?? '')), 0, 200) ?: null, $origen, self::nuevoToken()]);
        $id = (int) $st->fetchColumn();
        if ($origen === 'online') {
            (new Notificaciones($this->db))->alDueno($salonId, '⏳ ' . $nombre . ' se anotó en la lista de espera para el ' . (new \DateTimeImmutable($fecha))->format('d/m') . '.', false);
        }
        return $this->fila($salonId, $id);
    }

    public function fila(int $salonId, int $id): ?array
    {
        $st = $this->db->prepare(self::SELECT . ' WHERE e.salon_id = ? AND e.id = ?');
        $st->execute([$salonId, $id]);
        return $st->fetch() ?: null;
    }

    public function porToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null;
        $st = $this->db->prepare(self::SELECT . ' WHERE e.token = ?');
        $st->execute([$token]);
        return $st->fetch() ?: null;
    }

    private const SELECT = "SELECT e.*, s.nombre AS servicio, s.duracion_minutos, p.nombre AS profesional, po.nombre AS oferta_profesional,
                                   sa.nombre AS salon, sa.slug AS salon_slug, sa.telefono AS salon_telefono, cl.telegram_chat_id AS cliente_telegram,
                                   ci.token AS cita_token
                              FROM lista_espera e JOIN salones sa ON sa.id = e.salon_id
                         LEFT JOIN servicios s ON s.id = e.servicio_id
                         LEFT JOIN profesionales p ON p.id = e.profesional_id
                         LEFT JOIN profesionales po ON po.id = e.oferta_profesional_id
                         LEFT JOIN clientes cl ON cl.id = e.cliente_id
                         LEFT JOIN citas ci ON ci.id = e.cita_id";

    /** Personas que siguen esperando (de hoy en adelante), por día. */
    public function activas(int $salonId, ?\DateTimeImmutable $ahora = null): array
    {
        $ahora ??= new \DateTimeImmutable();
        $st = $this->db->prepare(self::SELECT . " WHERE e.salon_id = ? AND e.estado IN ('esperando','avisado') AND e.fecha >= ?
                                                  ORDER BY e.fecha, e.desde NULLS FIRST, e.creado_en");
        $st->execute([$salonId, $ahora->format('Y-m-d')]);
        return $st->fetchAll();
    }

    /** Las que ya no sirven (días pasados, tomaron el turno, se borraron o se quitaron). */
    public function cerradas(int $salonId, ?\DateTimeImmutable $ahora = null, int $limite = 30): array
    {
        $ahora ??= new \DateTimeImmutable();
        $st = $this->db->prepare(self::SELECT . " WHERE e.salon_id = ? AND (e.estado NOT IN ('esperando','avisado') OR e.fecha < ?)
                                                  ORDER BY e.fecha DESC, e.id DESC LIMIT " . (int) $limite);
        $st->execute([$salonId, $ahora->format('Y-m-d')]);
        return $st->fetchAll();
    }

    /** Borra de la lista los días pasados y las que ya se cerraron. Devuelve cuántas borró. */
    public function limpiar(int $salonId, ?\DateTimeImmutable $ahora = null): int
    {
        $ahora ??= new \DateTimeImmutable();
        $st = $this->db->prepare("DELETE FROM lista_espera WHERE salon_id = ? AND (estado NOT IN ('esperando','avisado') OR fecha < ?)");
        $st->execute([$salonId, $ahora->format('Y-m-d')]);
        return $st->rowCount();
    }

    public function quitar(int $salonId, int $id): void
    {
        $st = $this->db->prepare("UPDATE lista_espera SET estado = 'quitado' WHERE id = ? AND salon_id = ? AND estado IN ('esperando','avisado')");
        $st->execute([$id, $salonId]);
        if ($st->rowCount() !== 1) throw new RuntimeException('Esa persona ya no está en la lista.');
    }

    /**
     * Horas libres que le sirven a una persona de la lista: [['profesional_id','profesional','hora'], …] (hasta $max).
     * Usa las mismas horas libres de las reservas (Agenda::horasLibres) con la duración de su servicio, su peluquero (o todos los
     * que hacen el servicio) y su franja de horas.
     */
    public function huecos(array $e, ?\DateTimeImmutable $ahora = null, int $max = 8, ?int $soloProfesional = null): array
    {
        $sid = (int) $e['salon_id'];
        if (!$e['servicio_id']) return [];
        $agenda = new Agenda($this->db);
        $minutos = max(5, (int) $e['duracion_minutos']);
        if ($e['profesional_id']) {
            $profs = [['id' => (int) $e['profesional_id'], 'nombre' => $e['profesional']]];
        } else {
            $st = $this->db->prepare('SELECT id, nombre FROM profesionales WHERE salon_id = ? AND activo ORDER BY nombre');
            $st->execute([$sid]);
            $profs = $st->fetchAll();
        }
        $desde = $e['desde'] ? substr((string) $e['desde'], 0, 5) : null;
        $hasta = $e['hasta'] ? substr((string) $e['hasta'], 0, 5) : null;
        $r = [];
        foreach ($profs as $p) {
            $pid = (int) $p['id'];
            if ($soloProfesional !== null && $pid !== $soloProfesional) continue;
            if (!in_array((int) $e['servicio_id'], array_map('intval', array_column($agenda->serviciosDe($sid, $pid), 'id')), true)) continue;
            foreach ($agenda->horasLibres($sid, $pid, (string) $e['fecha'], $minutos, $ahora) as $h) {
                if ($desde && $h < $desde) continue;
                if ($hasta && (new \DateTimeImmutable("2000-01-01 $h"))->modify("+$minutos minutes")->format('H:i') > $hasta) continue;
                $r[] = ['profesional_id' => $pid, 'profesional' => $p['nombre'], 'hora' => $h];
            }
        }
        usort($r, fn($a, $b) => [$a['hora'], $a['profesional']] <=> [$b['hora'], $b['profesional']]);
        return array_slice($r, 0, $max);
    }

    /**
     * Quién de la lista puede tomar la hora que dejó libre una cita (cancelada o no asistió, todavía por venir):
     * [[fila de la lista + 'hora' sugerida, 'profesional_id'], …].
     */
    public function paraCitaLibre(int $salonId, int $citaId, ?\DateTimeImmutable $ahora = null): array
    {
        $ahora ??= new \DateTimeImmutable();
        $st = $this->db->prepare("SELECT profesional_id, inicio, fin FROM citas WHERE id = ? AND salon_id = ? AND estado IN ('cancelada','no_asistio','rechazada')");
        $st->execute([$citaId, $salonId]);
        $c = $st->fetch();
        if (!$c || new \DateTimeImmutable($c['fin']) <= $ahora) return [];
        $ini = new \DateTimeImmutable($c['inicio']);
        $fin = new \DateTimeImmutable($c['fin']);
        $r = [];
        foreach ($this->activas($salonId, $ahora) as $e) {
            if ($e['fecha'] !== $ini->format('Y-m-d')) continue;
            if ($e['profesional_id'] && (int) $e['profesional_id'] !== (int) $c['profesional_id']) continue;
            foreach ($this->huecos($e, $ahora, 50, (int) $c['profesional_id']) as $h) {
                $t = new \DateTimeImmutable($ini->format('Y-m-d') . ' ' . $h['hora']);
                if ($t >= $ini && $t < $fin) { $r[] = $e + ['hora' => $h['hora'], 'oferta_prof' => $h['profesional_id'], 'oferta_prof_nombre' => $h['profesional']]; break; }
            }
        }
        return $r;
    }

    /** Frase para el aviso de una cancelación: « ⏳ 2 personas de la lista de espera pueden tomar esa hora.» ('' si nadie o módulo apagado). */
    public static function textoParaAviso(PDO $db, int $salonId, int $citaId): string
    {
        try {
            if (!(new Modulos($db))->activo($salonId, 'lista_espera')) return '';
            $n = count((new self($db))->paraCitaLibre($salonId, $citaId));
        } catch (\Throwable) {
            return '';
        }
        return $n > 0 ? ' ⏳ ' . $n . ($n === 1 ? ' persona de la lista de espera puede' : ' personas de la lista de espera pueden') . ' tomar esa hora.' : '';
    }

    /** Mensaje para el cliente con la hora que se liberó y su enlace. */
    public static function mensaje(array $e, string $base): string
    {
        $ini = new \DateTimeImmutable((string) $e['oferta_inicio']);
        $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        return 'Hola ' . explode(' ', trim((string) $e['nombre']))[0] . ', se liberó una hora en ' . $e['salon'] . ":\n"
             . $dias[(int) $ini->format('w')] . ' ' . $ini->format('j/n') . ' a las ' . $ini->format('H:i') . ' con ' . $e['oferta_profesional']
             . ($e['servicio'] ? ' (' . $e['servicio'] . ')' : '') . ".\n"
             . "Si la quieres, tómala aquí; se la queda el primero que confirma:\n"
             . "$base/?r=espera&t={$e['token']}";
    }

    /**
     * El salón le ofrece una hora libre a una persona de la lista. Devuelve la fila con 'whatsapp' (enlace de un toque, o null si
     * no tiene celular) y 'telegram' (true si también se le mandó por Telegram).
     */
    public function ofrecer(int $salonId, int $id, int $profesionalId, string $hora, ?\DateTimeImmutable $ahora = null): array
    {
        $e = $this->fila($salonId, $id);
        if (!$e || !in_array($e['estado'], ['esperando', 'avisado'], true)) throw new RuntimeException('Esa persona ya no está en la lista.');
        if (!preg_match('/^\d{2}:\d{2}$/', $hora)) throw new RuntimeException('Elige la hora.');
        $sirve = array_filter($this->huecos($e, $ahora, 200, $profesionalId), fn($h) => $h['hora'] === $hora);
        if (!$sirve) throw new RuntimeException('Esa hora ya no está libre. Elige otra.');
        $this->db->prepare("UPDATE lista_espera SET estado = 'avisado', oferta_profesional_id = ?, oferta_inicio = ?, avisado_en = now() WHERE id = ?")
                 ->execute([$profesionalId, $e['fecha'] . ' ' . $hora, $id]);
        $e = $this->fila($salonId, $id);
        $texto = self::mensaje($e, Agenda::urlBase());
        $e['whatsapp'] = WhatsApp::enlace($e['telefono'], $texto);
        $e['telegram'] = false;
        if ($e['cliente_telegram'] && (new Modulos($this->db))->activo($salonId, 'telegram')) {
            $e['telegram'] = (new Telegram($this->db))->enviarACliente((int) $e['cliente_telegram'], '⏳ ' . $texto);
        }
        return $e;
    }

    /** Enlace de WhatsApp de la oferta que ya se hizo (para volver a mandarlo). */
    public static function whatsappDeOferta(array $e): ?string
    {
        if ($e['estado'] !== 'avisado' || !$e['oferta_inicio']) return null;
        return WhatsApp::enlace($e['telefono'], self::mensaje($e, Agenda::urlBase()));
    }

    /**
     * El cliente toma el turno con su enlace. El primero que confirma se queda con la hora (crearCita bloquea al peluquero y
     * revisa choques). Devuelve el id de la cita nueva.
     */
    public function tomar(string $token, ?\DateTimeImmutable $ahora = null): int
    {
        $ahora ??= new \DateTimeImmutable();
        $e = $this->porToken($token);
        if (!$e) throw new RuntimeException('Este enlace no es válido.');
        if ($e['estado'] === 'tomo') throw new RuntimeException('Ya tomaste este turno.');
        if ($e['estado'] !== 'avisado' || !$e['oferta_inicio'] || !$e['oferta_profesional_id']) throw new RuntimeException('Todavía no hay una hora para ti. Te avisaremos.');
        if (new \DateTimeImmutable($e['oferta_inicio']) <= $ahora) {
            $this->volverAEsperar((int) $e['id']);
            throw new RuntimeException('Esa hora ya pasó. Sigues en la lista de espera.');
        }
        $sid = (int) $e['salon_id'];
        $agenda = new Agenda($this->db);
        $this->db->beginTransaction();
        try {
            $this->db->prepare('SELECT id FROM lista_espera WHERE id = ? FOR UPDATE')->execute([$e['id']]);
            $clienteId = $e['cliente_id'] ? (int) $e['cliente_id'] : null;
            if (!$clienteId && $e['telefono']) {
                $st = $this->db->prepare('INSERT INTO clientes (salon_id, nombre, telefono) VALUES (?,?,?) RETURNING id');
                $st->execute([$sid, $e['nombre'], $e['telefono']]);
                $clienteId = (int) $st->fetchColumn();
            }
            try {
                $citaId = $agenda->crearCita($sid, (int) $e['oferta_profesional_id'], $clienteId, (string) $e['oferta_inicio'],
                                             [(int) $e['servicio_id']], 'Lista de espera');
            } catch (RuntimeException) {
                throw new RuntimeException('Esa hora ya la tomó otra persona. Sigues en la lista de espera: te avisaremos si se libera otra.');
            }
            $this->db->prepare("UPDATE lista_espera SET estado = 'tomo', cita_id = ?, cliente_id = ? WHERE id = ?")->execute([$citaId, $clienteId, $e['id']]);
            $this->db->commit();
        } catch (\Throwable $ex) {
            $this->db->rollBack();
            if ($ex instanceof RuntimeException && str_contains($ex->getMessage(), 'otra persona')) $this->volverAEsperar((int) $e['id']);
            throw $ex;
        }
        $ini = new \DateTimeImmutable((string) $e['oferta_inicio']);
        (new Notificaciones($this->db))->avisoSimple($sid, (int) $e['oferta_profesional_id'], $citaId,
            '⏳ ' . $e['nombre'] . ' tomó la hora del ' . $ini->format('d/m H:i') . ' con ' . $e['oferta_profesional'] . ' desde la lista de espera.');
        return $citaId;
    }

    private function volverAEsperar(int $id): void
    {
        $this->db->prepare("UPDATE lista_espera SET estado = 'esperando', oferta_profesional_id = NULL, oferta_inicio = NULL WHERE id = ? AND estado = 'avisado'")
                 ->execute([$id]);
    }

    /** El cliente se borra de la lista con su enlace. */
    public function salir(string $token): void
    {
        $st = $this->db->prepare("UPDATE lista_espera SET estado = 'salio' WHERE token = ? AND estado IN ('esperando','avisado')");
        $st->execute([$token]);
        if ($st->rowCount() !== 1) throw new RuntimeException('Ya no estás en la lista de espera.');
    }
}
