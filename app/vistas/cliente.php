<div class="tk-titulo-pagina cabecera">
    <h1><?= $id ? e($cliente['nombre']) : 'Nuevo cliente' ?></h1>
    <a class="tk-boton secundario boton boton-claro" href="<?= e(url('clientes')) ?>">Volver</a>
</div>
<div class="rejilla rejilla-2">
    <form method="post" class="tk-tarjeta bloque">
        <?= campo_csrf() ?>
        <?php if ($error): ?><p class="tk-aviso mal aviso aviso-error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <div class="tk-campo campo">
            <label for="nombre">Nombre</label>
            <input type="text" id="nombre" name="nombre" value="<?= e($cliente['nombre']) ?>" required>
        </div>
        <div class="fila-campos">
            <div class="tk-campo campo">
                <label for="telefono">Celular</label>
                <input type="tel" id="telefono" name="telefono" value="<?= e($cliente['telefono']) ?>" placeholder="0991234567">
            </div>
            <fieldset class="tk-campo campo cumple">
                <legend>Cumpleaños <small>(día y mes)</small></legend>
                <div class="fila-cumple">
                    <select name="cumple_dia" aria-label="Día del cumpleaños"><option value="">Día</option>
                        <?php for ($i = 1; $i <= 31; $i++): ?><option value="<?= $i ?>" <?= (int) $cliente['cumple_dia'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select>
                    <select name="cumple_mes" aria-label="Mes del cumpleaños"><option value="">Mes</option>
                        <?php foreach (['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'] as $i => $m): ?>
                            <option value="<?= $i + 1 ?>" <?= (int) $cliente['cumple_mes'] === $i + 1 ? 'selected' : '' ?>><?= $m ?></option><?php endforeach; ?></select>
                </div>
            </fieldset>
        </div>
        <div class="fila-campos">
            <?php $paisCli = (string) ($cliente['pais'] ?? '') ?: 'Ecuador'; $paisesCli = TuSalon\FacturaTukan::PAISES; if (!in_array($paisCli, $paisesCli, true)) $paisesCli[] = $paisCli; ?>
            <div class="tk-campo campo">
                <label for="pais"><strong>País</strong> <small>(Ecuador por defecto)</small></label>
                <select id="pais" name="pais"><?php foreach ($paisesCli as $pc): ?><option value="<?= e($pc) ?>" <?= $pc === $paisCli ? 'selected' : '' ?>><?= e($pc) ?></option><?php endforeach; ?></select>
            </div>
            <div class="tk-campo campo">
                <label for="ciudad">Ciudad <small>(opcional)</small></label>
                <input type="text" id="ciudad" name="ciudad" value="<?= e($cliente['ciudad'] ?? '') ?>" maxlength="80">
            </div>
        </div>
        <div class="fila-campos">
            <div class="tk-campo campo">
                <label for="cedula">Cédula, RUC o pasaporte <small>(para la factura, opcional)</small></label>
                <input type="text" id="cedula" name="cedula" value="<?= e($cliente['cedula'] ?? '') ?>" maxlength="13">
            </div>
            <div class="tk-campo campo">
                <label for="direccion">Dirección <small>(para la factura, opcional)</small></label>
                <input type="text" id="direccion" name="direccion" value="<?= e($cliente['direccion'] ?? '') ?>" maxlength="255">
            </div>
        </div>
        <p class="suave" style="margin-top:-6px"><small>Con cédula o RUC ecuatoriano válido siempre se factura con IVA. Con otro país y sin cédula/RUC válido, la factura sale sin IVA.</small></p>
        <div class="tk-campo campo">
            <label for="email">Correo <small>(opcional)</small></label>
            <input type="email" id="email" name="email" value="<?= e($cliente['email']) ?>">
        </div>
        <div class="tk-campo campo">
            <label for="alergias">Alergias <small>(tintes, productos)</small></label>
            <input type="text" id="alergias" name="alergias" value="<?= e($cliente['alergias']) ?>">
        </div>
        <div class="tk-campo campo">
            <label for="notas">Notas</label>
            <textarea id="notas" name="notas" rows="3"><?= e($cliente['notas']) ?></textarea>
        </div>
        <button class="tk-boton boton boton-ancho" type="submit">Guardar cliente</button>
        <?php if (!modulo('ficha_tecnica') && !es_recepcion($u)): ?><div style="margin-top:12px"><?= aviso_modulo('ficha_tecnica') ?></div><?php endif; ?>
    </form>

    <?php if ($id): ?>
    <section class="tk-tarjeta bloque">
        <?php if ($faltas > 0): ?>
            <div class="aviso <?= $maxFaltas > 0 && $faltas >= $maxFaltas ? 'aviso-error' : '' ?>" style="margin-bottom:14px">
                <strong><?= $faltas ?> <?= $faltas === 1 ? 'falta' : 'faltas' ?></strong> (citas a las que no llegó sin avisar).
                <?php if ($maxFaltas > 0 && $faltas >= $maxFaltas): ?>No puede reservar en línea.<?php endif; ?>
                <form method="post" style="margin-top:8px"><?= campo_csrf() ?><input type="hidden" name="accion" value="perdonar">
                    <button class="tk-boton secundario chico boton boton-claro boton-chico" type="submit">Perdonar faltas</button></form>
            </div>
        <?php endif; ?>
        <?php if (!empty($multasCliente)): $pend = array_filter($multasCliente, fn($m) => $m['estado'] === 'pendiente' && (float) $m['pendiente'] > 0); /* Cobro por no venir */ ?>
            <div class="aviso <?= $pend ? 'aviso-error' : '' ?>" style="margin-bottom:14px" data-multas-cliente>
                <strong>🚫 Multas<?= $pend ? ': debe ' . dinero(array_sum(array_map(fn($m) => (float) $m['pendiente'], $pend))) : '' ?></strong>
                <ul class="lista" style="margin:6px 0">
                    <?php foreach ($multasCliente as $m): if ($m['estado'] === 'anulada') continue; ?>
                        <li><span><?= e(TuSalon\Multas::MOTIVOS[$m['motivo']]) ?> · <?= (new DateTimeImmutable($m['inicio']))->format('d/m/Y') ?><br><small><?= e(texto_multa($m)) ?></small></span>
                            <span><span class="etq etq-<?= $m['estado'] === 'cobrada' ? 'confirmada' : ($m['estado'] === 'pendiente' ? 'pendiente' : 'cancelada') ?>"><?= e(TuSalon\Multas::ESTADOS[$m['estado']]) ?></span>
                            <?php if ($m['estado'] === 'pendiente' && es_dueno_o_admin($u)): ?>
                                <form method="post" style="margin-top:4px"><?= campo_csrf() ?><input type="hidden" name="accion" value="multa_perdonar"><input type="hidden" name="multa" value="<?= (int) $m['id'] ?>">
                                    <button class="tk-boton secundario chico boton boton-claro boton-chico" type="submit" data-confirmar="¿Perdonar esta multa?">Perdonar</button></form>
                            <?php endif; ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($pend): ?>
                    <form method="post" class="tk-acciones acciones"><?= campo_csrf() ?><input type="hidden" name="accion" value="multa_cobrar">
                        <select name="metodo" aria-label="Cómo pagó la multa" style="width:auto"><?php foreach (metodos_pago() as $k => $v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?></select>
                        <button class="tk-boton chico boton boton-chico" type="submit">Cobrar la multa ahora</button></form>
                    <small>O se cobra sola en su próxima visita (te avisamos al cobrar).</small>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <h2>Visitas</h2>
        <?php if (!$historial): ?>
            <p class="suave">Todavía no tiene citas.</p>
        <?php else: ?>
            <ul class="lista">
                <?php foreach ($historial as $h): ?>
                    <li>
                        <div>
                            <div class="principal-linea"><?= e($h['servicios']) ?></div>
                            <div class="linea-sub"><?= (new DateTimeImmutable($h['inicio']))->format('d/m/Y H:i') ?> · <?= e($h['profesional']) ?></div>
                        </div>
                        <span class="etq etq-<?= e($h['estado']) ?>"><?= e(str_replace('_', ' ', $h['estado'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <a class="tk-boton secundario boton boton-claro" href="<?= e(url('cita_nueva', ['cliente_id' => $id])) ?>">Agendar cita</a>
    </section>
    <?php endif; ?>

    <?php if ($id && $fidelidad): ?>
    <?php if (modulo('ficha_tecnica')): ?>
    <section class="tk-tarjeta bloque">
        <h2>Ficha técnica de color</h2>
        <p><?= $fidelidad['fichas'] ? $fidelidad['fichas'] . ($fidelidad['fichas'] === 1 ? ' ficha guardada' : ' fichas guardadas') . '.' : 'Todavía no tiene fichas.' ?>
            Fórmulas, tiempos y fotos de antes y después.</p>
        <a class="tk-boton boton" href="<?= e(url('ficha', ['cliente' => $id])) ?>"><?= $fidelidad['fichas'] ? 'Ver ficha técnica' : 'Crear ficha técnica' ?></a>
    </section>
    <?php endif; ?>

    <?php if (modulo('paquetes_regalo') || modulo('puntos')): ?>
    <section class="tk-tarjeta bloque">
        <h2><?= modulo('paquetes_regalo') && modulo('puntos') ? 'Paquetes y puntos' : (modulo('puntos') ? 'Puntos' : 'Paquetes') ?></h2>
        <?php if (!modulo('puntos')): ?>
        <?php elseif ($fidelidad['config']['activo']): ?>
            <p style="font-size:1.1rem">Puntos: <strong><?= number_format($fidelidad['puntos'], 0, ',', '.') ?></strong>
                <small>(= <?= dinero($fidelidad['puntos'] * $fidelidad['config']['valor']) ?>)</small></p>
        <?php else: ?>
            <p class="suave">Los puntos están apagados. Actívalos en <a href="<?= e(url('puntos')) ?>">Puntos</a>.</p>
        <?php endif; ?>
        <?php if (modulo('paquetes_regalo') && $fidelidad['paquetes']): ?>
            <ul class="lista">
            <?php foreach ($fidelidad['paquetes'] as $pq): ?>
                <li style="<?= $pq['vigente'] ? '' : 'opacity:.55' ?>"><div><div class="principal-linea"><?= e($pq['nombre']) ?></div>
                    <div class="linea-sub">Usó <?= (int) $pq['sesiones_usadas'] ?> de <?= (int) $pq['sesiones_total'] ?><?= $pq['vence_en'] ? ' · vence ' . (new DateTimeImmutable($pq['vence_en']))->format('d/m/Y') : '' ?><?= $pq['anulado'] ? ' · anulado' : '' ?></div></div>
                    <span class="etq <?= $pq['vigente'] ? 'etq-confirmada' : 'etq-reservada' ?>"><?= $pq['vigente'] ? 'Le quedan ' . (int) $pq['quedan'] : 'Terminado' ?></span></li>
            <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if (modulo('paquetes_regalo')): ?><a class="tk-boton secundario boton boton-claro" href="<?= e(url('paquetes', ['cliente' => $id])) ?>">Venderle un paquete</a><?php endif; ?>
        <?php if (modulo('puntos') && $fidelidad['movs']): ?>
            <h3 style="margin-top:14px">Últimos puntos</h3>
            <ul class="lista"><?php foreach ($fidelidad['movs'] as $m): ?>
                <li><span><?= e($m['motivo']) ?><br><small><?= (new DateTimeImmutable($m['fecha']))->format('d/m/Y') ?></small></span>
                    <span class="monto <?= (int) $m['puntos'] < 0 ? 'monto-neg' : '' ?>"><?= (int) $m['puntos'] > 0 ? '+' : '' ?><?= (int) $m['puntos'] ?></span></li>
            <?php endforeach; ?></ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php endif; ?>
</div>
