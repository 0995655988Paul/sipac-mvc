<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<div class="page-head"><div><a class="volver" href="<?= site_url('solicitudes') ?>">← Volver a solicitudes</a><h1>Solicitud #<?= (int) $solicitud['id'] ?></h1><p class="muted"><?= esc($solicitud['departamento']) ?> · <?= esc($solicitud['fecha']) ?></p></div><span class="pill pill--<?= strtolower($solicitud['estado']) ?>"><?= esc($solicitud['estado']) ?></span></div>
<section class="card"><h2>Materiales solicitados</h2><div class="table-wrap"><table><thead><tr><th>Producto</th><th>Unidad</th><th>Cantidad</th></tr></thead><tbody>
<?php foreach ($detalles as $detalle): ?><tr><td><?= esc($detalle['nombre']) ?><small><?= esc($detalle['codigo']) ?></small></td><td><?= esc($detalle['unidad']) ?></td><td><?= (int) $detalle['cantidad'] ?></td></tr><?php endforeach; ?>
</tbody></table></div><h2>Justificación</h2><p class="texto-multilinea"><?= esc($solicitud['justificacion']) ?></p></section>
<?php if ($cotizacion !== null): ?><?= view('solicitudes/cotizacion', ['cotizacion' => $cotizacion]) ?><?php endif; ?>
<?php if ($solicitud['estado'] !== 'PENDIENTE'): ?>
<section class="card"><h2>Respuesta del administrador</h2><p><?= esc($solicitud['administrador']) ?> · <?= esc($solicitud['fecha_resolucion']) ?></p><p class="texto-multilinea"><?= esc($solicitud['observacion'] ?: 'Solicitud aprobada.') ?></p><?php if ($solicitud['estado'] === 'APROBADA'): ?><p class="muted"><?= $cotizacion !== null ? 'La aprobación del plan conserva la cotización y genera las órdenes de los productos que requieren compra. La recepción se registra por separado.' : 'Esta solicitud se aprobó antes de integrar la cotización y el plan de compra.' ?></p><?php endif; ?></section>
<?php elseif (\App\Seguridad\Permisos::esAdministrador()): ?>
<?php if ($cotizacion === null): ?><section class="card"><h2>Revisar proveedores y presupuesto</h2><p class="muted">Prepara una cotización con las cantidades revisadas, las ofertas de proveedores y el presupuesto. Podrás modificar el borrador y revisar su impacto antes de aprobar el plan.</p><div class="form-actions"><a class="boton boton--primario" href="<?= site_url('solicitudes/' . $solicitud['id'] . '/cotizar') ?>">Cotizar y preparar plan →</a></div></section><?php endif; ?>
<?= view('solicitudes/rechazar', ['solicitudId' => (int) $solicitud['id']]) ?>
<?php else: ?><section class="card"><p>Tu solicitud está pendiente de revisión por el administrador.</p></section><?php endif; ?>
<?= $this->endSection() ?>
