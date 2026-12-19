<?php
$estados = TuSalon\ListaEspera::ESTADOS;
$dia = fn(string $f) => ucfirst(dia_nombre((int) (new DateTimeImmutable($f))->format('w'))) . ' ' . dia_mes(new DateTimeImmutable($f));
$franja = fn(array $e) => $e['desde'] || $e['hasta']
    ? ($e['desde'] ? 'desde las ' . substr((string) $e['desde'], 0, 5) : '') . ($e['desde'] && $e['hasta'] ? ' ' : '') . ($e['hasta'] ? 'hasta las ' . substr((string) $e['hasta'], 0, 5) : '')
    : 'a cualquier hora';
?>
<div class="tk-titulo-pagina cabecera">
    <div>
        <h1>⏳ Lista de espera</h1>
        <p>Quién quiere un día sin hora libre. Cuando se libera una hora que le sirve, avísale con un toque: el primero que confirma se la queda.</p>
    </div>
    <?php if ($cerradas): ?>
    <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="limpiar">
        <button class="tk-boton secundario boton boton-claro" type="submit" data-confirmar="¿Borrar de la lista los días pasados y las que ya se cerraron?">🧹 Limpiar la lista</button></form>
    <?php endif; ?>
</div>
<?php if ($error): ?><p class="tk-aviso mal aviso aviso-error" role="alert"><?= e($error) ?></p><?php endif; ?>

<div class="rejilla rejilla-2">
<section class="tk-tarjeta bloque" data-lista-espera>
    <h2>Esperando (<?= count($activas) ?>)</h2>
    <?php if (!$activas): ?>
        <p class="suave">Nadie está esperando. Anota aquí a quien quiere un día lleno<?= $enlacePublico ? ', o comparte el enlace para que se anoten solos' : '' ?>.</p>
    <?php endif; ?>
    <?php $diaAnterior = null; foreach ($activas as $e): ?>
        <?php if ($e['fecha'] !== $diaAnterior): $diaAnterior = $e['fecha']; ?><h3 style="margin:14px 0 6px"><?= e($dia($e['fecha'])) ?></h3><?php endif; ?>
        <article class="tk-tarjeta bloque" style="margin-bottom:10px;padding:12px" id="espera-<?= (int) $e['id'] ?>" data-espera="<?= (int) $e['id'] ?>">
            <div class="principal-linea"><strong><?= e($e['nombre']) ?></strong><?= $e['telefono'] ? ' · ' . e($e['telefono']) : '' ?>
                <span class="etq etq-<?= $e['estado'] === 'avisado' ? 'pendiente' : 'reservada' ?>"><?= e($estados[$e['estado']]) ?></span>
                <?php if ($e['origen'] === 'online'): ?><small class="suave">· se anotó en línea</small><?php endif; ?></div>
            <div class="linea-sub"><?= e($e['servicio'] ?: 'Sin servicio') ?> · <?= $e['profesional'] ? 'con ' . e($e['profesional']) : 'con cualquiera' ?> · <?= e($franja($e)) ?>
                <?= $e['notas'] ? '<br><small>' . e($e['notas']) . '</small>' : '' ?></div>
            <?php if ($e['estado'] === 'avisado' && $e['oferta_inicio']): ?>
                <p style="margin:8px 0 4px">📲 Le ofreciste las <strong><?= (new DateTimeImmutable($e['oferta_inicio']))->format('H:i') ?></strong> con <?= e($e['oferta_profesional']) ?>
                    (<?= (new DateTimeImmutable($e['avisado_en']))->format('d/m H:i') ?>). Si confirma, la cita aparece sola en la agenda.</p>
                <?php if ($e['wa_oferta']): ?>
                    <a class="tk-boton ok boton boton-wa <?= ($recienAvisado['id'] ?? 0) === (int) $e['id'] ? '' : 'boton-chico chico' ?>" href="<?= e($e['wa_oferta']) ?>" target="_blank" rel="noopener" data-wa-espera>Enviar por WhatsApp</a>
                <?php else: ?>
                    <p class="suave">Enlace para tomar el turno: <code><?= e(TuSalon\Agenda::urlBase() . '/?r=espera&t=' . $e['token']) ?></code></p>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($e['huecos']): ?>
                <p class="suave" style="margin:8px 0 4px">Horas libres que le sirven:</p>
                <div class="tk-acciones acciones" style="flex-wrap:wrap;gap:6px">
                    <?php foreach ($e['huecos'] as $h): ?>
                        <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="avisar"><input type="hidden" name="espera" value="<?= (int) $e['id'] ?>">
                            <input type="hidden" name="profesional" value="<?= (int) $h['profesional_id'] ?>"><input type="hidden" name="hora" value="<?= e($h['hora']) ?>">
                            <button class="tk-boton secundario chico boton boton-claro boton-chico" type="submit" data-avisar-hueco>Avisar: <?= e($h['hora']) ?> con <?= e($h['profesional']) ?></button></form>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="suave" style="margin:8px 0 4px">Todavía no hay una hora libre que le sirva. Cuando alguien cancele, aparece aquí.</p>
            <?php endif; ?>
            <form method="post" style="margin-top:6px"><?= campo_csrf() ?><input type="hidden" name="accion" value="quitar"><input type="hidden" name="espera" value="<?= (int) $e['id'] ?>">
                <button class="tk-boton secundario chico boton boton-claro boton-chico" type="submit" data-confirmar="¿Quitar a <?= e($e['nombre']) ?> de la lista?">Quitar de la lista</button></form>
        </article>
    <?php endforeach; ?>
</section>

<section class="tk-tarjeta bloque">
    <h2>Anotar en la lista</h2>
    <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="anotar">
        <div class="tk-campo campo"><label for="cliente_id">Cliente</label>
            <select id="cliente_id" name="cliente_id">
                <option value="">Otro (escribe su nombre y celular)</option>
                <?php foreach ($clientes as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $d['cliente_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['nombre']) ?><?= !empty($c['telefono']) ? ' · ' . e($c['telefono']) : '' ?></option><?php endforeach; ?>
            </select></div>
        <div class="fila-campos">
            <div class="tk-campo campo"><label for="nombre">Nombre</label><input type="text" id="nombre" name="nombre" value="<?= e($d['nombre']) ?>" maxlength="120"></div>
            <div class="tk-campo campo"><label for="telefono">Celular</label><input type="tel" id="telefono" name="telefono" value="<?= e($d['telefono']) ?>" placeholder="0991234567"></div>
        </div>
        <div class="fila-campos">
            <div class="tk-campo campo"><label for="fecha">Día que quiere</label><input type="date" id="fecha" name="fecha" value="<?= e($d['fecha']) ?>" min="<?= date('Y-m-d') ?>" required></div>
            <div class="tk-campo campo"><label for="servicio_id">Servicio</label>
                <select id="servicio_id" name="servicio_id" required><option value="">Elige…</option>
                    <?php foreach ($servicios as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $d['servicio_id'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['nombre']) ?> · <?= (int) $s['duracion_minutos'] ?> min</option><?php endforeach; ?>
                </select></div>
        </div>
        <div class="tk-campo campo"><label for="profesional_id">Con quién</label>
            <select id="profesional_id" name="profesional_id"><option value="">Con cualquiera</option>
                <?php foreach ($profesionales as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $d['profesional_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['nombre']) ?></option><?php endforeach; ?>
            </select></div>
        <div class="fila-campos">
            <div class="tk-campo campo"><label for="desde">Desde <small>(opcional)</small></label><input type="time" id="desde" name="desde" value="<?= e($d['desde']) ?>"></div>
            <div class="tk-campo campo"><label for="hasta">Hasta <small>(opcional)</small></label><input type="time" id="hasta" name="hasta" value="<?= e($d['hasta']) ?>"></div>
        </div>
        <div class="tk-campo campo"><label for="notas">Notas <small>(opcional)</small></label><input type="text" id="notas" name="notas" value="<?= e($d['notas']) ?>" maxlength="200"></div>
        <button class="tk-boton boton boton-ancho" type="submit">Anotar en la lista de espera</button>
    </form>
    <?php if ($enlacePublico): ?>
        <p class="suave" style="margin-top:14px">Tus clientes también se pueden anotar solos desde tu página de reservas o con este enlace:<br><code data-enlace-espera><?= e($enlacePublico) ?></code></p>
    <?php else: ?>
        <p class="suave" style="margin-top:14px">Con «Reservas en línea» encendido, tus clientes también se pueden anotar solos.</p>
    <?php endif; ?>

    <?php if ($cerradas): ?>
        <h2 style="margin-top:18px">Ya cerradas</h2>
        <ul class="lista">
            <?php foreach ($cerradas as $e): ?>
                <li><span><?= e($e['nombre']) ?><br><small><?= e($dia($e['fecha'])) ?> · <?= e($e['servicio'] ?: '') ?></small></span>
                    <span class="etq etq-<?= $e['estado'] === 'tomo' ? 'confirmada' : 'cancelada' ?>"><?= e($e['fecha'] < date('Y-m-d') && in_array($e['estado'], ['esperando', 'avisado'], true) ? 'Día pasado' : $estados[$e['estado']]) ?></span></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
</div>
