<?php
use TuSalon\{Agenda, Automaticas, WhatsApp};
$ini = new DateTimeImmutable($cita['inicio']);
$fin = new DateTimeImmutable($cita['fin']);
$total = array_sum(array_map(fn($s) => (float) $s['precio'], $cita['lista_servicios']));
$enlaceCliente = Agenda::urlBase() . '/?r=confirmar&t=' . $cita['token'];
$wa = WhatsApp::enlace($cita['telefono'], WhatsApp::recordatorio($cita['cliente'] ?: 'cliente', $u['salon'], $ini, $cita['profesional'])
    . "\nValor: " . dinero($total) . "\nConfirma o cancela aquí: $enlaceCliente");
$waCalificar = WhatsApp::enlace($cita['telefono'], Automaticas::textoPedirCalificacion($cita + ['salon' => $u['salon']], Agenda::urlBase()));
$estados = ['pendiente' => 'Solicitud por aceptar', 'reservada' => 'Reservada', 'confirmada' => 'Confirmada',
            'atendida' => 'Atendida y cobrada', 'no_asistio' => 'No asistió', 'cancelada' => 'Cancelada', 'rechazada' => 'Rechazada'];
$abierta = in_array($cita['estado'], ['reservada', 'confirmada'], true);
$boton = fn(string $estado, string $texto, string $clase = 'boton-claro', string $confirmar = '') =>
    '<form method="post" style="display:inline">' . campo_csrf()
    . '<input type="hidden" name="estado" value="' . $estado . '">'
    . '<button class="tk-boton boton ' . $clase . '" type="submit"' . ($confirmar ? ' data-confirmar="' . e($confirmar) . '"' : '') . '>' . $texto . '</button></form>';
?>
<div class="tk-titulo-pagina cabecera">
    <div>
        <h1><?= e($cita['cliente'] ?: 'Cita sin cliente') ?></h1>
        <p><?= $ini->format('d/m/Y') ?>, <?= $ini->format('H:i') ?> a <?= $fin->format('H:i') ?> · con <?= e($cita['profesional']) ?></p>
    </div>
    <span class="etq etq-<?= e($cita['estado']) ?>"><?= $estados[$cita['estado']] ?><?= $cita['estado'] === 'cancelada' && $cita['cancelada_por'] === 'cliente' ? ' por el cliente' : '' ?></span>
</div>

<div class="rejilla rejilla-2">
    <section class="tk-tarjeta bloque">
        <h2>Servicios</h2>
        <ul class="lista">
            <?php foreach ($cita['lista_servicios'] as $s): ?>
                <li><span><?= e($s['nombre']) ?><?php if ((float) $s['precio'] !== (float) $s['precio_lista']): ?><br><small>Precio normal <?= dinero($s['precio_lista']) ?></small><?php endif; ?></span><span class="monto"><?= dinero($s['precio']) ?></span></li>
            <?php endforeach; ?>
            <li><strong>Total</strong><strong class="monto"><?= dinero($total) ?></strong></li>
        </ul>
        <?php if ($cita['notas']): ?><p class="suave">Notas: <?= e($cita['notas']) ?></p><?php endif; ?>
        <?php if ($cita['anticipo_estado'] !== 'no'): $ae = $cita['anticipo_estado']; ?>
            <div class="ya-pagado" style="margin-top:12px">
                <h3>Anticipo: <?= dinero($cita['anticipo']) ?></h3>
                <p style="margin-bottom:8px"><span class="etq <?= in_array($ae, ['pagado', 'usado'], true) ? 'etq-confirmada' : ($ae === 'por_revisar' ? 'etq-pendiente' : 'etq-reservada') ?>"><?= e(TuSalon\Anticipos::ESTADOS[$ae] ?? $ae) ?></span>
                    <?php if ($cita['anticipo_metodo']): ?> · <?= e(metodos_pago()[$cita['anticipo_metodo']] ?? $cita['anticipo_metodo']) ?><?php endif; ?>
                    <?php if ($cita['anticipo_referencia'] && !str_starts_with($cita['anticipo_referencia'], 'TS') && !str_starts_with($cita['anticipo_referencia'], 'Payphone')): ?> · <?= e($cita['anticipo_referencia']) ?><?php endif; ?></p>
                <?php if ($cita['anticipo_comprobante'] && in_array($ae, ['por_revisar', 'rechazado', 'pagado', 'usado'], true)): ?>
                    <a class="comprobante" href="<?= e(url('comprobante', ['cita' => $cita['id']])) ?>" target="_blank"><img src="<?= e(url('comprobante', ['cita' => $cita['id']])) ?>" alt="Comprobante del anticipo" style="max-height:320px"></a>
                <?php endif; ?>
                <?php if (in_array($ae, ['pendiente', 'por_revisar', 'rechazado'], true) && !es_peluquero($u)): ?>
                    <div class="tk-acciones acciones" style="margin-top:10px">
                        <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="anticipo_ok">
                            <select name="metodo" aria-label="Cómo pagó el anticipo" style="width:auto;margin-bottom:6px">
                                <?php foreach (['transferencia' => 'Transferencia', 'deuna' => 'DeUna', 'efectivo' => 'Efectivo', 'payphone' => 'Payphone'] as $k => $t): ?>
                                    <option value="<?= $k ?>" <?= ($cita['anticipo_metodo'] ?: 'transferencia') === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select>
                            <button class="tk-boton chico boton boton-chico" type="submit">Recibí el anticipo</button></form>
                        <?php if ($ae === 'por_revisar'): ?>
                        <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="anticipo_no">
                            <button class="tk-boton chico boton boton-peligro boton-chico" type="submit" data-confirmar="¿El comprobante no es válido? El cliente podrá subir otro.">Comprobante no válido</button></form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="tk-tarjeta bloque">
        <h2>Qué hacer</h2>
        <div class="tk-acciones acciones" style="flex-direction:column;align-items:stretch">
            <?php if ($cita['estado'] === 'pendiente'): ?>
                <p>El cliente la pidió en línea<?= in_array($cita['anticipo_estado'], ['pagado'], true) ? ' y ya pagó el anticipo' : '' ?><?= $cita['expira_en'] ? '. Si nadie responde, la hora se libera a las ' . (new DateTimeImmutable($cita['expira_en']))->format('H:i') : '' ?>.</p>
                <form method="post" action="<?= e(url('solicitudes')) ?>" class="form-aceptar"><?= campo_csrf() ?><input type="hidden" name="cita" value="<?= (int) $cita['id'] ?>">
                    <?php foreach ($cita['lista_servicios'] as $sv): ?>
                        <label class="valor-aceptar"><span>Valor a cobrar<?= count($cita['lista_servicios']) > 1 ? ' · ' . e($sv['nombre']) : '' ?></span>
                            <span class="con-signo">$<input type="number" name="precio[<?= (int) $sv['id'] ?>]" value="<?= e(number_format((float) $sv['precio'], 2, '.', '')) ?>"
                                   step="0.01" min="0" inputmode="decimal" aria-label="Valor de <?= e($sv['nombre']) ?>"></span></label>
                    <?php endforeach; ?>
                    <button class="tk-boton boton boton-ancho" name="accion" value="aceptar" type="submit">Aceptar cita</button>
                    <small>Al cliente le llega este valor en la confirmación.</small></form>
                <form method="post" action="<?= e(url('solicitudes')) ?>"><?= campo_csrf() ?><input type="hidden" name="cita" value="<?= (int) $cita['id'] ?>">
                    <button class="tk-boton boton boton-peligro boton-ancho" name="accion" value="rechazar" type="submit" data-confirmar="¿Rechazar esta solicitud?">Rechazar</button></form>
            <?php elseif ($abierta): ?>
                <?php if ($cita['confirmada_cliente_en']): ?>
                    <p class="tk-aviso ok aviso aviso-ok">✅ El cliente confirmó que viene (<?= (new DateTimeImmutable($cita['confirmada_cliente_en']))->format('d/m H:i') ?>).</p>
                <?php elseif ($cita['recordatorio_en']): ?>
                    <p class="suave">Recordatorio enviado el <?= (new DateTimeImmutable($cita['recordatorio_en']))->format('d/m H:i') ?>. Aún no confirma.</p>
                <?php endif; ?>
                <a class="tk-boton boton" href="<?= e(url('cobrar', ['cita' => $cita['id']])) ?>">Cobrar <?= dinero($total) ?></a>
                <?php if ($wa): ?>
                    <a class="tk-boton ok boton boton-wa" href="<?= e($wa) ?>" target="_blank" rel="noopener">Enviar recordatorio por WhatsApp</a>
                <?php else: ?>
                    <p class="suave">Este cliente no tiene celular. Agrégalo en <a href="<?= e(url('clientes')) ?>">Clientes</a> para mandarle recordatorios.</p>
                <?php endif; ?>
                <?php if ($cita['estado'] === 'reservada') echo $boton('confirmada', 'Marcar como confirmada'); ?>
                <?= $boton('no_asistio', 'No asistió', 'boton-peligro', '¿Marcar que el cliente no llegó?' . ($multaPosible > 0 ? ' Se le carga la multa de ' . dinero($multaPosible) . '.' : '')) ?>
                <?= $boton('cancelada', 'Cancelar cita', 'boton-peligro', '¿Cancelar esta cita?') ?>
                <?php if ($multaPosible > 0 && !es_peluquero($u)): /* Cobro por no venir */ ?>
                    <form method="post" style="display:inline"><?= campo_csrf() ?><input type="hidden" name="accion" value="cancelo_tarde">
                        <button class="tk-boton boton boton-peligro" type="submit" data-confirmar="¿El cliente avisó tarde? La cita se cancela y se le carga la multa de <?= e(dinero($multaPosible)) ?>.">Canceló tarde (multa <?= dinero($multaPosible) ?>)</button></form>
                <?php endif; ?>
            <?php elseif ($cita['estado'] === 'atendida'): ?>
                <p>Esta cita ya se cobró. Puedes verla en <a href="<?= e(url('caja', ['fecha' => $ini->format('Y-m-d')])) ?>">la caja de ese día</a>.</p>
                <?php if (empty($cita['privado_oculto'])): ?><a class="tk-boton secundario boton boton-claro" href="<?= e(url('fotos', ['cita' => $cita['id']])) ?>">Fotos del servicio</a><?php endif; ?>
                <?php if ($calificacion): ?>
                    <p>Calificación del cliente: <span class="estrellas" aria-label="<?= (int) $calificacion['estrellas'] ?> de 5"><?= str_repeat('★', (int) $calificacion['estrellas']) . str_repeat('☆', 5 - (int) $calificacion['estrellas']) ?></span>
                        <?php if ($calificacion['comentario']): ?><br><small>"<?= e($calificacion['comentario']) ?>"</small><?php endif; ?></p>
                <?php elseif ($waCalificar && $cita['cliente_id']): ?>
                    <a class="tk-boton ok boton boton-wa" href="<?= e($waCalificar) ?>" target="_blank" rel="noopener">Pedir calificación por WhatsApp</a>
                <?php endif; ?>
            <?php else: ?>
                <?php if ($multa && $multa['estado'] !== 'anulada'): /* Cobro por no venir */ ?>
                    <p class="tk-aviso aviso" data-multa-cita>🚫 <?= e(texto_multa($multa)) ?>
                        <?php if ($cita['cliente_id'] && empty($cita['privado_oculto'])): ?><br><a href="<?= e(url('cliente', ['id' => $cita['cliente_id']])) ?>">Ver su ficha</a><?php endif; ?></p>
                <?php endif; ?>
                <?= $boton('reservada', 'Volver a abrir la cita', 'boton-claro', $multa && $multa['estado'] !== 'anulada' ? '¿Volver a abrir la cita? Su multa se anula.' : '') ?>
            <?php endif; ?>
            <?php if ($enEspera): /* Lista de espera: quién puede tomar la hora que quedó libre */ ?>
                <div class="tk-aviso aviso" data-lista-espera-cita>
                    <p style="margin:0 0 8px">⏳ <strong><?= count($enEspera) === 1 ? '1 persona de la lista de espera puede' : count($enEspera) . ' personas de la lista de espera pueden' ?> tomar esta hora</strong></p>
                    <?php foreach ($enEspera as $le): ?>
                        <form method="post" action="<?= e(url('lista_espera')) ?>" style="margin-bottom:6px"><?= campo_csrf() ?>
                            <input type="hidden" name="accion" value="avisar"><input type="hidden" name="espera" value="<?= (int) $le['id'] ?>">
                            <input type="hidden" name="profesional" value="<?= (int) $le['oferta_prof'] ?>"><input type="hidden" name="hora" value="<?= e($le['hora']) ?>">
                            <button class="tk-boton ok boton boton-wa boton-ancho" type="submit">Avisar a <?= e($le['nombre']) ?> · <?= e($le['hora']) ?></button></form>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <a class="tk-boton secundario boton boton-claro" href="<?= e(url('agenda', ['fecha' => $ini->format('Y-m-d')])) ?>">Ver la agenda del día</a>
        </div>
    </section>
</div>
