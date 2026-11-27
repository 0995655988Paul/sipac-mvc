<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<div class="page-head"><div><a class="volver" href="<?= site_url('usuarios') ?>">← Volver a usuarios</a><h1><?= esc($titulo) ?></h1><p class="muted">Cada cuenta de departamento podrá enviar solicitudes y consultar sus respuestas.</p></div></div>
<section class="card form-card">
<?php foreach ($errores as $error): ?><p class="error-text" role="alert"><?= esc($error) ?></p><?php endforeach; ?>
<form method="post" action="<?= site_url(isset($datos['id']) ? 'usuarios/' . $datos['id'] . '/actualizar' : 'usuarios/guardar') ?>" class="formulario">
<?= csrf_field() ?>
<label>Nombre del departamento o cuenta<input name="nombre" required minlength="3" maxlength="120" value="<?= esc($datos['nombre'], 'attr') ?>" placeholder="Ej. Secretaría"></label>
<label>Correo de acceso<input name="correo" type="email" required maxlength="254" value="<?= esc($datos['correo'], 'attr') ?>" autocomplete="off"></label>
<label>Perfil<select name="rol" required><option value="USUARIO" <?= $datos['rol'] === 'USUARIO' ? 'selected' : '' ?>>Departamento: consultar y solicitar materiales</option><option value="ADMIN" <?= $datos['rol'] === 'ADMIN' ? 'selected' : '' ?>>Administrador: gestionar y aprobar</option></select></label>
<label>Estado<select name="activo"><option value="1" <?= $datos['activo'] ? 'selected' : '' ?>>Activo</option><option value="0" <?= ! $datos['activo'] ? 'selected' : '' ?>>Inactivo: bloquear el acceso</option></select></label>
<label><?= isset($datos['id']) ? 'Nueva contraseña (opcional)' : 'Contraseña inicial' ?><input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" <?= isset($datos['id']) ? '' : 'required' ?>><small>De 12 a 72 caracteres: mayúscula, minúscula, número y símbolo. <?= isset($datos['id']) ? 'Déjala vacía para conservar la actual.' : '' ?></small></label>
<label>Confirmar contraseña<input name="confirmar_password" type="password" autocomplete="new-password" maxlength="72" <?= isset($datos['id']) ? '' : 'required' ?>></label>
<div class="form-actions"><a class="boton boton--ghost" href="<?= site_url('usuarios') ?>">Cancelar</a><button class="boton boton--primario" type="submit">Guardar cuenta →</button></div>
</form></section>
<?= $this->endSection() ?>
