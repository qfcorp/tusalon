<?php
use TuSalon\WhatsApp;
/** Lista de espera, página pública: $modo = 'anotar' (formulario), 'enlace' (el enlace personal) o 'no' (enlace que no existe). */
$diaTexto = fn(string $f) => ucfirst(dia_nombre((int) (new DateTimeImmutable($f))->format('w'))) . ' ' . dia_mes(new DateTimeImmutable($f));
if ($modo === 'no'): ?>
<section class="bloque" style="text-align:center">
    <h1>No encontramos este enlace</h1>
    <p>El enlace está incompleto o ya no existe. Escribe al salón para ayudarte.</p>
</section>
<?php return; endif;
$nombreSalon = $modo === 'enlace' ? $e['salon'] : $salon['nombre'];
?>
<header class="publico-cabeza">
    <span class="marca-sello" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($nombreSalon, 0, 1))) ?></span>
    <div><h1><?= e($nombreSalon) ?></h1><p>⏳ Lista de espera</p></div>
</header>

<?php if ($modo === 'enlace'):
    $waSalon = $e['salon_telefono'] ? WhatsApp::enlace($e['salon_telefono'], 'Hola, estoy en la lista de espera para el ' . (new DateTimeImmutable($e['fecha']))->format('d/m') . '.') : null; ?>
    <?php if ($aviso): ?><p class="aviso aviso-ok" role="status"><?= e($aviso) ?></p><?php endif; ?>
    <?php if ($avisoError): ?><p class="aviso aviso-error" role="alert"><?= e($avisoError) ?></p><?php endif; ?>
    <section class="bloque confirmacion" data-espera-estado="<?= e($e['estado']) ?>">
        <?php if ($vigente): $ini = new DateTimeImmutable($e['oferta_inicio']); ?>
            <h2>¡Se liberó una hora para ti!</h2>
            <ul class="lista">
                <li><span>Día</span><strong><?= e($diaTexto($e['fecha'])) ?></strong></li>
                <li><span>Hora</span><strong><?= $ini->format('H:i') ?></strong></li>
                <li><span>Con</span><strong><?= e($e['oferta_profesional']) ?></strong></li>
                <li><span>Servicio</span><strong><?= e($e['servicio']) ?></strong></li>
            </ul>
            <p class="suave">Se la queda el primero que confirma.</p>
            <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="tomar">
                <button class="boton boton-ancho" type="submit">✅ Tomar el turno</button></form>
        <?php elseif ($e['estado'] === 'tomo'): ?>
            <h2>Ya tomaste tu turno</h2>
            <?php if ($e['cita_token']): ?><a class="boton boton-ancho" href="/?r=confirmar&amp;t=<?= e($e['cita_token']) ?>">Ver mi cita</a><?php endif; ?>
        <?php elseif (in_array($e['estado'], ['esperando', 'avisado'], true) && $e['fecha'] >= date('Y-m-d')): ?>
            <h2><?= e(explode(' ', trim((string) $e['nombre']))[0]) ?>, estás en la lista de espera</h2>
            <ul class="lista">
                <li><span>Día</span><strong><?= e($diaTexto($e['fecha'])) ?></strong></li>
                <li><span>Servicio</span><strong><?= e($e['servicio'] ?: '') ?></strong></li>
                <li><span>Con</span><strong><?= e($e['profesional'] ?: 'Con cualquiera') ?></strong></li>
            </ul>
            <p>Si se libera una hora que te sirve, el salón te avisa por WhatsApp con este mismo enlace. Guárdalo.</p>
            <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="salir">
                <button class="boton boton-claro boton-ancho" type="submit" data-confirmar="¿Salir de la lista de espera?">Ya no la necesito: salir de la lista</button></form>
        <?php else: ?>
            <h2>Ya no estás en la lista de espera</h2>
            <p>Si todavía quieres una cita, reserva otra hora o escribe al salón.</p>
        <?php endif; ?>
        <div class="acciones" style="margin-top:12px">
            <?php if ($waSalon): ?><a class="boton boton-wa" href="<?= e($waSalon) ?>">Escribir al salón</a><?php endif; ?>
            <?php if ($conReservas): ?><a class="boton boton-claro" href="/?r=reservar&amp;s=<?= e(rawurlencode($e['salon_slug'])) ?>">Ver horas libres</a><?php endif; ?>
        </div>
    </section>
<?php else: ?>
<form method="post" class="reserva" novalidate>
    <?= campo_csrf() ?>
    <?php if ($error): ?><p class="aviso aviso-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <section class="bloque">
        <h2>¿No encontraste hora? Anótate</h2>
        <p class="suave">Si alguien cancela, te avisamos por WhatsApp con un enlace para tomar la hora. Se la queda el primero que confirma.</p>
        <div class="campo"><label for="fecha">¿Qué día quieres?</label>
            <input type="date" id="fecha" name="fecha" value="<?= e($d['fecha']) ?>" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" required></div>
        <div class="campo"><label for="servicio_id">Servicio</label>
            <select id="servicio_id" name="servicio_id" required><option value="">Elige un servicio…</option>
                <?php foreach ($servicios as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $d['servicio_id'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['nombre']) ?> · <?= (int) $s['duracion_minutos'] ?> min</option><?php endforeach; ?>
            </select></div>
        <div class="campo"><label for="profesional_id">¿Con quién?</label>
            <select id="profesional_id" name="profesional_id"><option value="">Con cualquiera</option>
                <?php foreach ($profesionales as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $d['profesional_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['nombre']) ?></option><?php endforeach; ?>
            </select></div>
        <div class="campo"><label>¿A qué hora te sirve? <small>(opcional)</small></label>
            <div class="fila-cumple">
                <input type="time" name="desde" value="<?= e($d['desde']) ?>" aria-label="Desde">
                <input type="time" name="hasta" value="<?= e($d['hasta']) ?>" aria-label="Hasta">
            </div></div>
        <div class="campo"><label for="nombre">Tu nombre</label><input type="text" id="nombre" name="nombre" value="<?= e($d['nombre']) ?>" autocomplete="name" required></div>
        <div class="campo"><label for="telefono">Tu celular</label><input type="tel" id="telefono" name="telefono" value="<?= e($d['telefono']) ?>" placeholder="0991234567" autocomplete="tel" required>
            <small>Te escribiremos por WhatsApp si se libera una hora.</small></div>
        <?= TukanLegal::casillaCliente(url('privacidad'), !empty($_POST['acepta_privacidad'])) ?>
        <div class="trampa" aria-hidden="true"><label for="sitio_web">No llenar</label><input type="text" id="sitio_web" name="sitio_web" tabindex="-1" autocomplete="off"></div>
        <button class="boton boton-ancho" type="submit">Anotarme en la lista de espera</button>
    </section>
    <div class="acciones"><a class="boton boton-claro" href="/?r=reservar&amp;s=<?= e(rawurlencode($salon['slug'])) ?>">Volver a reservar</a></div>
</form>
<?php endif; ?>
