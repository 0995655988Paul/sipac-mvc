<nav class="inventario-pestanas" aria-label="Secciones de inventario">
    <a href="<?= site_url('inventario') ?>" <?= $seccion === 'movimientos' ? 'aria-current="page"' : '' ?>>Inventario</a>
    <a href="<?= site_url('inventario/reportes') ?>" <?= $seccion === 'reportes' ? 'aria-current="page"' : '' ?>>Reporte mensual</a>
</nav>
