<?php /** @var string $pregunta @var ?array $respuesta @var ?string $error */ ?>
<div class="tk-titulo-pagina cabecera">
    <div>
        <h1>¿En qué le ayudamos?</h1>
        <p>Pregunte cómo hacer algo en TuSalón y le respondemos con los pasos del manual.</p>
    </div>
</div>
<section class="tk-tarjeta bloque" data-ayuda>
    <form method="post" action="<?= e(url('ayuda')) ?>">
        <?= campo_csrf() ?>
        <div class="tk-campo campo"><label for="pregunta">Escriba su pregunta</label>
            <textarea id="pregunta" name="pregunta" rows="3" maxlength="500" required placeholder="¿Cómo registro un pago?"><?= e($pregunta) ?></textarea></div>
        <button class="tk-boton boton" type="submit">Preguntar</button>
    </form>
    <?php if ($error): ?><p class="tk-aviso mal aviso aviso-error" role="alert" style="margin-top:12px"><?= e($error) ?></p><?php endif; ?>
</section>
<?php if ($respuesta): ?>
    <section class="tk-tarjeta bloque" data-respuesta-ayuda aria-live="polite">
        <h2>Respuesta</h2>
        <div class="respuesta-ayuda"><?= \TuSalon\Ia::html((string) $respuesta['respuesta']) ?></div>
        <?php if (en_app_ios()): /* iPhone (Apple 3.1.1): sin el WhatsApp de Tukán (es el de ventas) */ ?>
        <p class="suave" style="margin-top:12px">¿Le sirvió? Si no, escríbanos a <a href="mailto:info@tukansoftware.com">info@tukansoftware.com</a>.</p>
        <?php else: ?>
        <p class="suave" style="margin-top:12px">¿Le sirvió? Si no, escríbanos por WhatsApp <a href="https://wa.me/593983662181" target="_blank" rel="noopener">098 366 2181</a>.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?= TukanDemos::ayuda(true) /* manual y primeros pasos en PDF, para todos */ ?>
