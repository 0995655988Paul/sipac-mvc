<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<div class="page-head"><div><p class="eyebrow">ADMINISTRACIÓN DE ACCESO</p><h1>Usuarios y departamentos</h1><p class="muted">Crea las cuentas de los departamentos, administra sus permisos y consulta su actividad.</p></div><a class="boton boton--primario" href="<?= site_url('usuarios/nuevo') ?>">Crear cuenta ＋</a></div>
<section class="card"><div class="table-wrap"><table>
<thead><tr><th>Departamento o cuenta</th><th>Correo</th><th>Perfil</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($usuarios as $cuenta): ?><tr><td><strong><?= esc($cuenta['nombre']) ?></strong></td><td><?= esc($cuenta['correo']) ?></td><td><?= $cuenta['rol'] === 'ADMIN' ? 'Administrador' : 'Departamento' ?></td><td><?= $cuenta['activo'] ? 'Activo' : 'Inactivo' ?></td><td><a class="text-link" href="<?= site_url('usuarios/' . $cuenta['id'] . '/editar') ?>">Editar</a> · <a class="text-link" href="<?= site_url('usuarios/' . $cuenta['id'] . '/actividad') ?>">Actividad</a></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<?= $this->endSection() ?>
