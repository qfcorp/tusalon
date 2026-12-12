#!/usr/bin/env python3
"""
App de iPhone (App Store, regla 3.1.1 de Apple; 28 nov 2026): revisión ESTRICTA de todas las pantallas.
La app de iPhone es un WKWebView que abre /?r=inicio&app=ios y manda «TukanIOS» en el User-Agent. Dentro de la app NO puede verse
ningún precio, plan, botón, enlace ni texto para pagar o contratar EL SOFTWARE Tukán (planes, módulos, sedes extra, recarga de IA,
prueba gratis, contratar, mejorar plan, WhatsApp de ventas, pagos.tukanec.com, Plux/Payphone de Tukán, «Solicitar demo», factura de
Tukán, PDF del manual). Lo que el negocio cobra a SUS clientes (consultas, membresías, alícuotas…) sí se ve.
Además: sin registro propio de negocios, con una forma clara de pedir borrar la cuenta y con la página de privacidad.

Para cada cuenta (dueño, administradores, recepción, sede, profesional, súper…) entra con «TukanIOS», sigue TODOS los enlaces ?r=…
(GET, hasta MAX pantallas) y revisa el texto visible + href/action/value/placeholder/title de cada pantalla. Después entra igual con
un navegador normal y revisa que no haya errores y que lo de la web siga igual (por ejemplo Mi plan con precios).

Uso: prueba_app_iphone.py config.json        (lo arma tests/prueba_app_iphone.sh)
     config = {"base": ..., "cuentas": [{"nombre", "correo", "clave", "inicio", "login"?, "web_debe": [...]}], "max": 400,
               "pantallas_software": [...], "excepciones": [...], "publicas": {...}}
"""
import html, json, re, sys
import requests

CFG = json.load(open(sys.argv[1], encoding='utf-8'))
BASE = CFG['base'].rstrip('/')
MAX = int(CFG.get('max', 400))
UA_IOS = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 TukanIOS/1.0.0'
UA_WEB = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'
ERRORES_PHP = re.compile(r'(Fatal error|Warning:|Deprecated:|Uncaught|Notice:|Parse error)')

# ---- Lo que NUNCA puede salir en el iPhone (texto visible + atributos) ----
PROHIBIDO = [
    (r'\bUSD\b', 'USD'), (r'd[oó]lares', 'dólares'),
    (r'\bplan(es)?\b', 'plan'), (r'precios? (del|de tu|de su|de los|de este|de cada) (plan|m[oó]dulo|sistema|programa|software|sede)|precios? de Tuk|planes y precios|\bprecios?\b[^.\n]{0,30}\b(plan|m[oó]dulo|suscrip)', 'precio del software'),
    (r'\bcontrat(ar|a|e|en|ación|acion|ando|ado)\b', 'contratar'), (r'\bmejorar\b', 'mejorar'), (r'mejor(a|e) (tu|su|el|de) plan', 'mejorar el plan'), (r'\bsuscripci', 'suscripción'),
    (r'\bgratis\b', 'gratis'), (r'prueba gratuita', 'prueba gratuita'), (r'\bdemos?\b', 'demo'),
    (r'(Plux|Payphone)[^.\n]{0,40}Tuk[aá]n|Tuk[aá]n[^.\n]{0,40}(Plux|Payphone)|Tuk[aá]n cobra', 'Plux/Payphone de Tukán'), (r'pagos\.tukanec', 'pagos.tukanec.com'),
    (r'wa\.me/(593)?983662181', 'WhatsApp de ventas'), (r'098 366 2181', 'WhatsApp de ventas'),
    (r'play_compra', 'compra de Google Play'), (r'Google Play', 'Google Play'),
    (r'cotiz', 'cotizar'), (r'\brecarg', 'recarga'), (r'renov\w* (el|tu|su|mi|de) (plan|cuenta|sistema|programa|suscrip)', 'renovar el plan'), (r'Renovar (ahora|mi plan)', 'renovar'),
    (r'\bIVA al mes\b', 'IVA al mes'), (r'r=registro\b', 'registro de negocios'), (r'/manual\.pdf', 'PDF del manual'),
    (r'/primeros_pasos\.pdf', 'PDF de primeros pasos'), (r'Manual_\w+\.pdf', 'PDF del manual'), (r'Presentaci[oó]n\.pdf', 'PDF de presentación'),
    (r'(?<!ir\.)tukansoftware\.com/(?!terminos|privacidad)', 'web de ventas de Tukán'), (r'\bcomprar\b', 'comprar'), (r'transferencia a Tuk', 'pago a Tukán'),
    (r'(?-i:\bPaga\b)', '«Paga»'), (r'(?-i:\bPagar\b) (el|tu|su|mi) (plan|sistema|programa|m[oó]dulo)', 'pagar el software'),
    (r'(pague|pag[aá]|pagar)\w* (a|con) Tuk', 'pagar a Tukán'), (r'factura de Tuk', 'factura de Tukán'), (r'\bpor el sistema\b', 'cobro del sistema'),
    (r'sede[s]? (extra|de m[aá]s|adicional)', 'sede extra'), (r'm[oó]dulos? (extra|adicional)', 'módulo extra'),
    (r'\bprueba\b', 'prueba (periodo de prueba)'), (r'\bSolicitar\b', '«Solicitar» (pedir demo)'),   # (29 nov 2026) pedido del dueño
]
# Dinero junto a palabras del software (en cualquier pantalla)
SOFT = r'(\bplan(es)?\b|m[oó]dulo|Tuk[aá]n|suscrip|al mes \+|IVA al mes|cada sede|por sede|sedes? de m[aá]s|(?-i:\bIA\b))'
DINERO_SOFTWARE = re.compile(r'\$\s*\d[\d.,]*[^.\n$]{0,50}' + SOFT + '|' + SOFT + r'[^.\n$]{0,50}\$\s*\d', re.I)
DINERO = re.compile(r'\$\s*\d|\d+[.,]\d{2}\s*(USD|d[oó]lares)', re.I)
# Acciones de formularios (POST) que pagan, contratan, piden módulos, recargan o cancelan el software
ACCIONES_PROHIBIDAS = re.compile(r'name="accion" value="(pagar|pagar_[a-z_]+|pedir|pedir_modulo|recargar|recarga[a-z_]*|cancelar_plan|seguir_plan|'
                                 r'cancelar_tarjeta|comprar|cotizar|pedir_cotizacion|cambiar_plan|mejorar|pasar_completo|comprobante|transferencia)"')

# Primero los nombres que puso el negocio (literales) y después las frases (regex), que pueden mirar lo que sigue
EXCEPCIONES = [re.compile(re.escape(x), re.I) for x in sorted(CFG.get('excepciones_literales', []), key=len, reverse=True)] + \
              [re.compile(x, re.I) for x in CFG.get('excepciones', [])]
SOFTWARE = re.compile(r'(?:^|[?&])r=(%s)(?:&|$)' % '|'.join(CFG.get('pantallas_software', ['mi_plan'])))
ok, fallos = 0, []


def chk(cond, nombre):
    global ok
    if cond:
        ok += 1
        print('  OK   ', nombre)
    else:
        fallos.append(nombre)
        print('  FALLA', nombre)


def visible(h):
    """Lo que ve la persona + los atributos que llevan a otro lado o se leen (href, action, value de botones, placeholder, title, alt)."""
    h = re.sub(r'(?is)<!--notr--><div id="tkb".*?<!--/notr-->', ' ', h)   # Bienvenida de Tukán (11 dic 2026): contacto de soporte, sí sale en el iPhone
    # Achicar enlaces (12 dic 2026): es una herramienta, sí sale en el iPhone. Si el servidor no tiene el acortador conectado, la pieza muestra
    # «Escríbanos por WhatsApp» (contacto de soporte, no de ventas); los enlaces cortos ir.tukansoftware.com/… no son la web de ventas.
    h = re.sub(r'(?is)<div class="tka-caja"><h2>🔗[^<]*</h2><p>[^<]*</p></div>', ' ', h)
    h = re.sub(r'(?is)<(script|style|template)\b.*?</\1>', ' ', h)
    h = re.sub(r'(?is)<!--.*?-->', ' ', h)
    attrs = ' '.join(m.group(2) for m in re.finditer(r'\b(href|action|placeholder|title|alt|aria-label|content|src)="([^"]*)"', h))
    attrs += ' ' + ' '.join(re.findall(r'<(?:input|button)[^>]*type="(?:submit|button)"[^>]*value="([^"]*)"', h))
    attrs += ' ' + ' '.join(re.findall(r'<input[^>]*type="hidden"[^>]*name="(?:texto|mensaje|text)"[^>]*value="([^"]*)"', h))
    t = re.sub(r'<[^>]+>', ' ', h) + ' \n ' + attrs
    t = html.unescape(t)
    for ex in EXCEPCIONES:
        t = ex.sub(' ', t)
    return re.sub(r'[ \t\r\f\v]+', ' ', t)


def malos_de(h, ruta):
    t = visible(h)
    hallados = []
    for pat, nombre in PROHIBIDO:
        if nombre == 'Google Play' and 'r=privacidad' in ruta:
            continue   # la política de privacidad nombra a Google como encargado de datos
        if nombre == 'WhatsApp de ventas' and 'r=privacidad' in ruta and 'wa.me' not in pat:
            continue   # contacto de Tukán en la política (sin enlace de WhatsApp)
        m = re.search(pat, t, re.I)
        if m:
            hallados.append('%s: «%s»' % (nombre, t[max(0, m.start() - 40):m.end() + 40].replace('\n', ' ').strip()))
    m = DINERO_SOFTWARE.search(t)
    if m:
        hallados.append('dinero del software: «%s»' % t[max(0, m.start() - 20):m.end() + 20].replace('\n', ' ').strip())
    if SOFTWARE.search(ruta):
        m = DINERO.search(t) or re.search(r'Plux|Payphone|pagoplux|transferencia|\btarjeta\b|\bprecio', t, re.I)
        if m:
            hallados.append('dinero en una pantalla del plan: «%s»' % t[max(0, m.start() - 40):m.end() + 40].replace('\n', ' ').strip())
    m = ACCIONES_PROHIBIDAS.search(h)
    if m:
        hallados.append('formulario para %s' % m.group(1))
    return hallados


def sesion(ua):
    s = requests.Session()
    s.headers['User-Agent'] = ua
    return s


def csrf(h):
    m = re.search(r'name="csrf" value="([^"]*)"', h)
    return m.group(1) if m else ''


def entrar(c, ua):
    s = sesion(ua)
    login = c.get('login', 'login')
    primera = '/?r=%s%s' % (login, '&app=ios' if ua == UA_IOS else '')
    r = s.get(BASE + primera)
    s.post(BASE + '/?r=' + login, data={'csrf': csrf(r.text), 'email': c['correo'], 'clave': c['clave']}, allow_redirects=True)
    return s


SALTAR = re.compile(r'r=(salir|logout|cerrar|admin_salir|admin_volver|cliente_salir|exportar)\b|csv=1|pdf=1|descargar=1|imprimir=1|accion=')


def rastrear(c, ua):
    """Recorre las pantallas de una cuenta. Devuelve {ruta: (codigo, html)}."""
    s = entrar(c, ua)
    inicio = c.get('inicio', '/?r=inicio')
    r = s.get(BASE + inicio)
    marca = c.get('web_marca', c.get('marca_sesion')) if ua == UA_WEB else c.get('marca_sesion')
    if marca and marca not in r.text:
        fallos.append('%s: no se pudo entrar (%s)' % (c['nombre'], 'iPhone' if ua == UA_IOS else 'web'))
        print('  FALLA %s: no se pudo entrar' % c['nombre'])
        return {}
    vistos, cola, por_ruta, salida = set(), [inicio] + c.get('extra', []), {}, {}
    while cola and len(vistos) < MAX:
        ruta = cola.pop(0)
        clave = re.sub(r'&(csrf|p|pagina)=[^&]*', '', ruta)
        if clave in vistos:
            continue
        rr = re.search(r'r=([a-z_0-9]+)', ruta)
        rr = rr.group(1) if rr else ruta
        por_ruta[rr] = por_ruta.get(rr, 0) + 1
        if por_ruta[rr] > int(CFG.get('variantes', 4)):
            continue
        vistos.add(clave)
        try:
            r = s.get(BASE + ruta, allow_redirects=True, timeout=60)
        except requests.RequestException as e:
            salida[ruta] = (599, str(e))
            continue
        ct = r.headers.get('Content-Type', '')
        final = r.url[len(BASE):] if r.url.startswith(BASE) else ruta
        salida[ruta if final == ruta else ruta + ' → ' + final] = (r.status_code, r.text if 'html' in ct or not ct else '')
        if 'html' not in ct:
            continue
        for href in re.findall(r'href="(/?\?r=[^"#]+)"', r.text):
            href = html.unescape(href)
            if not href.startswith('/'):
                href = '/' + href
            if SALTAR.search(href) or re.search(r'[?&]lang=', href):   # el selector de idioma 🌐: la prueba es en español
                continue
            cola.append(href)
    return salida


print('== 1. Páginas públicas en el iPhone (sin sesión)')
pub = CFG.get('publicas', {})
s = sesion(UA_IOS)
r = s.get(BASE + '/?r=login&app=ios')
chk(r.status_code == 200 and 'tukan-ios' in r.text, 'Entrar abre con ?app=ios y lleva la marca tukan-ios')
chk(s.cookies.get('canal') == 'ios', '?app=ios deja la cookie canal=ios')
chk(not malos_de(r.text, '/?r=login'), 'Entrar: sin «Solicitar demo», registro, precios ni WhatsApp de ventas %s' % malos_de(r.text, '/?r=login'))
r = s.get(BASE + '/?r=registro')
chk(r.status_code < 500 and not ERRORES_PHP.search(r.text), 'Registro de negocios: abre sin error')
chk('name="nombre_comercial"' not in r.text and 'name="consultorio"' not in r.text and 'name="negocio"' not in r.text,
    'Registro de negocios: en el iPhone no hay formulario para crear un negocio ni pedir demo')
chk(not malos_de(r.text, '/?r=registro'), 'Registro de negocios: sin textos de venta %s' % malos_de(r.text, '/?r=registro'))
chk('info@tukansoftware.com' in r.text or 'r=login' in r.url or 'Entrar' in r.text, 'Registro de negocios: dice que las cuentas las crea Tukán (o lleva a Entrar)')
r = s.post(BASE + '/?r=registro', data={'csrf': csrf(s.get(BASE + '/?r=login').text), 'nombre': 'Ana iPhone', 'nombre_comercial': 'Negocio iPhone',
                                         'celular': '0991234567', 'direccion': 'Av. Amazonas', 'ciudad': 'Quito', 'email': 'ana.iphone@prueba.ec'})
chk(r.status_code < 500 and 'data-gracias' not in r.text, 'Registro de negocios: el POST desde el iPhone no crea pedidos de demo')
r = s.get(BASE + '/?r=privacidad')
chk(r.status_code == 200 and 'tukan-ios' in r.text, 'Privacidad abre bien en el iPhone')
chk('info@tukansoftware.com' in r.text and re.search(r'(?i)borrar (tu|la|mi) cuenta', r.text) is not None, 'Privacidad: dice cómo borrar la cuenta (info@tukansoftware.com)')
chk('id="borrar-cuenta"' in r.text, 'Privacidad: tiene la sección #borrar-cuenta (a donde lleva «Borrar mi cuenta»)')
chk(not malos_de(r.text, '/?r=privacidad'), 'Privacidad: sin textos de venta %s' % malos_de(r.text, '/?r=privacidad'))
for pdf in ('/manual.pdf', '/primeros_pasos.pdf'):
    r = s.get(BASE + pdf)
    chk(r.status_code in (403, 404) and not r.content.startswith(b'%PDF'), 'iPhone: %s no se descarga (trae precios)' % pdf)
    r = sesion(UA_WEB).get(BASE + pdf)
    chk(r.status_code == 200 and r.content.startswith(b'%PDF'), 'web: %s se sigue descargando' % pdf)
w = sesion(UA_WEB)
r = w.get(BASE + '/?r=login')
chk('r=registro' in r.text, 'web: Entrar sigue con «Solicitar demo»')
r = w.get(BASE + '/?r=registro')
chk('name="nombre_comercial"' in r.text or 'name="consultorio"' in r.text, 'web: el formulario de Solicitar demo sigue igual')
for ruta in pub.get('extra', []):
    r = sesion(UA_IOS).get(BASE + ruta + ('&' if '?' in ruta else '?') + 'app=ios')
    chk(r.status_code < 500 and not malos_de(r.text, ruta), 'iPhone público %s: sin textos de venta %s' % (ruta, malos_de(r.text, ruta)))

for i, c in enumerate(CFG['cuentas'], 2):
    print('\n== %d. %s en el iPhone: todas las pantallas' % (i, c['nombre']))
    pags = rastrear(c, UA_IOS)
    if not pags:
        continue
    chk(len(pags) >= int(c.get('minimo', 5)), '%s: se recorrieron %d pantallas' % (c['nombre'], len(pags)))
    malas = {}
    for ruta, (cod, h) in pags.items():
        if cod >= 500 or ERRORES_PHP.search(h):
            malas[ruta] = 'error %d' % cod
            continue
        if not h or '<body' not in h:
            continue
        if 'tukan-ios' not in h and re.search(r'<body class="(tk|publico)\b', h):   # las hojas para imprimir (receta, orden…) no llevan el diseño
            malas[ruta] = 'sin la marca tukan-ios'
            continue
        m = malos_de(h, ruta.split(' → ')[-1])
        if m:
            malas[ruta] = m
    for ruta, m in sorted(malas.items()):
        print('        %s → %s' % (ruta, m))
    chk(not malas, '%s: ninguna pantalla muestra precios, planes ni cómo pagar o contratar el software (%d con falla)' % (c['nombre'], len(malas)))
    menu = pags.get(c.get('inicio', '/?r=inicio'), (0, ''))[1]
    if c.get('menu_legal', True):
        chk('r=privacidad' in menu, '%s: el menú lleva a la Política de privacidad' % c['nombre'])
        chk(re.search(r'href="[^"]*r=privacidad#borrar-cuenta"[^>]*>[^<]*Borrar mi cuenta', menu) is not None, '%s: el menú tiene «Borrar mi cuenta»' % c['nombre'])
    for ruta, debe in c.get('ios_debe', {}).items():
        h = pags.get(ruta, (0, ''))[1] or entrar(c, UA_IOS).get(BASE + ruta).text
        chk(debe in h, '%s iPhone %s: dice «%s»' % (c['nombre'], ruta, debe))

    if c.get('web', True):
        print('   … y en la web (sin TukanIOS)')
        pw = rastrear(c, UA_WEB)
        errores = {r_: cod for r_, (cod, h) in pw.items() if cod >= 500 or ERRORES_PHP.search(h)}
        chk(pw and not errores, '%s web: %d pantallas sin errores %s' % (c['nombre'], len(pw), errores or ''))
        chk(all('tukan-ios' not in h for _, h in pw.values()), '%s web: ninguna pantalla con la marca tukan-ios' % c['nombre'])
        for ruta, debe in c.get('web_debe', {}).items():
            h = pw.get(ruta, (0, ''))[1] or entrar(c, UA_WEB).get(BASE + ruta).text
            chk(re.search(debe, h) is not None, '%s web %s: sigue igual (%s)' % (c['nombre'], ruta, debe))

ay = CFG.get('ayuda')
if ay:
    print('\n== Ayuda: preguntar por precios desde el iPhone')
    c = CFG['cuentas'][ay.get('cuenta', 0)]
    for ua in (UA_IOS, UA_WEB):
        s = entrar(c, ua)
        r = s.get(BASE + '/?r=ayuda')
        r = s.post(BASE + '/?r=ayuda', data={'csrf': csrf(r.text), 'pregunta': ay['pregunta']})
        i = r.text.find('data-respuesta-ayuda')
        resp = r.text[i:r.text.find('</section>', i)] if i >= 0 else ''
        if ua == UA_IOS:
            chk(r.status_code == 200 and ay['neutra'] in resp, 'iPhone: la Ayuda contesta la respuesta neutra (sin precios ni planes)')
            chk(not malos_de('<body>' + resp + '</body>', '/?r=ayuda'), 'iPhone: la respuesta no tiene textos de venta %s' % malos_de('<body>' + resp + '</body>', '/?r=ayuda'))
        else:
            chk(r.status_code == 200 and resp != '' and ay['neutra'] not in resp, 'web: la Ayuda contesta como siempre')

print('\nResultado: %d bien, %d fallas' % (ok, len(fallos)))
for f in fallos:
    print('  FALLA', f)
sys.exit(1 if fallos else 0)
