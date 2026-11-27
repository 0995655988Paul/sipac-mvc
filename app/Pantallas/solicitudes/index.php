<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<div class="page-head"><div><p class="eyebrow">NECESIDADES DE LOS DEPARTAMENTOS</p><h1>Solicitudes de materiales</h1><p class="muted"><?= \App\Seguridad\Permisos::esAdministrador() ? 'Revisa las solicitudes de los departamentos y registra tu decisión.' : 'Aquí aparecen únicamente las solicitudes de tu departamento.' ?></p></div><a class="boton boton--primario" href="<?= site_url('solicitudes/nueva') ?>">Nueva solicitud ＋</a></div>
<section class="card"><div class="table-wrap"><table><thead><tr><th>Solicitud</th><th>Departamento</th><th>Fecha</th><th>Estado</th><th></th></tr></thead><tbody>
<?php if ($solicitudes === []): ?><tr><td colspan="5">Todavía no hay solicitudes.</td></tr><?php endif; ?>
<?php foreach ($solicitudes as $solicitud): ?><tr><td>#<?= (int) $solicitud['id'] ?></td><td><?= esc($solicitud['departamento']) ?></td><td><?= esc($solicitud['fecha']) ?></td><td><span class="pill pill--<?= strtolower($solicitud['estado']) ?>"><?= esc($solicitud['estado']) ?></span></td><td><a class="text-link" href="<?= site_url('solicitudes/' . $solicitud['id']) ?>">Revisar →</a></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<?= $this->endSection() ?>
