<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<div class="page-head"><div><a class="volver" href="<?= site_url('usuarios') ?>">← Volver a usuarios</a><h1>Actividad de <?= esc($cuenta['nombre']) ?></h1><p class="muted">Últimas 100 acciones registradas desde la incorporación de esta función.</p></div></div>
<section class="card"><div class="table-wrap"><table><thead><tr><th>Fecha</th><th>Acción</th><th>Referencia</th></tr></thead><tbody>
<?php if ($actividad === []): ?><tr><td colspan="3">Esta cuenta todavía no tiene actividad registrada.</td></tr><?php endif; ?>
<?php foreach ($actividad as $evento): ?><tr><td><?= esc($evento['fecha']) ?></td><td><?= esc($evento['accion']) ?></td><td><?= esc($evento['detalle']) ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<?= $this->endSection() ?>
