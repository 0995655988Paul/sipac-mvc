<?php

namespace App\Calculos;

use InvalidArgumentException;

/** Reglas del informe; los saldos se calculan en centavos para comparar límites exactos. */
final class AnalisisPresupuestarioService
{
    public const VERSION = 'presupuesto-historico-v1';

    public static function evaluar(float $autorizado, float $anterior, float $compra, array $historial,
        float $umbralUso = 80.0, float $umbralVariacion = 20.0): array
    {
        foreach ([$autorizado, $anterior, $compra, $umbralUso, $umbralVariacion] as $numero) {
            if (! is_finite($numero) || $numero < 0) {
                throw new InvalidArgumentException('Los importes y umbrales deben ser finitos y no negativos.');
            }
        }
        if ($umbralUso > 100) {
            throw new InvalidArgumentException('El umbral de uso debe estar entre 0 y 100.');
        }
        $presupuesto = self::centavos($autorizado);
        $previo = self::centavos($anterior);
        $nuevo = self::centavos($compra);
        $acumulado = $previo + $nuevo;
        $saldo = $presupuesto - $acumulado;
        $uso = $presupuesto > 0 ? $acumulado / $presupuesto * 100 : null;
        $importes = [];
        foreach ($historial as $fila) {
            if (($fila['importe'] ?? null) !== null) {
                $importe = (float) $fila['importe'];
                if (! is_finite($importe) || $importe < 0) {
                    throw new InvalidArgumentException('El historial no admite importes negativos.');
                }
                $importes[] = self::centavos($importe);
            }
        }
        $promedio = $importes === [] ? null : array_sum($importes) / count($importes);
        $diferencia = $promedio === null ? null : $acumulado - $promedio;
        $variacion = $promedio !== null && $promedio > 0 ? $diferencia / $promedio * 100 : null;
        $motivos = [];
        $estado = 'MARGEN';
        $titulo = 'Hay margen disponible';

        if ($presupuesto === 0) {
            $estado = 'SIN_PRESUPUESTO';
            $titulo = 'No hay presupuesto autorizado';
            $motivos[] = 'Se necesita un presupuesto positivo para autorizar nuevas compras.';
        } elseif ($saldo < 0) {
            $estado = 'EXCEDIDO';
            $titulo = 'La compra supera el presupuesto';
            $motivos[] = 'El acumulado excede el presupuesto en $' . number_format(-$saldo / 100, 2) . '. No se puede aprobar.';
        } elseif ($saldo === 0) {
            $estado = 'AGOTADO';
            $titulo = 'Presupuesto agotado';
            $motivos[] = 'El acumulado utiliza todo el presupuesto. No queda saldo para nuevas compras.';
        } elseif ($uso >= $umbralUso) {
            $estado = 'REVISAR';
            $titulo = 'Revisar próximas compras';
            $motivos[] = 'Se utiliza el ' . number_format($uso, 1) . '% del presupuesto; alcanza el umbral de revisión del ' . number_format($umbralUso, 1) . '%.';
        }
        if ($variacion !== null && $variacion > $umbralVariacion) {
            if ($estado === 'MARGEN') {
                $estado = 'REVISAR';
                $titulo = 'Revisar próximas compras';
            }
            $motivos[] = 'El acumulado supera en ' . number_format($variacion, 1) . '% el promedio histórico comparable. Revisa la necesidad de las próximas compras.';
        }
        if ($saldo > 0 && $presupuesto > 0) {
            $motivos[] = 'Queda un saldo de $' . number_format($saldo / 100, 2) . '. El margen presupuestario no sustituye la revisión de la necesidad y las ofertas.';
        }
        if ($promedio === null) {
            $motivos[] = 'No hay periodos históricos comparables. La recomendación utiliza el presupuesto disponible.';
        } elseif ($promedio === 0.0 || $promedio === 0) {
            $motivos[] = 'El promedio histórico es cero; se muestra la diferencia en dólares sin calcular un porcentaje.';
        }

        return [
            'version' => self::VERSION,
            'autorizado' => $presupuesto / 100,
            'comprometido_anterior' => $previo / 100,
            'importe_plan' => $nuevo / 100,
            'comprometido_resultante' => $acumulado / 100,
            'saldo' => $saldo / 100,
            'porcentaje_utilizado' => $uso === null ? null : round($uso, 2),
            'promedio_historico' => $promedio === null ? null : round($promedio / 100, 2),
            'diferencia_historica' => $diferencia === null ? null : round($diferencia / 100, 2),
            'variacion_historica_pct' => $variacion === null ? null : round($variacion, 2),
            'periodos_comparados' => count($importes),
            'historial' => $historial,
            'umbral_uso_pct' => $umbralUso,
            'umbral_variacion_pct' => $umbralVariacion,
            'estado' => $estado,
            'titulo' => $titulo,
            'motivos' => $motivos,
            'puede_aprobar' => $presupuesto > 0 && $saldo >= 0,
        ];
    }

    private static function centavos(float $importe): int
    {
        if ($importe > 9999999999.99) {
            throw new InvalidArgumentException('El importe supera el límite monetario de SIPAC.');
        }
        return (int) round($importe * 100);
    }
}
