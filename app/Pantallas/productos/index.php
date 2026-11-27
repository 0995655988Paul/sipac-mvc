<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<?php $esAdmin = \App\Seguridad\Permisos::esAdministrador(); ?>
<div class="page-head"><div><p class="eyebrow">CATÁLOGO DE MATERIALES</p><h1>Productos</h1><p class="muted"><?= $esAdmin ? 'Define los recursos de oficina, su reserva de seguridad y prioridad.' : 'Consulta los materiales disponibles para preparar tu solicitud.' ?></p></div>
<?php if ($esAdmin): ?><a class="boton boton--primario" href="<?= site_url('productos/nuevo') ?>">Nuevo producto ＋</a><?php else: ?><a class="boton boton--primario" href="<?= site_url('solicitudes/nueva') ?>">Solicitar materiales ＋</a><?php endif; ?></div>
<section class="card"><div class="table-wrap"><table><thead><tr><th>Código</th><th>Producto</th><th>Unidad</th><th>Reserva</th><th>Saldo</th><th>Prioridad</th><?php if ($esAdmin): ?><th>Acciones</th><?php endif; ?></tr></thead><tbody>
<?php if ($productos === []): ?><tr><td colspan="<?= $esAdmin ? 7 : 6 ?>">No hay productos registrados.</td></tr><?php endif; ?>
<?php foreach ($productos as $producto): ?><tr>
<td><?= esc($producto['codigo']) ?></td><td><strong><?= esc($producto['nombre']) ?></strong></td><td><?= esc($producto['unidad']) ?></td><td><?= (int) $producto['stock_seguridad'] ?></td><td><?= (int) ($saldos[$producto['id']] ?? 0) ?></td><td><?= [1 => 'Baja', 2 => 'Media', 3 => 'Alta'][(int) $producto['prioridad']] ?? '—' ?></td>
<?php if ($esAdmin): ?><td><a class="text-link" href="<?= site_url('productos/' . $producto['id'] . '/editar') ?>">Editar</a><form class="inline-form" method="post" action="<?= site_url('productos/' . $producto['id'] . '/eliminar') ?>"><?= csrf_field() ?><button class="link-button danger" type="submit">Desactivar</button></form></td><?php endif; ?>
</tr><?php endforeach; ?>
</tbody></table></div></section>
<?= $this->endSection() ?>
