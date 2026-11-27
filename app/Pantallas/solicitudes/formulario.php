<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<div class="page-head"><div><a class="volver" href="<?= site_url('solicitudes') ?>">← Volver a solicitudes</a><h1>Solicitar materiales</h1><p class="muted">Selecciona entre 1 y 8 productos y explica para qué los necesita tu departamento.</p></div></div>
<section class="card form-card">
<?php foreach ($errores as $error): ?><p class="error-text" role="alert"><?= esc($error) ?></p><?php endforeach; ?>
<form method="post" action="<?= site_url('solicitudes/guardar') ?>" class="formulario"><?= csrf_field() ?>
<div id="solicitud-filas">
<?php foreach ($datos['filas'] as $fila): ?><div class="plan-row"><div class="form-grid">
<label>Producto<select name="producto_id[]" required><option value="">Selecciona un producto</option><?php foreach ($productos as $producto): ?><option value="<?= (int) $producto['id'] ?>" <?= (string) $fila['producto_id'] === (string) $producto['id'] ? 'selected' : '' ?>><?= esc($producto['nombre'] . ' · ' . $producto['unidad']) ?></option><?php endforeach; ?></select></label>
<label>Cantidad solicitada<input name="cantidad[]" type="number" min="1" max="999999" required value="<?= esc((string) $fila['cantidad'], 'attr') ?>"></label>
</div><button class="link-button danger quitar-fila" type="button">Quitar producto</button></div><?php endforeach; ?>
</div><button id="agregar-producto" type="button" class="boton boton--ghost">Añadir producto ＋</button>
<label>Justificación<textarea name="justificacion" required minlength="10" maxlength="1000" rows="4" placeholder="Explica el uso de los materiales y la necesidad de tu departamento."><?= esc($datos['justificacion']) ?></textarea></label>
<div class="form-actions"><a class="boton boton--ghost" href="<?= site_url('solicitudes') ?>">Cancelar</a><button class="boton boton--primario" type="submit">Enviar al administrador →</button></div>
</form></section>
<script>
const filasSolicitud = document.querySelector('#solicitud-filas');
const agregarProducto = document.querySelector('#agregar-producto');
function actualizarFilas() {
    agregarProducto.disabled = filasSolicitud.children.length >= 8;
    filasSolicitud.querySelectorAll('.quitar-fila').forEach(boton => { boton.disabled = filasSolicitud.children.length <= 1; });
}
agregarProducto.addEventListener('click', () => {
    if (filasSolicitud.children.length >= 8) return;
    const fila = filasSolicitud.firstElementChild.cloneNode(true);
    fila.querySelector('select').value = '';
    fila.querySelector('input').value = '1';
    filasSolicitud.append(fila); actualizarFilas();
});
filasSolicitud.addEventListener('click', evento => {
    if (evento.target.matches('.quitar-fila') && filasSolicitud.children.length > 1) {
        evento.target.closest('.plan-row').remove(); actualizarFilas();
    }
});
actualizarFilas();
</script>
<?= $this->endSection() ?>
