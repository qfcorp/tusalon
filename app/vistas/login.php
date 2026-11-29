<div class="tk-saludo">
    <h1>✂️ TuSalón</h1>
    <p>La agenda y la caja de tu peluquería</p>
</div>

<form method="post" class="tk-tarjeta bloque" novalidate>
    <?= campo_csrf() ?>
    <h2>Entrar</h2>
    <?php if ($error): ?><p class="tk-aviso mal aviso aviso-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <div class="tk-campo campo">
        <label for="email">Correo</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="email" required autofocus>
    </div>
    <div class="tk-campo campo">
        <label for="clave">Contraseña</label>
        <input type="password" id="clave" name="clave" autocomplete="current-password" required>
    </div>
    <?php if (!empty($pedir_codigo)): ?>
    <div class="tk-campo campo">
        <label for="codigo">Código de 2 pasos</label>
        <input type="text" id="codigo" name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="20" autofocus>
        <small>Escribe otra vez tu contraseña y el código de 6 dígitos de tu app (o uno de respaldo).</small>
    </div>
    <?php endif; ?>
    <button class="tk-boton boton boton-ancho" type="submit">Entrar</button>
</form>
<?php if (en_app_ios()): /* iPhone (Apple 3.1.1): la app no registra negocios ni pide demos; las cuentas las crea Tukán */ ?>
<p class="suave">¿No tienes cuenta? Pídesela al dueño o al administrador de tu salón.</p>
<?php else: ?>
<p>¿Todavía no tienes cuenta? <a href="<?= e(url('registro')) ?>">Solicitar demo</a></p>
<?php endif; ?>
<p><small><a href="https://tukansoftware.com/terminos.html" target="_blank" rel="noopener">Términos y condiciones</a> · <a href="<?= e(url('privacidad')) ?>">Política de privacidad</a></small></p>
