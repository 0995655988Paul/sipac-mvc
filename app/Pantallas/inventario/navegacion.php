<nav class="inventario-pestanas" aria-label="Secciones de inventario">
    <a href="<?= site_url('inventario') ?>" <?= $seccion === 'movimientos' ? 'aria-current="page"' : '' ?>>Movimientos y existencias</a>
    <a href="<?= site_url('inventario/reportes') ?>" <?= $seccion === 'reportes' ? 'aria-current="page"' : '' ?>>Reportes mensuales</a>
</nav>
