<?php
$anterior = $desde->modify('-1 month')->format('Y-m');
$siguiente = $desde->modify('+1 month')->format('Y-m');
$r = $reporte;
?>
<div class="tk-titulo-pagina cabecera">
    <div>
        <h1>🚫 Faltas y multas</h1>
        <p>Tu política de cancelación y lo que cobraste a quienes no vinieron o cancelaron tarde.</p>
    </div>
</div>
<?php if ($error): ?><p class="tk-aviso mal aviso aviso-error" role="alert"><?= e($error) ?></p><?php endif; ?>

<div class="rejilla rejilla-2">
<section class="tk-tarjeta bloque" data-reporte-multas>
    <div class="cabecera" style="margin-bottom:8px">
        <a class="tk-boton secundario chico boton boton-claro boton-chico" href="<?= e(url('multas', ['mes' => $anterior])) ?>" aria-label="Mes anterior">‹</a>
        <h2 style="margin:0"><?= e(ucfirst(mes_nombre((int) $desde->format('n') - 1))) ?> <?= $desde->format('Y') ?></h2>
        <a class="tk-boton secundario chico boton boton-claro boton-chico" href="<?= e(url('multas', ['mes' => $siguiente])) ?>" aria-label="Mes siguiente">›</a>
    </div>
    <ul class="lista">
        <li><span>No llegaron</span><strong data-cifra="faltas"><?= (int) $r['faltas'] ?></strong></li>
        <li><span>Cancelaron (el cliente)</span><strong><?= (int) $r['cancelaciones_cliente'] ?></strong></li>
        <li><span>Multas puestas</span><strong data-cifra="multas"><?= (int) $r['multas'] ?> · <?= dinero($r['monto']) ?></strong></li>
        <li><span>Cobradas</span><strong class="monto" data-cifra="cobrado"><?= dinero($r['cobrado']) ?></strong></li>
        <li><span>· con el anticipo que ya pagaron</span><span class="monto"><?= dinero($r['del_anticipo']) ?></span></li>
        <li><span>· cobradas en caja</span><span class="monto"><?= dinero($r['cobrado_caja']) ?></span></li>
        <li><span>Por cobrar</span><strong class="monto" data-cifra="por_cobrar"><?= dinero($r['por_cobrar']) ?></strong></li>
        <li><span>Perdonadas</span><span class="monto"><?= dinero($r['perdonado']) ?></span></li>
    </ul>
    <h3 style="margin-top:14px">Detalle</h3>
    <?php if (!$r['lista']): ?>
        <p class="suave">No hay multas en este mes.</p>
    <?php else: ?>
        <ul class="lista">
            <?php foreach ($r['lista'] as $m): ?>
                <li><div>
                        <div class="principal-linea"><a href="<?= e(url('cliente', ['id' => $m['cliente_id']])) ?>"><?= e($m['cliente']) ?></a> · <?= e(TuSalon\Multas::MOTIVOS[$m['motivo']]) ?></div>
                        <div class="linea-sub"><?= (new DateTimeImmutable($m['inicio']))->format('d/m H:i') ?> con <?= e($m['profesional']) ?> · <?= e(texto_multa($m)) ?></div>
                    </div>
                    <span style="text-align:right"><span class="monto"><?= dinero($m['monto']) ?></span><br>
                        <span class="etq etq-<?= $m['estado'] === 'cobrada' ? 'confirmada' : ($m['estado'] === 'pendiente' ? 'pendiente' : 'cancelada') ?>"><?= e(TuSalon\Multas::ESTADOS[$m['estado']]) ?></span>
                        <?php if ($m['estado'] === 'pendiente'): ?>
                            <form method="post" style="margin-top:4px"><?= campo_csrf() ?><input type="hidden" name="accion" value="perdonar"><input type="hidden" name="multa" value="<?= (int) $m['id'] ?>">
                                <button class="tk-boton secundario chico boton boton-claro boton-chico" type="submit" data-confirmar="¿Perdonar esta multa?">Perdonar</button></form>
                        <?php endif; ?></span></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="tk-tarjeta bloque">
    <h2>Tu política</h2>
    <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="guardar">
        <div class="tk-campo campo"><label for="horas_cancelacion">Se puede cancelar sin multa hasta</label>
            <select id="horas_cancelacion" name="horas_cancelacion">
                <?php foreach ([0, 1, 2, 3, 4, 6, 12, 24, 48] as $h): ?><option value="<?= $h ?>" <?= $config['horas_cancelacion'] === $h ? 'selected' : '' ?>><?= $h === 0 ? 'Hasta la hora de la cita' : $h . ' ' . ($h === 1 ? 'hora' : 'horas') . ' antes' ?></option><?php endforeach; ?>
            </select>
            <small>Es el mismo plazo del enlace de la cita (Horario y reservas en línea).</small></div>
        <div class="fila-campos">
            <div class="tk-campo campo"><label for="multa_tipo">La multa es</label>
                <select id="multa_tipo" name="multa_tipo">
                    <option value="fijo" <?= $config['multa_tipo'] === 'fijo' ? 'selected' : '' ?>>Un valor fijo ($)</option>
                    <option value="porcentaje" <?= $config['multa_tipo'] === 'porcentaje' ? 'selected' : '' ?>>Un % del valor de la cita</option>
                </select></div>
            <div class="tk-campo campo"><label for="multa_valor">Valor <small>(0 = sin multa)</small></label>
                <input type="number" id="multa_valor" name="multa_valor" value="<?= e(number_format($config['multa_valor'], 2, '.', '')) ?>" step="0.01" min="0" inputmode="decimal"></div>
        </div>
        <label class="opcion" style="margin-bottom:12px"><input type="checkbox" name="multa_cancela_tarde" value="1" <?= $config['multa_cancela_tarde'] ? 'checked' : '' ?>>
            <span><strong>Cancelar tarde también tiene multa</strong><small>El cliente puede cancelar desde su enlace después del plazo, aceptando la multa (así la hora se libera para la lista de espera).</small></span></label>
        <div class="tk-campo campo"><label for="multa_texto">Algo más para tus clientes <small>(opcional)</small></label>
            <input type="text" id="multa_texto" name="multa_texto" value="<?= e((string) $config['multa_texto']) ?>" maxlength="300" placeholder="Ej.: Si tienes una emergencia, escríbenos."></div>
        <button class="tk-boton boton boton-ancho" type="submit">Guardar política</button>
    </form>
    <h3 style="margin-top:16px">Así la ven tus clientes</h3>
    <?php if ($politica): ?>
        <p class="tk-aviso aviso" data-politica><?= e($politica) ?></p>
    <?php else: ?>
        <p class="suave">Sin multa: tus clientes no ven ninguna política. Pon un valor mayor a 0 para empezar.</p>
    <?php endif; ?>
    <h3 style="margin-top:16px">Cómo funciona</h3>
    <ul class="suave" style="padding-left:18px">
        <li>Si el cliente no llega, marca la cita como <strong>No asistió</strong>; si avisó tarde, usa <strong>Canceló tarde</strong>.</li>
        <li>Si pagó un anticipo, el anticipo se queda como multa (ya está en tu caja).</li>
        <li>Si no hubo anticipo, la multa queda en su ficha y te avisamos al cobrarle su próxima visita.</li>
        <li>Si te equivocaste, vuelve a abrir la cita: la multa se anula. También puedes perdonarla.</li>
    </ul>
</section>
</div>
