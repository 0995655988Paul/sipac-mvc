<?= $this->extend('layout') ?><?= $this->section('contenido') ?>
<div class="page-head"><div><a class="volver" href="<?= site_url('solicitudes/' . $solicitud['id']) ?>">← Volver a la solicitud</a><p class="eyebrow">SOLICITUD #<?= (int) $solicitud['id'] ?> · <?= esc($solicitud['departamento']) ?></p><h1>Cotizar y preparar la compra</h1><p class="muted">Compara proveedores, ajusta las cantidades y selecciona el presupuesto. Después revisarás el mismo informe de Planificación antes de aprobar.</p></div></div>
<?php foreach ($errores as $error): ?><div class="alerta alerta--error" role="alert"><?= esc($error) ?></div><?php endforeach; ?>
<form method="post" action="<?= site_url('solicitudes/' . $solicitud['id'] . '/plan') ?>" class="formulario" id="cotizar-solicitud"><?= csrf_field() ?>
<section class="card"><h2>Presupuesto de la compra</h2><label>Periodo presupuestario<select name="presupuesto_id" required><option value="">Selecciona un presupuesto</option><?php foreach ($presupuestos as $presupuesto): ?><option value="<?= (int) $presupuesto['id'] ?>" <?= is_scalar($datos['presupuesto_id']) && (string) $datos['presupuesto_id'] === (string) $presupuesto['id'] ? 'selected' : '' ?>><?= esc($presupuesto['periodo']) ?> · autorizado $<?= number_format((float) $presupuesto['monto_autorizado'], 2) ?></option><?php endforeach; ?></select></label><?php if ($presupuestos === []): ?><p class="notice">Registra un <a href="<?= site_url('presupuestos/nuevo') ?>">presupuesto</a> para continuar.</p><?php endif; ?><p class="notice">Se aplica la fórmula de Planificación: compra = máximo de cero y (demanda revisada + reserva de seguridad − existencias). Las cantidades originales del departamento se conservan. Esta demanda es conocida y no necesita un pronóstico de consumo.</p></section>
<?php foreach ($detalles as $detalle):
    $id = (int) $detalle['id']; $stock = (int) ($saldos[$detalle['producto_id']] ?? 0);
    $valor = $datos['cantidades'][$id] ?? $detalle['cantidad']; $cantidad = is_scalar($valor) ? (int) $valor : 0;
    $necesidad = max(0, $cantidad + (int) $detalle['stock_seguridad'] - $stock);
    $valor = $datos['selecciones'][$id] ?? ''; $seleccion = is_scalar($valor) ? (string) $valor : '';
?>
<section class="card cotizar-producto" data-stock="<?= $stock ?>" data-seguridad="<?= (int) $detalle['stock_seguridad'] ?>">
    <div class="card__head"><div><h2><?= esc($detalle['nombre']) ?></h2><p class="muted"><?= esc($detalle['codigo']) ?> · <?= esc($detalle['unidad']) ?></p></div><span class="pill pill--muted">Original: <?= (int) $detalle['cantidad'] ?></span></div>
    <div class="form-grid"><label>Demanda revisada<input name="cantidades[<?= $id ?>]" type="number" min="1" max="999999" required value="<?= $cantidad ?>" data-demanda></label><div class="formula"><span>Existencias: <?= $stock ?> · Reserva: <?= (int) $detalle['stock_seguridad'] ?></span><strong>Unidades a comprar: <output data-necesidad><?= $necesidad ?></output></strong></div></div>
    <?php if (! $detalle['producto_activo']): ?><p class="alerta alerta--error">Este producto está inactivo. Actívalo para preparar su compra.</p><?php endif; ?>
    <h3>Comparación de proveedores</h3><p class="muted small">Ofertas vigentes de proveedores activos, ordenadas por precio más costo adicional. Elige una oferta por producto cuando sea necesario comprar.</p>
    <p class="analisis-ayuda-tabla">Desliza la tabla para comparar precios, disponibilidad y plazos.</p>
    <div class="table-wrap"><table class="tabla-proveedores"><thead><tr><th>Elegir</th><th>Proveedor</th><th>Precio unitario</th><th>Adicional unitario</th><th>Disponible</th><th>Entrega / vigencia</th><th>Total de la compra</th></tr></thead><tbody>
    <?php foreach ($opciones[$detalle['producto_id']] ?? [] as $oferta):
        $unitario = (int) round(((float) $oferta['precio_unitario'] + (float) $oferta['costo_adicional_unitario']) * 100);
    ?><tr data-oferta data-disponible="<?= (int) $oferta['cantidad_disponible'] ?>" data-unitario="<?= $unitario ?>">
        <td><input type="radio" name="selecciones[<?= $id ?>]" value="<?= (int) $oferta['id'] ?>" aria-label="<?= esc('Elegir ' . $oferta['razon_social'] . ', oferta ' . $oferta['id'], 'attr') ?>" <?= $seleccion === (string) $oferta['id'] ? 'checked' : '' ?>></td>
        <td><strong><?= esc($oferta['razon_social']) ?></strong><small>RUC <?= esc($oferta['identificacion_fiscal']) ?> · oferta #<?= (int) $oferta['id'] ?></small><?php if ($oferta['origen'] === 'EJEMPLO'): ?><small>Oferta de ejemplo · datos simulados</small><?php endif; ?><small class="error-text" data-insuficiente <?= (int) $oferta['cantidad_disponible'] >= $necesidad ? 'hidden' : '' ?>>Disponibilidad insuficiente</small></td>
        <td>$<?= number_format((float) $oferta['precio_unitario'], 2) ?></td><td>$<?= number_format((float) $oferta['costo_adicional_unitario'], 2) ?></td><td><?= (int) $oferta['cantidad_disponible'] ?></td><td><?= (int) $oferta['plazo_dias'] ?> días<small>Hasta <?= esc($oferta['valida_hasta']) ?></small></td><td data-total-oferta>$<?= number_format($necesidad * $unitario / 100, 2) ?></td>
    </tr><?php endforeach; ?>
    <?php if (empty($opciones[$detalle['producto_id']])): ?><tr><td colspan="7">No hay ofertas vigentes para este producto. Registra una cotización para poder comprarlo.</td></tr><?php endif; ?>
    </tbody></table></div>
    <a class="text-link" href="<?= esc(site_url('cotizaciones/nueva') . '?solicitud_id=' . $solicitud['id'] . '&producto_id=' . $detalle['producto_id'], 'attr') ?>">Registrar otra oferta para este producto →</a>
    <p class="muted" data-cubierto <?= $necesidad > 0 ? 'hidden' : '' ?>>Las existencias cubren la demanda y la reserva. Este producto no genera compra.</p>
</section>
<?php endforeach; ?>
<section class="card"><div class="card__head"><div><h2>Resumen de la cotización</h2><p class="muted" id="resumen-cotizacion" aria-live="polite">Selecciona las ofertas para calcular el total. El servidor comprobará las cantidades y los precios.</p></div><strong id="total-cotizacion"></strong></div><p class="muted">Guardar conserva un borrador editable. La solicitud sigue pendiente hasta aprobar el plan; el presupuesto se compromete al emitir las órdenes.</p><div class="form-actions"><a class="boton boton--ghost" href="<?= site_url('solicitudes/' . $solicitud['id']) ?>">Cancelar</a><button type="submit" class="boton boton--primario">Guardar y revisar plan →</button></div></section>
</form>
<script src="<?= esc(base_url('js/cotizar-solicitud.js?v=1'), 'attr') ?>" defer></script>
<?= $this->endSection() ?>
