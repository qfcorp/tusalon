<?php
/**
 * Ficha de un salón en el panel del súper usuario, dentro de la app de iPhone (regla 3.1.1 de Apple, 29 nov 2026).
 * Solo lo neutro: quién es, cómo está la cuenta, sus números, «Entrar como el dueño (soporte)» y «Nueva contraseña».
 * Sin plan, precios, pagos, demo, módulos, recargas ni WhatsApp para ofrecer el plan: eso se hace desde la web.
 * Variables: $salon, $claveNueva.
 */
$s = $salon;
?>
<p><a href="<?= e(url('admin_salones')) ?>">← Todos los salones</a></p>
<div class="cabecera" data-ficha-ios>
    <div><h1><?= e($s['nombre']) ?></h1>
        <p><span class="etq est-<?= e($s['estado_cuenta']) ?>"><?= e(estado_admin_ios((string) $s['estado_cuenta'])) ?></span><?php if (!empty($s['de_ejemplo'])): ?> <span class="etq etq-ejemplo">De ejemplo</span><?php endif; ?></p></div>
    <?php if (empty($s['eliminado_en'])): ?>
    <form method="post" action="<?= e(url('admin_ver', ['id' => $s['id']])) ?>"><?= campo_csrf() ?>
        <button class="boton boton-claro" type="submit">Entrar como el dueño (soporte)</button></form>
    <?php endif; ?>
</div>

<?php if ($claveNueva): ?>
    <section class="bloque" style="border-color:var(--navaja)">
        <h2>Nueva contraseña del dueño</h2>
        <p>Correo: <strong><?= e($claveNueva['email']) ?></strong> · Contraseña: <strong class="clave-temporal"><?= e($claveNueva['clave']) ?></strong></p>
        <p class="suave">Se muestra solo esta vez. Envíasela y pídele que la cambie.</p>
    </section>
<?php endif; ?>

<div class="rejilla rejilla-4">
    <div class="bloque"><div class="cifra"><?= (int) $s['peluqueros'] ?></div><p class="cifra-nombre">Personas en el equipo</p></div>
    <div class="bloque"><div class="cifra"><?= (int) $s['citas_30'] ?></div><p class="cifra-nombre">Citas en 30 días</p></div>
    <div class="bloque"><div class="cifra"><?= (int) $s['clientes'] ?></div><p class="cifra-nombre">Clientes</p></div>
</div>

<section class="bloque">
    <h2>Dueño</h2>
    <p><strong><?= e($s['dueno']) ?></strong><br><?= e($s['dueno_email']) ?><?= !empty($s['telefono']) ? ' · ' . e($s['telefono']) : '' ?></p>
    <?php if (empty($s['eliminado_en'])): ?>
    <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="clave">
        <button class="boton boton-claro boton-chico" type="submit" data-confirmar="¿Crear una contraseña nueva para el dueño? La anterior deja de funcionar.">Nueva contraseña</button></form>
    <?php endif; ?>
</section>
