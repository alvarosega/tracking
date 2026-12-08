<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GetAvanceClusterCatalogoAction
{
    /**
     * Retorna las fechas límite y por defecto para los filtros de inicio y corte.
     */
    public function execute(): array
    {
        $rFechas = DB::connection('supervisor')->table('fact_ventas')
            ->selectRaw('MIN(fecha_norm) as min_fecha, MAX(fecha_norm) as max_fecha')
            ->first();

        $maxFechaDb = $rFechas?->max_fecha ? Carbon::parse($rFechas->max_fecha) : Carbon::today();
        $minFechaDb = $rFechas?->min_fecha ? Carbon::parse($rFechas->min_fecha) : $maxFechaDb->copy()->subYear()->startOfYear();

        $fechaInicioDefault = $maxFechaDb->copy()->startOfYear();
        $fechaCorteDefault = $maxFechaDb->copy();

        return [
            'min_fecha' => $minFechaDb->format('Y-m-d'),
            'max_fecha' => $maxFechaDb->format('Y-m-d'),
            'fecha_inicio_default' => $fechaInicioDefault->format('Y-m-d'),
            'fecha_corte_default' => $fechaCorteDefault->format('Y-m-d'),
        ];
    }
}
