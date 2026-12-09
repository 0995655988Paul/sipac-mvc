<?php
$tono = match ($analisis['estado']) {
    'MARGEN' => 'ok', 'REVISAR' => 'warn', default => 'cancelada',
};
$esProyeccion = $analisis['tipo'] === 'PROYECCION';
$esGuardado = $analisis['tipo'] === 'APROBACION';
?>
<section class="card analisis-presupuesto" aria-labelledby="titulo-analisis">
    <div class="card__head">
        <div><p class="eyebrow">CONTROL DEL PRESUPUESTO</p><h2 id="titulo-analisis">Impacto de la compra</h2>
            <p class="muted"><?= $esProyeccion ? 'Proyección antes de aprobar: cómo quedaría el presupuesto con este plan.' : ($esGuardado ? 'Resultado guardado al aprobar el plan.' : 'Resumen actual del periodo para un plan aprobado anteriormente.') ?></p>
        </div>
        <div class="analisis-etiquetas"><span class="pill pill--<?= esc($tono, 'attr') ?>"><?= esc($analisis['titulo']) ?></span>
            <?php if ($analisis['origen_historial'] === 'SIMULADO'): ?><span class="pill pill--muted">Historial simulado</span><?php endif; ?>
        </div>
    </div>
    <?php if ($esGuardado): ?>
        <p class="notice">Análisis registrado el <?= esc($analisis['fecha_analisis']) ?>. Conserva los datos de esa aprobación; otras compras posteriores pueden cambiar el saldo actual del periodo.</p>
    <?php elseif (! $esProyeccion): ?>
        <p class="notice">Este plan se aprobó antes de incorporar el análisis histórico. Se muestra el saldo actual, incluyendo sus órdenes vigentes una sola vez.</p>
    <?php endif; ?>
    <div class="table-wrap"><table class="tabla-impacto">
        <caption>Presupuesto <?= esc($analisis['periodo']) ?> · <?= $esProyeccion ? 'Proyección' : ($esGuardado ? 'Al aprobar' : 'Consulta actual') ?></caption>
        <thead><tr><th scope="col">Concepto</th><th scope="col">Importe</th></tr></thead>
        <tbody>
        <tr><th scope="row">Presupuesto autorizado</th><td>$<?= number_format($analisis['autorizado'], 2) ?></td></tr>
        <tr><th scope="row"><?= $analisis['tipo'] === 'ACTUAL' ? 'Compromisos de otros planes' : 'Comprometido antes de este plan' ?></th><td>$<?= number_format($analisis['comprometido_anterior'], 2) ?></td></tr>
        <tr><th scope="row"><?= $esProyeccion ? 'Importe de la nueva compra' : 'Compromiso de este plan' ?></th><td>$<?= number_format($analisis['importe_plan'], 2) ?></td></tr>
        <tr><th scope="row"><?= $esProyeccion ? 'Acumulado si se aprueba' : 'Acumulado del periodo' ?></th><td><strong>$<?= number_format($analisis['comprometido_resultante'], 2) ?></strong></td></tr>
        <tr><th scope="row"><?= $esProyeccion ? 'Saldo que quedaría' : 'Saldo restante' ?></th><td><strong class="<?= $analisis['saldo'] < 0 ? 'error-text' : 'positive' ?>">$<?= number_format($analisis['saldo'], 2) ?></strong></td></tr>
        <tr><th scope="row">Presupuesto utilizado</th><td><?= $analisis['porcentaje_utilizado'] === null ? 'Sin presupuesto autorizado' : number_format($analisis['porcentaje_utilizado'], 1) . '%' ?></td></tr>
        </tbody>
    </table></div>
    <div class="recomendacion recomendacion--<?= esc($tono, 'attr') ?>">
        <h3><?= esc($analisis['titulo']) ?></h3>
        <ul><?php foreach ($analisis['motivos'] as $motivo): ?><li><?= esc($motivo) ?></li><?php endforeach; ?></ul>
        <p>Los importes representan presupuesto comprometido en órdenes de compra; no son un registro de pagos realizados.</p>
    </div>
    <h3>Comparación con periodos anteriores</h3>
    <?php if ($analisis['origen_historial'] === 'SIMULADO'): ?>
        <p class="notice"><strong>Comparación de demostración · datos simulados.</strong> No hay órdenes históricas para estos periodos. Se utilizan referencias académicas separadas; no afectan el presupuesto disponible.</p>
    <?php else: ?>
        <p class="muted">Se utilizan las órdenes no canceladas registradas en SIPAC. Los meses sin presupuesto registrado se muestran sin datos y no participan en el promedio.</p>
    <?php endif; ?>
    <p class="muted"><?php if ($analisis['alcance'] === 'MISMO_DIA'): ?>Se compara hasta el día <?= (int) $analisis['dia_corte'] ?> de cada mes; si el mes es más corto, se utiliza su último día.<?php else: ?>Para presupuestos de meses cerrados o futuros se comparan meses completos.<?php endif; ?> Los compromisos anticipados se asignan al periodo de su presupuesto.</p>
    <p class="analisis-ayuda-tabla">Desliza la tabla para consultar todas las columnas.</p>
    <div class="table-wrap"><table>
        <caption>Referencias: <?= (int) $analisis['periodos_comparados'] ?> <?= $analisis['periodos_comparados'] === 1 ? 'periodo' : 'periodos' ?></caption>
        <thead><tr><th scope="col">Periodo</th><th scope="col">Hasta</th><th scope="col">Comprometido</th><th scope="col">Fuente</th></tr></thead>
        <tbody><?php foreach ($analisis['historial'] as $fila): ?>
            <tr><td><?= esc($fila['periodo']) ?></td><td><?= esc($fila['hasta']) ?></td><td><?= $fila['importe'] === null ? 'Sin datos' : '$' . number_format($fila['importe'], 2) ?></td><td><?= match ($fila['origen']) { 'REGISTRADO' => 'Órdenes registradas', 'SIMULADO' => 'Ejemplo simulado', default => 'Sin registros' } ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php if ($analisis['promedio_historico'] !== null): ?>
        <div class="formula">
            <strong>Promedio comparable: $<?= number_format($analisis['promedio_historico'], 2) ?></strong>
            <span>Diferencia del acumulado: $<?= number_format($analisis['diferencia_historica'], 2) ?><?= $analisis['variacion_historica_pct'] === null ? ' · Porcentaje no calculable: promedio cero.' : ' · Variación: ' . number_format($analisis['variacion_historica_pct'], 1) . '%' ?></span>
            <span>La alerta histórica orienta la revisión. Un aumento puede justificarse por una mayor necesidad y no impide aprobar si hay presupuesto.</span>
        </div>
    <?php endif; ?>
    <p class="analisis-reglas">Umbrales de revisión: uso del presupuesto ≥ <?= number_format($analisis['umbral_uso_pct'], 1) ?>% o aumento sobre el promedio &gt; <?= number_format($analisis['umbral_variacion_pct'], 1) ?>%. El presupuesto disponible se vuelve a comprobar al aprobar.</p>
</section>
