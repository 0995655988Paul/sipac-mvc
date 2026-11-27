<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<section class="card"><h1>Acceso restringido</h1><p>Esta acción requiere una cuenta administradora. Desde tu departamento puedes consultar productos y enviar solicitudes de materiales.</p><a class="boton boton--primario" href="<?= site_url('solicitudes') ?>">Ver mis solicitudes</a></section>
<?= $this->endSection() ?>
