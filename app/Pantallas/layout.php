<?php $esAdmin = \App\Seguridad\Permisos::esAdministrador(); ?>
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= esc($titulo) ?> · SIPAC</title><link rel="stylesheet" href="<?= esc(base_url('css/sipac.css?v=11'), 'attr') ?>"></head>
<body class="app">
<header class="topbar">
    <a class="brand" href="<?= esc(site_url('panel'), 'attr') ?>"><span><strong>SIPAC</strong><small>Administración de compras</small></span></a>
    <div class="topbar__user"><span><?= $esAdmin ? 'Administrador' : 'Departamento' ?>: <?= esc(session('usuario')) ?></span><form method="post" action="<?= esc(site_url('salir'), 'attr') ?>"><?= csrf_field() ?><button class="link-button" type="submit">Salir</button></form></div>
</header>
<div class="app__body"><aside class="sidebar">
    <p class="sidebar__label"><?= $esAdmin ? 'ADMINISTRACIÓN' : 'MI DEPARTAMENTO' ?></p>
    <nav>
        <?php $enlaces = ['panel' => '⌂ Resumen', 'solicitudes' => '▣ Solicitudes', 'productos' => '▦ Productos']; ?>
        <?php if ($esAdmin) {
            $enlaces += ['inventario' => '◫ Inventario', 'proveedores' => '♧ Proveedores', 'cotizaciones' => '◌ Cotizaciones', 'presupuestos' => '▤ Presupuestos', 'planificacion' => '↗ Planificación', 'usuarios' => '♙ Usuarios'];
        } ?>
        <?php foreach ($enlaces as $ruta => $etiqueta): ?>
            <?php [$icono, $nombre] = explode(' ', $etiqueta, 2); ?>
            <a href="<?= esc(site_url($ruta), 'attr') ?>" aria-label="<?= esc($nombre, 'attr') ?>" title="<?= esc($nombre, 'attr') ?>" class="<?= uri_string() === $ruta || str_starts_with(uri_string(), $ruta . '/') ? 'is-active' : '' ?>"><?= esc($icono) ?> <span><?= esc($nombre) ?></span></a>
        <?php endforeach; ?>
    </nav>
</aside><main class="content" id="contenido">
    <?php if ($exito = session()->getFlashdata('exito')): ?><div class="alerta alerta--ok" role="status"><?= esc($exito) ?></div><?php endif; ?>
    <?php if ($error = session()->getFlashdata('error')): ?><div class="alerta alerta--error" role="alert"><?= esc($error) ?></div><?php endif; ?>
    <?= $this->renderSection('contenido') ?>
</main></div>
</body></html>
