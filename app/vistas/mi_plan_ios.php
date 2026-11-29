<?php
/**
 * Mi plan en la app de iPhone (regla 3.1.1 de Apple, 29 nov 2026): SOLO información neutra. Qué cuenta tiene, hasta cuándo está
 * activa y qué módulos tiene encendidos (solo los nombres). Sin precios, sin planes para elegir, sin módulos para agregar o pedir,
 * sin cotizar, pagar, renovar ni cancelar, y sin decir dónde se paga. La llama app/vistas/completa.php cuando en_app_ios().
 * Variables: las mismas de completa.php ($detalle, $catalogo, $plan).
 */
$esDemo = $detalle['demo'];
$vence = $esDemo ? $u['prueba_hasta'] : $u['activo_hasta'];
$activos = array_values(array_filter($catalogo, fn($m) => in_array($m['id'], $detalle['activos'], true) && $m['id'] !== 'facturacion'));
?>
<div class="tk-titulo-pagina cabecera" id="mi-plan-ios">
    <div>
        <h1>Mi plan</h1>
        <p><?= $esDemo ? 'Tu cuenta' : 'Tu plan: <strong>' . e($plan['nombre']) . '</strong>' ?><?= $vence ? ($esDemo ? ' está activa hasta el ' : ' · activo hasta el ') . (new DateTimeImmutable($vence))->format('d/m/Y') : ($esDemo ? ' está activa' : ' · activo') ?>.</p>
    </div>
</div>

<section class="tk-tarjeta bloque">
    <h2>Tus módulos encendidos</h2>
    <?php if (!$activos): ?>
        <p class="tk-vacio vacio">Tu cuenta trae lo de siempre (abajo).</p>
    <?php else: ?>
    <ul class="modulos">
        <?php foreach ($activos as $m): ?>
        <li class="modulo modulo-activo" id="modulo-<?= e($m['id']) ?>" data-modulo="<?= e($m['id']) ?>">
            <span class="modulo-icono" aria-hidden="true"><?= e($m['icono']) ?></span>
            <div class="modulo-cuerpo"><strong><?= e($m['nombre']) ?></strong></div>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>

<section class="tk-tarjeta bloque">
    <h2>Lo que siempre tienes</h2>
    <ul style="margin:0;padding-left:20px">
        <?php foreach (TuSalon\Modulos::BASE as $b): ?><li><?= e($b) ?></li><?php endforeach; ?>
    </ul>
</section>
