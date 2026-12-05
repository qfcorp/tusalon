<?php
/** Diseño del panel del SUPERADMINISTRADOR con el kit común de Tukán (29 nov 2026): barra de color + menú lateral con emojis + Inicio con botones grandes. Ver docs/LINEA_GRAFICA.md. @var string $contenido @var string $titulo @var ?array $admin */
$rutaActual = (string) ($_GET['r'] ?? '');
require_once __DIR__ . '/../menu_admin.php';
$menuAdminTk = $admin ? tk_menu_admin() : [];
$menuAdminActual = tk_menu_admin_actual($rutaActual);
$avisos = tomar_avisos();
// Si entró desde el Panel Tukán Central, botón para volver allá
$volverCentral = (!empty($_SESSION['desde_central']) && \TuSalon\TukanCentral::config()) ? \TuSalon\TukanCentral::urlCentral() : null;
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#DB2967">
<meta name="robots" content="noindex">
<title><?= e($titulo) ?></title>
<link rel="icon" type="image/png" href="/assets/icono-192.png">
<link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
<link rel="stylesheet" href="/assets/tukan-ui.css?v=1">
<link rel="stylesheet" href="/assets/app.css?v=17">
<style>:root{ --tk-color:#DB2967; --tk-color-claro:#E7719A; --tk-color-texto:#ffffff; }</style>
<?= tukan_idioma_js(frases_js()) ?>
</head>
<body class="tk admin-tk <?= $admin ? 'con-sesion' : 'sin-sesion tk-sin-menu' ?><?= en_app_ios() ? ' tukan-ios' : '' ?>">
<header class="tk-arriba no-imprimir">
    <div style="display:flex;align-items:center;gap:10px;min-width:0">
        <?php if ($admin): ?><button class="tk-boton-menu" type="button" aria-label="Abrir el menú" aria-expanded="false" aria-controls="tk-menu">☰</button><?php endif; ?>
        <a class="tk-marca" href="<?= e(url($admin ? (en_app_ios() ? 'admin_salones' : 'admin') : 'login')) ?>"><img src="/assets/icono-192.png" alt="" width="38" height="38">
            <span><b>Panel Tukán</b><small>TuSalón · Superadministrador</small></span></a>
    </div>
    <?php if ($admin): ?>
    <div class="tk-usuario">
        <?php if ($volverCentral): ?><a class="tk-boton chico secundario" href="<?= e($volverCentral) ?>">← Panel Tukán</a><?php endif; ?>
        <?= tukan_idioma_selector() ?><span class="tk-nombre">👤 <?= e($admin['nombre'] ?? 'Superadministrador') ?></span><span class="tk-rol">Súper</span>
        <a class="tk-salir" href="<?= e(url('admin_salir')) ?>" title="Cerrar sesión">Salir</a>
    </div>
    <?php endif; ?>
</header>
<div class="tk-cuerpo">
<?php if ($admin): ?>
    <nav class="tk-menu no-imprimir" id="tk-menu" aria-label="Menú del panel">
        <?php foreach ($menuAdminTk as [$tituloGrupo, $opciones]): ?>
        <div class="tk-menu-titulo"><?= e($tituloGrupo) ?></div>
        <?php foreach ($opciones as [$r, $texto, $emoji]): ?>
        <a href="<?= e(url($r)) ?>"<?= $menuAdminActual === $r ? ' class="activo" aria-current="page"' : '' ?>><span class="tk-ico" aria-hidden="true"><?= $emoji ?></span> <?= e($texto) ?></a>
        <?php endforeach; ?>
        <?php endforeach; ?>
        <div class="tk-menu-titulo">Mi cuenta</div>
        <a href="<?= e(url('admin_salir')) ?>"><span class="tk-ico" aria-hidden="true">🚪</span> Salir</a>
    </nav>
    <div class="tk-fondo-menu"></div>
<?php endif; ?>
<main class="tk-contenido admin-principal" id="contenido">
    <?php foreach ($avisos as $a): ?>
        <p class="tk-aviso <?= $a['tipo'] === 'error' ? 'mal' : ($a['tipo'] === 'ok' ? 'ok' : '') ?> aviso-<?= e($a['tipo']) ?>" role="status"><?= e($a['texto']) ?></p>
    <?php endforeach; ?>
    <?= $contenido ?>
</main>
</div>
<script src="/assets/tukan-ui.js?v=1" defer></script>
<script src="/assets/app.js?v=11" defer></script>
</body>
</html>
