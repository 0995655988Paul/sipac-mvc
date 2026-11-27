<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<div class="page-head"><div><a class="volver" href="<?= site_url('solicitudes') ?>">← Volver a solicitudes</a><h1>Solicitud #<?= (int) $solicitud['id'] ?></h1><p class="muted"><?= esc($solicitud['departamento']) ?> · <?= esc($solicitud['fecha']) ?></p></div><span class="pill pill--<?= strtolower($solicitud['estado']) ?>"><?= esc($solicitud['estado']) ?></span></div>
<section class="card"><h2>Materiales solicitados</h2><div class="table-wrap"><table><thead><tr><th>Producto</th><th>Unidad</th><th>Cantidad</th></tr></thead><tbody>
<?php foreach ($detalles as $detalle): ?><tr><td><?= esc($detalle['nombre']) ?><small><?= esc($detalle['codigo']) ?></small></td><td><?= esc($detalle['unidad']) ?></td><td><?= (int) $detalle['cantidad'] ?></td></tr><?php endforeach; ?>
</tbody></table></div><h2>Justificación</h2><p class="texto-multilinea"><?= esc($solicitud['justificacion']) ?></p></section>
<?php if ($solicitud['estado'] !== 'PENDIENTE'): ?>
<section class="card"><h2>Respuesta del administrador</h2><p><?= esc($solicitud['administrador']) ?> · <?= esc($solicitud['fecha_resolucion']) ?></p><p class="texto-multilinea"><?= esc($solicitud['observacion'] ?: 'Solicitud aprobada.') ?></p><?php if ($solicitud['estado'] === 'APROBADA'): ?><p class="muted">La aprobación autoriza la solicitud. La compra y la recepción de materiales se gestionan por separado.</p><?php endif; ?></section>
<?php elseif (\App\Seguridad\Permisos::esAdministrador()): ?>
<section class="card form-card"><h2>Resolver solicitud</h2><form method="post" action="<?= site_url('solicitudes/' . $solicitud['id'] . '/resolver') ?>" class="formulario"><?= csrf_field() ?>
<label>Decisión<select name="estado" required><option value="">Selecciona una decisión</option><option value="APROBADA">Aprobar solicitud</option><option value="RECHAZADA">Rechazar solicitud</option></select></label>
<label>Observación<textarea name="observacion" maxlength="1000" rows="4" placeholder="Si rechazas la solicitud, explica el motivo con al menos 10 caracteres."></textarea></label>
<button class="boton boton--primario" type="submit">Guardar decisión →</button></form></section>
<?php else: ?><section class="card"><p>Tu solicitud está pendiente de revisión por el administrador.</p></section><?php endif; ?>
<?= $this->endSection() ?>
