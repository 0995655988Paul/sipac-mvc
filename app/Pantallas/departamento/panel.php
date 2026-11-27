<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<div class="page-head"><div><p class="eyebrow">MI DEPARTAMENTO</p><h1><?= esc(session('usuario')) ?></h1><p class="muted">Solicita los materiales que necesitas y consulta la respuesta del administrador.</p></div><a class="boton boton--primario" href="<?= site_url('solicitudes/nueva') ?>">Solicitar materiales ＋</a></div>
<section class="metric-grid metric-grid--three">
<?php foreach (['PENDIENTE' => 'Pendientes', 'APROBADA' => 'Aprobadas', 'RECHAZADA' => 'Rechazadas'] as $estado => $nombre): ?><article class="metric"><span><?= esc($nombre) ?></span><strong><?= (int) ($conteos[$estado] ?? 0) ?></strong><small>Solicitudes de tu departamento</small></article><?php endforeach; ?>
</section>
<section class="card"><h2>Cómo solicitar</h2><ol><li>Consulta el catálogo de productos.</li><li>Selecciona materiales, cantidades y explica la necesidad.</li><li>Envía la solicitud y revisa si el administrador la aprueba o la rechaza.</li></ol><a class="text-link" href="<?= site_url('solicitudes') ?>">Ver mis solicitudes →</a></section>
<?= $this->endSection() ?>
