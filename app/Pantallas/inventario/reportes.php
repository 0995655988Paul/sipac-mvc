<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<?= view('inventario/navegacion', ['seccion' => 'reportes']) ?>
<div class="page-head"><h1>Reporte mensual</h1></div>
<section class="card">
    <form method="get" action="<?= site_url('inventario/reportes') ?>" class="formulario reporte-inventario-filtro">
        <label>Mes<input type="month" name="mes" min="1900-01" max="9999-12" required value="<?= esc($mes, 'attr') ?>"></label>
        <button class="boton boton--primario" type="submit">Ver</button>
    </form>
    <?php if ($error !== ''): ?><p class="alerta alerta--error" role="alert"><?= esc($error) ?></p><?php endif; ?>
    <?php if ($reporte !== null): ?>
        <p class="reporte-total">Total de compras: <strong>$<?= number_format($reporte['total_mes'], 2) ?></strong></p>
        <p class="muted small">Importe comprometido en órdenes de compra no canceladas.</p>
        <h2 class="reporte-materiales">Materiales utilizados · <?= esc($reporte['etiqueta']) ?></h2>
        <div class="table-wrap"><table class="reporte-simple">
            <thead><tr><th scope="col">Material</th><th scope="col">Cantidad</th><th scope="col">Unidad</th></tr></thead>
            <tbody>
            <?php if ($reporte['consumos'] === []): ?><tr><td colspan="3">No hay consumos registrados en este mes.</td></tr><?php endif; ?>
            <?php foreach ($reporte['consumos'] as $consumo): ?>
                <tr><td><?= esc($consumo['nombre']) ?></td><td><?= number_format((int) $consumo['cantidad'], 0) ?></td><td><?= esc($consumo['unidad']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
<?= $this->endSection() ?>
