"""Avisos de Tukán con un navegador de verdad (Playwright/Chromium). Lo llama tests/prueba_web_avisos.sh, que deja corriendo el Panel Tukán
Central de prueba y el programa. Todo lo propio del programa (quién entra, dónde, cómo se apaga el módulo) viene en la variable ESC (JSON).
Variables: BASE, ESC, AVISOS_DIR, SALIDA, CENTRAL_DB, CENTRAL_PID, PREFIJO (para el nombre de las capturas).
Sale con código 1 si algo falla o si el navegador ve errores de JavaScript o de la política de seguridad (CSP)."""
import hashlib, json, os, signal, sqlite3, subprocess, sys, time
from playwright.sync_api import sync_playwright

BASE = os.environ['BASE']
ESC = json.loads(os.environ['ESC'])
AVISOS_DIR, SALIDA, CENTRAL_DB, CENTRAL_PID = os.environ['AVISOS_DIR'], os.environ['SALIDA'], os.environ['CENTRAL_DB'], int(os.environ['CENTRAL_PID'])
PRE = os.environ.get('PREFIJO', 'programa')
N1 = ESC['duena']['ref']
URGENTE, PROMO, NOVEDAD, RECORDATORIO = 'Urgente: mantenimiento esta noche', f'Promo solo para el cliente {N1}', 'Nuevo: **facturas** al exterior', 'Recuerda renovar tu plan'
ok, fallas, errores = 0, [], []


def check(nombre, esperado, real):
    global ok
    if esperado == real:
        ok += 1
        print(f'  OK    {nombre}')
    else:
        fallas.append(nombre)
        print(f'  FALLA {nombre} — esperado {esperado!r}, salió {real!r}')


def sh(cmd):
    return subprocess.run(cmd, shell=True, capture_output=True, text=True, env=os.environ).stdout.strip()


def estado_admin(a):
    return os.path.join(AVISOS_DIR, 'admin_' + hashlib.sha256(f"{a['ref']}|{a['uid']}".encode()).hexdigest()[:24] + '.json')


def otro_dia(a):
    """Simula que pasó un día: la ventana de hoy ya no cuenta (el programa guarda el día en el archivo de ese administrador)."""
    f = estado_admin(a)
    d = json.load(open(f))
    d['dia'] = '2000-01-01'
    json.dump(d, open(f, 'w'))


def nueva(nav, ancho=1100, **kw):
    ctx = nav.new_context(viewport={'width': ancho, 'height': 800}, locale='es-EC', **kw)
    ctx.route('https://tukansoftware.com/**', lambda r: r.fulfill(status=200, content_type='text/html', body='<p>destino de prueba</p>'))
    pg = ctx.new_page()
    pg.on('console', lambda m: errores.append(f'{pg.url}: {m.text}') if m.type in ('error', 'warning') and 'Failed to load resource' not in m.text else None)
    pg.on('pageerror', lambda e: errores.append(f'{pg.url}: {e}'))
    return ctx, pg


def entrar(pg, a, ruta=None, esperar=True):
    L = ESC['login']
    pg.goto(BASE + (ruta or L['ruta']))
    pg.fill(L['email'], a['email'])
    pg.fill(L['clave'], a['clave'])
    pg.click(L['enviar'])
    pg.wait_for_load_state('networkidle')


def sin_avisos(pg):
    pg.wait_for_timeout(900)
    return [pg.locator('#tkav-raiz').count(), pg.locator('.tkav-campana').count(), pg.locator('.tkav-modal').count()]


def lista_json(pg):
    return pg.request.get(f'{BASE}/?tukan_avisos=lista', headers={'X-Tukan-Avisos': '1'}).json()


os.makedirs(SALIDA, exist_ok=True)
with sync_playwright() as p:
    nav = p.chromium.launch()

    print(f"== La dueña ({ESC['duena']['email']}) del cliente {N1}")
    ctx, pg = nueva(nav)
    entrar(pg, ESC['duena'])
    pg.wait_for_selector('.tkav-modal', timeout=8000)
    check('Al entrar sale UNA ventana: la urgente', URGENTE, pg.inner_text('.tkav-modal h2'))
    check('La urgente no tiene ✕ ni «No mostrar más», solo «Entendido»', [0, 0, 'Entendido'], [pg.locator('.tkav-x').count(), pg.locator('.tkav-sec').count(), pg.locator('.tkav-pie button').first.inner_text()])
    check('El texto con **negrita** se dibuja con <b>', 'no habrá servicio', pg.locator('.tkav-modal .tkav-texto b').inner_text())
    check('La campanita está en la barra de arriba', True, pg.locator(ESC['barra'] + ' .tkav-campana').count() == 1)
    pg.keyboard.press('Escape')
    pg.mouse.click(5, 5)
    pg.wait_for_timeout(300)
    check('Escape y clic afuera NO cierran la urgente', 1, pg.locator('.tkav-modal').count())
    pg.screenshot(path=os.path.join(SALIDA, f'{PRE}_ventana_urgente.png'))
    pg.reload()
    pg.wait_for_selector('.tkav-modal', timeout=8000)
    check('Si recarga sin leerla, la urgente vuelve a salir', URGENTE, pg.inner_text('.tkav-modal h2'))
    pg.click('.tkav-pie button')
    pg.wait_for_timeout(300)
    check('«Entendido» la cierra', 0, pg.locator('.tkav-modal').count())
    pg.goto(BASE + ESC['otra'])
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    pg.wait_for_timeout(500)
    check('Cambiar de pantalla el mismo día: ninguna otra ventana (una por día)', 0, pg.locator('.tkav-modal').count())
    check('El recordatorio sale como franja arriba, sin molestar', [True, True], [RECORDATORIO in pg.inner_text('.tkav-franja'), pg.evaluate("document.body.firstElementChild.classList.contains('tkav-franja')")])
    check('La franja trae su botón con el enlace del programa', '/?r=mi_plan', pg.locator('.tkav-franja a').get_attribute('href'))
    check('La campanita cuenta los avisos sin leer (3: la urgente ya se leyó)', '3', pg.inner_text('.tkav-n'))
    pg.screenshot(path=os.path.join(SALIDA, f'{PRE}_franja_y_campana.png'))
    pg.click('.tkav-campana')
    titulos = pg.locator('.tkav-item .tkav-it b').all_inner_texts()
    check('La lista de la campanita trae los 4 avisos que le tocan', sorted([URGENTE, PROMO, NOVEDAD, RECORDATORIO]), sorted(titulos))
    check('El aviso de OTRO cliente no sale', False, 'Aviso de otro cliente' in titulos)
    pg.screenshot(path=os.path.join(SALIDA, f'{PRE}_campana_abierta.png'))
    pg.keyboard.press('Escape')
    check('Los textos de la pantalla están en español', ['Avisos'], [pg.get_attribute('.tkav-campana', 'aria-label').split(' (')[0]])
    # El idioma: los botones se traducen con tukan_tr
    pg.goto(BASE + ESC['en'])
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    check('En inglés la campanita se llama «Alerts» (tukan_tr)', 'Alerts', pg.get_attribute('.tkav-campana', 'aria-label').split(' (')[0])
    pg.click('.tkav-campana')
    check('…y «Marcar todo como leído» sale «Mark all as read»', True, pg.locator('.tkav-link', has_text='Mark all as read').count() == 1)
    pg.goto(BASE + ESC['home'] + ('&' if '?' in ESC['home'] else '?') + 'lang=es')

    print('-- Otros días (una ventana por día)')
    visto = []
    for dia in range(1, 5):
        pg.wait_for_load_state('networkidle')
        time.sleep(0.8)   # que termine de guardar lo que acaba de pasar (si no, el archivo del día se pisaría)
        otro_dia(ESC['duena'])
        pg.reload()
        try:
            pg.wait_for_selector('.tkav-modal', timeout=3500)
        except Exception:
            pass
        if pg.locator('.tkav-modal').count():
            visto.append(pg.inner_text('.tkav-modal h2'))
            if visto[-1] == PROMO:
                check('Ventana normal: trae «Entendido» y «No mostrar más»', True, pg.locator('.tkav-sec').count() == 1)
                pg.click('.tkav-sec')
            else:
                with ctx.expect_page() as nueva_pag:
                    pg.click('.tkav-modal a.tkav-boton')
                nueva_pag.value.close()
                pg.click('.tkav-pie button')
            pg.wait_for_timeout(300)
        check(f'Día {dia + 1}: como máximo una ventana', True, pg.locator('.tkav-modal').count() <= 1)
    check('Salieron una por día, de la más nueva a la más vieja: la promo del cliente y la novedad (la del otro cliente nunca)', [PROMO, NOVEDAD], visto)

    if ESC.get('admin'):
        print('== Otro administrador del mismo cliente')
        ctx2, pa = nueva(nav)
        entrar(pa, ESC['admin'])
        pa.wait_for_selector('.tkav-modal', timeout=8000)
        check('El administrador lleva su propia cuenta: a él también le sale la urgente', URGENTE, pa.inner_text('.tkav-modal h2'))
        pa.click('.tkav-pie button')

    print('== Quien no es administrador, sin sesión, la cuenta de ejemplo y la app de iPhone')
    for u in ESC.get('no_admin', []):
        c, pn = nueva(nav)
        entrar(pn, u)
        check(f"{u['nombre']}: no ve campanita ni ventana ni nada", [0, 0, 0], sin_avisos(pn))
        r = lista_json(pn)
        check(f"{u['nombre']}: si pide la lista a mano le contestan vacío", [True, False, [], None], [r['ok'], r['activo'], r['items'], r['ventana']])
    ctx4, ps = nueva(nav)
    ps.goto(BASE + ESC['login']['ruta'])
    check('Sin sesión (pantalla de entrar) no hay nada de avisos', [0, 0, 0], sin_avisos(ps))
    r = lista_json(ps)
    check('…ni por la consulta', [False, []], [r['activo'], r['items']])
    if ESC.get('ejemplo'):
        c, pe = nueva(nav)
        entrar(pe, ESC['ejemplo'])
        check('La cuenta de ejemplo (no es cliente de Tukán) no ve nada', [0, 0, 0], sin_avisos(pe))
    if ESC.get('ios'):
        ctx6, pi = nueva(nav)
        ctx6.add_cookies([{'name': 'canal', 'value': 'ios', 'url': BASE}])
        entrar(pi, ESC['otro'])
        check('En la app de iPhone (Apple 3.1.1) tampoco: nada de promociones', [0, 0, 0], sin_avisos(pi))

    print('== El cliente 2 (otro cliente)')
    ctx7, pb = nueva(nav)
    entrar(pb, ESC['otro'])
    pb.wait_for_selector('.tkav-modal', timeout=8000)
    check('El cliente 2 también recibe la urgente (es para todo el programa)', URGENTE, pb.inner_text('.tkav-modal h2'))
    pb.click('.tkav-pie button')
    pb.click('.tkav-campana')
    tb = pb.locator('.tkav-item .tkav-it b').all_inner_texts()
    check('La promo del cliente 1 y el aviso del cliente 999 NO le salen al cliente 2', sorted([URGENTE, NOVEDAD, RECORDATORIO]), sorted(tb))

    if ESC.get('super'):
        S = ESC['super']
        print('== El súper usuario de Tukán mirando una cuenta no ve ni lee los avisos del cliente')
        ctx8, psu = nueva(nav)
        entrar(psu, S, S['ruta_login'])
        psu.goto(BASE + S['ir'])
        psu.click(S['boton'])
        psu.wait_for_load_state('networkidle')
        check('El súper usuario está dentro de la cuenta (franja «Estás viendo…»)', 1, psu.locator(S['franja']).count())
        check('…y no ve campanita ni ventana (no lee los avisos por el dueño)', [0, 0, 0], sin_avisos(psu))

    print('== El módulo «avisos_tukan» apagado para el cliente 1')
    sh(ESC['apagar'])
    pg.reload()
    check('Con el módulo apagado la dueña no ve campanita ni ventana', [0, 0, 0], sin_avisos(pg))
    r = lista_json(pg)
    check('…y la consulta a mano contesta vacío', [False, []], [r['activo'], r['items']])
    sh(ESC['encender'])
    pg.reload()
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    check('Vuelve a encenderlo y la campanita regresa', 1, pg.locator('.tkav-campana').count())
    check('Apagarlo no borró lo que ya había leído (la urgente sigue leída: sin ventana)', 0, pg.locator('.tkav-modal').count())

    print('== Celular (390 px)')
    ctx9, pm = nueva(nav, 390, is_mobile=True, has_touch=True)
    entrar(pm, ESC['otro'])
    pm.wait_for_load_state('networkidle')
    time.sleep(0.8)
    otro_dia(ESC['otro'])
    pm.reload()
    pm.wait_for_selector('.tkav-modal', timeout=8000)
    caja = pm.locator('.tkav-modal').bounding_box()
    check('La ventana cabe en el celular', True, caja['x'] >= 0 and caja['x'] + caja['width'] <= 390 and pm.evaluate('document.documentElement.scrollWidth') <= 390)
    pm.screenshot(path=os.path.join(SALIDA, f'{PRE}_ventana_390.png'))
    pm.click('.tkav-pie button')
    pm.click('.tkav-campana')
    caja = pm.locator('.tkav-panel').bounding_box()
    check('La lista de la campanita cabe en el celular', True, caja['x'] >= 0 and caja['x'] + caja['width'] <= 390)
    pm.screenshot(path=os.path.join(SALIDA, f'{PRE}_campana_390.png'))

    print('== Lo que llega al Panel Tukán Central (estadística)')
    pg.goto(BASE + ESC['home'])
    pg.wait_for_timeout(800)
    pb.reload(); pb.wait_for_timeout(800)
    con = sqlite3.connect(CENTRAL_DB)
    filas = con.execute('SELECT count(*) FROM avisos_entregas').fetchone()[0]
    check('El Panel recibió las entregas de los administradores (hay filas en avisos_entregas)', True, filas >= 3)

    print('== El Panel Tukán Central caído: el programa sigue normal')
    os.kill(CENTRAL_PID, signal.SIGTERM)
    time.sleep(0.5)
    for f in os.listdir(AVISOS_DIR):
        if f.startswith('copia_') or f == 'panel.json':
            os.remove(os.path.join(AVISOS_DIR, f))   # sin copia guardada: peor caso
    ctx10, pk = nueva(nav)
    entrar(pk, ESC.get('admin') or ESC['otro'])
    check('La página abre normal aunque el Panel no conteste', True, pk.locator(ESC['contenido']).count() >= 1)
    pk.wait_for_timeout(1500)
    check('No sale ninguna ventana ni error en pantalla', 0, pk.locator('.tkav-modal').count())
    pk.goto(BASE + ESC['otra'])
    check('Y las demás pantallas siguen funcionando', True, pk.locator(ESC['contenido']).count() >= 1)
    nav.close()

check('Sin errores de JavaScript ni de la política de seguridad (CSP) en el navegador', [], errores)
print(f'\n{"FALLARON " + str(len(fallas)) + ": " + " | ".join(fallas) if fallas else "TODO BIEN: " + str(ok) + " pruebas"}')
sys.exit(1 if fallas else 0)
