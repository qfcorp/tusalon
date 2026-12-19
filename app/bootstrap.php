<?php
declare(strict_types=1);

/**
 * Arranque de TuSalón: configuración, sesión, conexión y funciones de ayuda.
 * La configuración vive en config/.env (fuera de la carpeta pública y fuera de GitHub).
 */

define('RAIZ', dirname(__DIR__));
date_default_timezone_set('America/Guayaquil');

// 1) Configuración: config/.env -> variables de entorno
$envFile = RAIZ . '/config/.env';
if (is_file($envFile)) {
    foreach (parse_ini_file($envFile, false, INI_SCANNER_RAW) ?: [] as $k => $v) {
        if (getenv($k) === false) {
            putenv("$k=$v");
        }
    }
}

// 2) Cargar clases de src/
spl_autoload_register(function (string $clase): void {
    if (str_starts_with($clase, 'TuSalon\\')) {
        $archivo = RAIZ . '/src/' . substr($clase, 8) . '.php';
        if (is_file($archivo)) {
            require $archivo;
        }
    }
});
require_once dirname(__DIR__) . '/src/TukanDemos.php';   // demos automáticas: datos del pedido, aviso al Panel y PDF (módulo común)

// 3) Sesión segura (el estado para el Panel Tukán Central no la necesita: define TUKAN_SIN_SESION)
if (!defined('TUKAN_SIN_SESION')) {
    session_name('tusalon');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

// ---------------------------------------------------------------------
// Funciones de ayuda
// ---------------------------------------------------------------------

function db(): PDO
{
    static $pdo = null;
    return $pdo ??= \TuSalon\Db::conectar();
}

/** Escapa texto para mostrarlo en HTML. */
function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $ruta, array $params = []): string
{
    $q = http_build_query(array_merge(['r' => $ruta], $params));
    return '/?' . $q;
}

function redirigir(string $ruta, array $params = []): never
{
    header('Location: ' . url($ruta, $params));
    exit;
}

/** Dinero al estilo ecuatoriano: $1.234,50 */
function dinero(float|string|null $v): string
{
    $v = (float) $v;
    return ($v < 0 ? '−$' : '$') . number_format(abs($v), 2, ',', '.');
}

function aviso(string $texto, string $tipo = 'ok'): void
{
    $_SESSION['avisos'][] = ['texto' => $texto, 'tipo' => $tipo];
}

function tomar_avisos(): array
{
    $a = $_SESSION['avisos'] ?? [];
    unset($_SESSION['avisos']);
    return $a;
}

function token_csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function campo_csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(token_csrf()) . '">';
}

function verificar_csrf(): void
{
    if (!hash_equals(token_csrf(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('La página caducó. Vuelve atrás y recarga antes de enviar.');
    }
}

function es_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Usuario con sesión iniciada (o null). */
function usuario(): ?array
{
    static $u = false;
    if ($u !== false) {
        return $u;
    }
    if (empty($_SESSION['usuario_id'])) {
        return $u = null;
    }
    $st = db()->prepare(
        'SELECT u.id, u.nombre, u.email, u.rol, u.profesional_id, u.salon_id, u.idioma, s.idioma AS salon_idioma,
                s.nombre AS salon, s.creado_en AS salon_creado_en, s.slug, s.plan_codigo, s.estado, s.prueba_hasta, s.activo_hasta,
                s.pausa_tipo, s.pausa_motivo, s.modulos_extra, s.modulos_quitados, s.modulos_demo, s.precio_acordado,
                p.tipo AS tipo_profesional
           FROM usuarios u JOIN salones s ON s.id = u.salon_id
      LEFT JOIN profesionales p ON p.id = u.profesional_id
          WHERE u.id = ? AND u.activo AND s.eliminado_en IS NULL'
    );
    $st->execute([$_SESSION['usuario_id']]);
    return $u = ($st->fetch() ?: null);
}

function requiere_sesion(): array
{
    $u = usuario();
    if (!$u) {
        redirigir('login');
    }
    return $u;
}

function modulos(): \TuSalon\Modulos
{
    static $m = null;
    return $m ??= new \TuSalon\Modulos(db());
}

/** Fila del salón del usuario con lo que necesita Modulos (el id del usuario no es el del salón). */
function salon_de_usuario(array $u): array
{
    return ['id' => (int) $u['salon_id'], 'plan_codigo' => $u['plan_codigo'], 'estado' => $u['estado'],
            'modulos_extra' => $u['modulos_extra'] ?? '', 'modulos_quitados' => $u['modulos_quitados'] ?? '',
            'modulos_demo' => $u['modulos_demo'] ?? null, 'precio_acordado' => $u['precio_acordado'] ?? null];
}

/**
 * ¿El salón tiene encendido este módulo? (Anexo B: todo se enciende o apaga por salón.) '' = base, siempre.
 * Es la única pregunta que se hace para mostrar u ocultar menús, botones, tarjetas del inicio y partes de una página.
 */
function modulo(string $m, ?array $u = null): bool
{
    if ($m === '') return true;
    $u ??= usuario();
    return $u !== null && modulos()->activo(salon_de_usuario($u), $m);
}

/** Aviso corto dentro de una página: "«Módulo» no está en tu plan · Ver Mi plan" (para el dueño). */
function aviso_modulo(string $m): string
{
    $c = modulos()->catalogo()[$m] ?? ['icono' => '', 'nombre' => $m];
    $u = usuario();
    $enlace = es_dueno_o_admin($u) ? ' <a href="' . e(url('completa', ['modulo' => $m])) . '">Ver Mi plan</a>' : '';
    return '<p class="candado" data-modulo-apagado="' . e($m) . '">' . e(trim($c['icono'] . ' ' . $c['nombre'])) . ' no está en tu plan.' . $enlace . '</p>';
}

/** Si el módulo está apagado muestra "No está en tu plan" (con el enlace a Mi plan) y devuelve false. */
function exigir_modulo(string $m, ?array $u = null): bool
{
    if (modulo($m, $u)) return true;
    http_response_code(403);
    vista('no_en_plan', ['modulo' => $m], 'No está en tu plan · TuSalón');
    return false;
}

/** Días que le quedan a la demo (null si ya pagó). */
function dias_prueba(array $u): ?int
{
    if ($u['estado'] !== 'prueba' || !$u['prueba_hasta']) {
        return null;
    }
    $hoy = new DateTimeImmutable('today');
    $fin = new DateTimeImmutable($u['prueba_hasta']);
    return $hoy > $fin ? -1 : (int) $hoy->diff($fin)->days;
}

/** Muestra una vista dentro del diseño general. */
function vista(string $nombre, array $datos = [], string $titulo = 'TuSalón'): void
{
    extract($datos, EXTR_SKIP);
    $u = usuario();
    ob_start();
    require RAIZ . "/app/vistas/$nombre.php";
    $contenido = ob_get_clean();
    require RAIZ . '/app/vistas/_diseno.php';
}

/** Vista del panel del super administrador (Tukán). */
function vista_admin(string $nombre, array $datos = [], string $titulo = 'Panel Tukán'): void
{
    extract($datos, EXTR_SKIP);
    $admin = superadmin();
    ob_start();
    require RAIZ . "/app/vistas/$nombre.php";
    $contenido = ob_get_clean();
    require RAIZ . '/app/vistas/_admin.php';
}

/** Muestra una vista pública (portal de reservas), sin menú del sistema. */
function vista_publica(string $nombre, array $datos = [], string $titulo = 'TuSalón'): void
{
    extract($datos, EXTR_SKIP);
    ob_start();
    require RAIZ . "/app/vistas/$nombre.php";
    $contenido = ob_get_clean();
    require RAIZ . '/app/vistas/_publico.php';
}

/**
 * ¿Tiene el nivel del dueño? El dueño y sus administradores (hasta 4) ven y hacen lo mismo en todo el programa.
 * Lo único que queda del dueño solo es su identidad ante Tukán (ver es_dueno()).
 */
function es_dueno_o_admin(?array $u): bool
{
    return \TuSalon\Administradores::nivelDueno($u);
}

/** El dueño original de la cuenta (el contacto de Tukán). Los administradores no pueden tocar su cuenta. */
function es_dueno(?array $u): bool
{
    return $u !== null && $u['rol'] === 'dueno';
}

function es_peluquero(?array $u): bool
{
    return $u !== null && $u['rol'] === 'profesional';
}

/** Usuario de recepción (plan Completa): agenda, citas, cobros, caja y clientes; nada del dinero del dueño ni la configuración. */
function es_recepcion(?array $u): bool
{
    return $u !== null && $u['rol'] === 'recepcion';
}

/**
 * Los clientes privados de quien alquila el puesto son solo suyos: el dueño y recepción ven la hora ocupada
 * como "Cliente de <peluquero>", sin nombre ni celular. Necesita la columna cliente_privado_de.
 */
function ocultar_cliente_privado(array $c, ?array $u): array
{
    if (empty($c['cliente_privado_de']) || (int) $c['cliente_privado_de'] === (int) ($u['profesional_id'] ?? 0)) return $c;
    $c['cliente'] = 'Cliente de ' . trim((string) ($c['profesional'] ?? 'quien alquila'));
    foreach (['telefono', 'cliente_email', 'cliente_telegram'] as $k) {
        if (array_key_exists($k, $c)) $c[$k] = null;
    }
    $c['privado_oculto'] = true;
    return $c;
}

function planes(): \TuSalon\Planes
{
    static $p = null;
    return $p ??= new \TuSalon\Planes(db());
}

/** WhatsApp de ventas de Tukán (se cambia en el panel del super administrador). */
function whatsapp_ventas(): string
{
    return planes()->ajuste('whatsapp_ventas') ?: '593983662181';
}

/** Precio mensual de un plan, con formato ($25,00). */
function precio_plan(string $codigo): string
{
    foreach (planes()->lista() as $p) {
        if ($p['codigo'] === $codigo) return dinero($p['precio_mensual']);
    }
    return '';
}

/** Super administrador con sesión (o null). */
function superadmin(): ?array
{
    static $a = false;
    if ($a !== false) return $a;
    if (empty($_SESSION['admin_id'])) return $a = null;
    $st = db()->prepare('SELECT id, nombre, email FROM superadmins WHERE id = ? AND activo');
    $st->execute([$_SESSION['admin_id']]);
    return $a = ($st->fetch() ?: null);
}

function registrar_admin(string $accion, ?int $salonId = null): void
{
    $a = superadmin();
    db()->prepare('INSERT INTO registro_admin (admin_id, salon_id, accion) VALUES (?,?,?)')
        ->execute([$a['id'] ?? null, $salonId, mb_substr($accion, 0, 300)]);
}


/** Número escrito con coma o punto -> float (o null si está vacío). */
function numero(mixed $v): ?float
{
    $v = trim((string) $v);
    return $v === '' ? null : (float) str_replace(',', '.', $v);
}

/** Clientes del salón para elegir en una lista (los privados de un arrendatario no). */
function clientes_para_elegir(int $salonId): array
{
    $st = db()->prepare('SELECT id, nombre, telefono, puntos FROM clientes WHERE salon_id = ? AND profesional_privado_id IS NULL ORDER BY nombre LIMIT 2000');
    $st->execute([$salonId]);
    return $st->fetchAll();
}

/** Formas de pago que se muestran en las listas. */
function metodos_pago(): array
{
    return ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'deuna' => 'DeUna', 'tarjeta' => 'Tarjeta', 'payphone' => 'Payphone', 'plux' => 'Plux'];
}

/** ¿Se está usando desde la app de Google Play? (ahí los planes se pagan con Google y no se muestran los precios de la web) */
function en_app_play(): bool
{
    if (!\TuSalon\GooglePlay::activo()) return false;   // apagada hasta que se decida publicar
    if (en_app_ios()) return false;                        // lo de Google Play nunca sale en el iPhone
    return ($_COOKIE['canal'] ?? '') === 'play' || !empty($_SESSION['app_play']);
}

/**
 * ¿Se está usando desde la app de iPhone? (regla 3.1.1 de Apple, 13 nov 2026): ahí no se ve ningún precio de los planes o módulos
 * de Tukán, ni botones, enlaces o textos para pagar, contratar, cotizar, mejorar o cancelar el plan. La app manda «TukanIOS» en el
 * User-Agent y abre la primera página con ?app=ios (queda la cookie canal=ios). Los precios del propio negocio sí se ven.
 */
function en_app_ios(): bool
{
    return str_contains((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'TukanIOS') || ($_COOKIE['canal'] ?? '') === 'ios';
}

function marcar_app_ios(): void
{
    $_COOKIE['canal'] = 'ios';
    if (!headers_sent()) {
        setcookie('canal', 'ios', ['expires' => time() + 400 * 86400, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true,
                                   'secure' => (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')]);
    }
}

/** ¿Dentro de una app de tienda (Google Play o iPhone)? Ahí no se muestran los precios de Tukán ni cómo pagar por fuera. */
function en_app_tienda(): bool
{
    return en_app_play() || en_app_ios();
}

/** Mensaje neutro cuando desde la app de iPhone llega una acción de pago, cambio o cancelación del plan. */
const TEXTO_NO_EN_APP = 'Esta acción no está disponible en la app.';
/** (29 nov 2026) Pantallas del negocio de Tukán en el panel del súper usuario que no se abren en la app de iPhone (precios, demos, cobros). */
const PAGINAS_NEGOCIO_IOS = ['admin_planes', 'admin_nuevo', 'admin_recarga_comprobante', 'admin_demo_correo'];
/** (29 nov 2026) Estado de la cuenta en el panel del súper usuario dentro de la app de iPhone: en palabras neutras (sin «demo» ni «pagado»). */
function estado_admin_ios(string $estado): string
{
    return ['prueba' => 'Activo', 'prueba_vencida' => 'Sin acceso', 'activo' => 'Activo', 'por_vencer' => 'Activo', 'vencido' => 'Sin acceso',
            'suspendido' => 'Pausado', 'cancelado' => 'Cerrado'][$estado] ?? $estado;
}
/** (29 nov 2026) Ayuda en el iPhone: si la respuesta habla de precios, planes o cómo pagar/contratar Tukán, se cambia por la neutra. */
const AYUDA_VENTA_IOS = '/\$\s?\d|\bUSD\b|d[oó]lares|precios? (del|de los|de tu) (plan|m[oó]dulo)|\bplanes\b|plan (B[aá]sico|Completo)|Mi plan|contrat|cotiz|suscrip|recarg|renov\w* (el|tu|su) plan|'
    . 'Plux|Payphone|Google Play|pagos\.tukanec|wa\.me|366 ?2181|\bdemo\b|gratis|transferencia a Tuk|pag\w* (a|con) Tuk|TuFactura/iu';
const AYUDA_NEUTRA_IOS = 'Esa información no está disponible en la app. Pregúntenos cómo hacer algo en TuSalón: citas, clientes, cobros, caja y más.';

function marcar_app_play(): void
{
    $_SESSION['app_play'] = true;
    $_COOKIE['canal'] = 'play';
    if (!headers_sent()) {
        setcookie('canal', 'play', ['expires' => time() + 400 * 86400, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true,
                                    'secure' => (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')]);
    }
}

/** IP del visitante (detrás del túnel de Cloudflare). */
function ip_visitante(): string
{
    return substr((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

// ---------------------------------------------------------------------
// Avisos de Tukán (copia sin cambios de tukan-central/compartido/tukan_avisos.php; guía: compartido/LEEME_AVISOS.md; docs/AVISOS_TUKAN.md).
// Solo el DUEÑO y los ADMINISTRADORES de un salón real ven los avisos que Dimitry escribe en el Panel Tukán Central: una ventana al entrar
// (máximo una por día) y la campanita 🔔. Los peluqueros, recepción, el salón de ejemplo de Google, el súper usuario mirando un salón y la
// app de iPhone (Apple 3.1.1: nada de promociones) no ven nada. El módulo «avisos_tukan» se apaga por salón desde el Panel.
// Si el Panel Tukán Central no contesta todo sigue igual: la consulta se hace desde el JavaScript, con tiempos cortos.
// ---------------------------------------------------------------------
require_once RAIZ . '/src/tukan_avisos.php';
tukan_avisos_config([
    'dir'     => getenv('TUSALON_AVISOS') ?: RAIZ . '/datos/avisos',   // fuera de public/, con permiso de escribir (deploy/instalar.sh la crea)
    'admin'   => function (): ?array {
        if (empty($_SESSION['usuario_id']) || !empty($_SESSION['admin_viendo']) || en_app_ios()) return null;
        $u = usuario();
        if (!$u || !es_dueno_o_admin($u) || avisos_tukan_salon_de_ejemplo((int) $u['salon_id'])) return null;
        return ['id' => (string) $u['id'], 'nombre' => (string) $u['nombre']];
    },
    'cliente' => function (): ?array {
        $u = usuario();
        return $u ? ['ref' => (string) $u['salon_id'], 'plan' => (string) $u['plan_codigo']] : null;
    },
    'activo'  => fn(): bool => modulo('avisos_tukan'),   // el módulo por salón (sin precio, en todos los planes)
]);

/** ¿Es el salón de ejemplo de la cuenta del revisor de Google (src/DemoGoogle.php)? No es un cliente de Tukán: no recibe avisos. */
function avisos_tukan_salon_de_ejemplo(int $salonId): bool
{
    static $cache = [];
    if (!isset($cache[$salonId])) {
        $st = db()->prepare('SELECT 1 FROM usuarios WHERE salon_id = ? AND email = ?');
        $st->execute([$salonId, \TuSalon\DemoGoogle::CORREO]);
        $cache[$salonId] = (bool) $st->fetchColumn();
    }
    return $cache[$salonId];
}
tukan_avisos_iniciar();   // atiende ?tukan_avisos=lista|evento (JSON) y termina; va ANTES del idioma para que no se traduzca

// ---------------------------------------------------------------------
// Bienvenida de Tukán (copia sin cambios de tukan-central/compartido/tukan_bienvenida.php; guía: compartido/LEEME_BIENVENIDA.md).
// Cuando alguien crea un salón (demo o prueba), el DUEÑO o administrador ve una vez una ventana «estamos para ayudarte en tus primeros pasos»
// con un botón al WhatsApp de soporte de Tukán, y después un botoncito «¿Ayuda?» mientras el salón tenga 30 días o menos. Mismas exclusiones que
// Avisos de Tukán: peluqueros, recepción, el salón de ejemplo de Google, el súper usuario mirando un salón. En la app de iPhone SÍ se muestra
// (es un contacto de soporte, no una compra). La fecha es la de creación del SALÓN (salones.creado_en). Módulo «bienvenida_tukan» (todos los planes).
// ---------------------------------------------------------------------
require_once RAIZ . '/src/tukan_bienvenida.php';
tukan_bienvenida_config([
    'programa' => 'TuSalón',
    'usuario'  => function (): ?array {
        if (empty($_SESSION['usuario_id']) || !empty($_SESSION['admin_viendo'])) return null;
        $u = usuario();
        if (!$u || !es_dueno_o_admin($u) || avisos_tukan_salon_de_ejemplo((int) $u['salon_id'])) return null;
        return ['id' => (string) $u['id'], 'nombre' => (string) $u['nombre']];
    },
    'cliente'  => function (): ?array {
        $u = usuario();
        return $u ? ['ref' => (string) $u['salon_id'], 'nombre' => (string) $u['salon'], 'creado' => (string) $u['salon_creado_en']] : null;
    },
    'activo'   => fn(): bool => modulo('bienvenida_tukan'),   // el módulo por salón (sin precio, en todos los planes)
]);

// ---------------------------------------------------------------------
// Achicar enlaces (copia sin cambios de tukan-central/compartido/tukan_acortador.php; guía: compartido/LEEME_ACORTADOR.md; 12 dic 2026).
// «🔗 Achicar enlaces» con el acortador propio de Tukán (YOURLS): pantalla ?r=acortador (GET la pantalla, POST los pedidos con el CSRF),
// botón bajo las cajas de texto y los botones «Enviar por WhatsApp» (wa.me) con los enlaces achicados. Lo usa quien tenga sesión en un salón
// (dueño, administradores, recepción y peluqueros); los Ajustes, solo el dueño y los administradores. El súper usuario mirando un salón lo usa
// como ese salón. Módulo «acortador» (sin precio, en todos los planes, se apaga por salón). Si el acortador no contesta, todo sale con el enlace largo.
// Servidor: /etc/tukan-acortador.env (deploy/conectar_acortador.sh del Panel Tukán Central).
// ---------------------------------------------------------------------
require_once RAIZ . '/src/tukan_acortador.php';
tukan_acortador_config([
    'programa'   => 'TuSalón',
    'pdo'        => fn(): PDO => db(),
    'cliente'    => fn(): ?string => ($u = usuario()) ? (string) $u['salon_id'] : null,
    'usuario'    => fn(): ?string => ($u = usuario()) ? (string) $u['id'] : null,
    'activo'     => fn(): bool => modulo('acortador'),   // el módulo por salón (sin precio, en todos los planes)
    'admin'      => fn(): bool => es_dueno_o_admin(usuario()),
    'url'        => '/?r=acortador',
    'csrf'       => fn(): string => token_csrf(), 'csrf_campo' => 'csrf',
]);

// ---------------------------------------------------------------------
// Idiomas (Tukán Idiomas v2): español, inglés, francés, portugués e italiano. La página se arma en español y se traduce al final con
// idiomas/xx.php. Idioma: ?lang= (y se recuerda en una cookie) › el de la persona (usuarios.idioma) › el del salón (salones.idioma) › español.
// ---------------------------------------------------------------------
require_once RAIZ . '/src/tukan_idiomas.php';

/** Idioma del salón (por su id), o el del salón del momento (sesión o enlace público ?s=). 'es' si no hay. */
function idioma_salon(?int $salonId = null): string
{
    static $cache = [];
    try {
        if ($salonId === null) {
            $u = empty($_SESSION['usuario_id']) ? null : usuario();
            if ($u) return in_array($u['salon_idioma'] ?? '', array_keys(tukan_idiomas()), true) ? $u['salon_idioma'] : 'es';
            $slug = (string) ($_GET['s'] ?? '');
            if ($slug === '') return 'es';
            $k = 's:' . $slug;
            if (!isset($cache[$k])) { $st = db()->prepare('SELECT idioma FROM salones WHERE slug = ?'); $st->execute([$slug]); $cache[$k] = (string) $st->fetchColumn(); }
        } else {
            $k = 'i:' . $salonId;
            if (!isset($cache[$k])) { $st = db()->prepare('SELECT idioma FROM salones WHERE id = ?'); $st->execute([$salonId]); $cache[$k] = (string) $st->fetchColumn(); }
        }
    } catch (\Throwable) { return 'es'; }
    return isset(tukan_idiomas()[$cache[$k]]) ? $cache[$k] : 'es';
}

/** Texto para un cliente en SU idioma (el del cliente; si no tiene, el del salón). Para WhatsApp, Telegram y correos. */
function tr_cliente(string $texto, ?string $idiomaCliente = null, ?int $salonId = null): string
{
    $l = $idiomaCliente && isset(tukan_idiomas()[$idiomaCliente]) ? $idiomaCliente : idioma_salon($salonId);
    return implode("\n", array_map(fn ($linea) => tukan_tr($linea, $l), explode("\n", $texto)));   // línea por línea: no se pierden los saltos del mensaje
}

/** Textos que escribe el JavaScript (TR('…') en public/assets/*.js), para tukan_idioma_js(). */
function frases_js(): array { static $f = null; return $f ??= array_values(array_filter(array_map('trim', @file(RAIZ . '/idiomas/frases_js.txt') ?: []))); }

/** Nombres del mes (0 = enero) y del día (0 = domingo) en el idioma de la pantalla. */
function mes_nombre(int $i): string { static $m = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre']; return tukan_tr($m[$i]); }
function dia_nombre(int $i): string { static $d = ['domingo','lunes','martes','miércoles','jueves','viernes','sábado']; return tukan_tr($d[$i]); }

/** «5 de diciembre» (en otros idiomas: «5 December»). */
function dia_mes(\DateTimeInterface $d): string
{
    return (int) $d->format('j') . (tukan_idioma_actual() === 'es' ? ' de ' : ' ') . mes_nombre((int) $d->format('n') - 1);
}

tukan_idioma_config([
    'dir'       => RAIZ . '/idiomas',
    'usuario'   => fn () => empty($_SESSION['usuario_id']) ? null : (usuario()['idioma'] ?? null),
    'guardar'   => function (string $l): void {
        if (!empty($_SESSION['usuario_id'])) { db()->prepare('UPDATE usuarios SET idioma = ? WHERE id = ?')->execute([$l, (int) $_SESSION['usuario_id']]); }
    },
    'defecto'   => fn () => getenv('IDIOMA_PRUEBA') ?: idioma_salon(),
    'faltantes' => getenv('IDIOMA_FALTANTES') ?: null,   // SOLO en pruebas
]);
tukan_idioma_iniciar();   // si el idioma no es español, la página se traduce al final (JSON, PDF y descargas no)

/** Cobro por no venir: «Multa de $5,00: por cobrar en su próxima visita.» (o del anticipo, cobrada, perdonada). */
function texto_multa(array $m): string
{
    if ($m['estado'] === 'anulada') return '';
    $t = 'Multa de ' . dinero($m['monto']);
    $pend = (float) $m['pendiente'] > 0 && $m['estado'] === 'pendiente';
    if ((float) $m['del_anticipo'] > 0) {
        $t .= ': se quedó el anticipo de ' . dinero($m['del_anticipo']) . ($pend ? ' y quedan ' . dinero($m['pendiente']) . ' por cobrar en su próxima visita' : '');
    } elseif ($pend) {
        $t .= ': por cobrar en su próxima visita';
    } elseif ($m['estado'] === 'cobrada') {
        $t .= ': cobrada';
    } elseif ($m['estado'] === 'perdonada') {
        $t .= ': perdonada';
    }
    return $t . '.';
}
