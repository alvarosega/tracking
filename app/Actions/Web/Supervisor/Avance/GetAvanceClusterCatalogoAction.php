<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GetAvanceClusterCatalogoAction
{
    private const ORDEN_ESTANDAR_CLUSTERS = [
        'TDB', 'MZO', 'MAY', 'MICROMERCADO', 'FARMACIAS', 'OTROS', 'PROVINCIA',
    ];

    /**
     * Retorna las fechas límite, lista de clusters y jerarquías (1, 2 y 3) para los filtros de Cluster vs LY.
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
        $fechaDesdeCatalogo = $maxFechaDb->copy()->subYear()->startOfYear()->format('Y-m-d');

        $cacheKey = 'avance_cluster_catalogo_v2_' . $maxFechaDb->format('Y-m-d');
        $listas = Cache::remember($cacheKey, 600, function () use ($fechaDesdeCatalogo): array {
            $clustersRaw = DB::connection('supervisor')->table('fact_ventas')
                ->where('fecha_norm', '>=', $fechaDesdeCatalogo)
                ->where('monto_final', '>', 0)
                ->selectRaw("DISTINCT COALESCE(NULLIF(TRIM(cluster_t), ''), 'SIN CLUSTER') as cluster")
                ->pluck('cluster')
                ->toArray();

            $clusters = [];
            foreach (self::ORDEN_ESTANDAR_CLUSTERS as $c) {
                if (in_array($c, $clustersRaw, true)) {
                    $clusters[] = $c;
                }
            }
            sort($clustersRaw);
            foreach ($clustersRaw as $c) {
                if (!in_array($c, $clusters, true)) {
                    $clusters[] = $c;
                }
            }

            $jerarquiasRaw = DB::connection('supervisor')->table('fact_ventas')
                ->where('fecha_norm', '>=', $fechaDesdeCatalogo)
                ->where('monto_final', '>', 0)
                ->selectRaw("
                    DISTINCT
                    COALESCE(NULLIF(TRIM(jerarquia1), ''), '') as j1,
                    COALESCE(NULLIF(TRIM(jerarquia2), ''), '') as j2,
                    COALESCE(NULLIF(TRIM(jerarquia3), ''), '') as j3
                ")
                ->get();

            $jerarquias = [];
            foreach ($jerarquiasRaw as $row) {
                $j1 = trim((string) ($row->j1 ?? ''));
                $j2 = trim((string) ($row->j2 ?? ''));
                $j3 = trim((string) ($row->j3 ?? ''));
                if ($j1 === '' && $j2 === '' && $j3 === '') {
                    continue;
                }
                $jerarquias[] = [
                    'j1' => $j1,
                    'j2' => $j2,
                    'j3' => $j3,
                ];
            }

            usort($jerarquias, static fn (array $a, array $b): int =>
                strcmp($a['j1'], $b['j1']) ?: strcmp($a['j2'], $b['j2']) ?: strcmp($a['j3'], $b['j3'])
            );

            return [
                'clusters' => $clusters,
                'jerarquias' => $jerarquias,
            ];
        });

        return [
            'min_fecha' => $minFechaDb->format('Y-m-d'),
            'max_fecha' => $maxFechaDb->format('Y-m-d'),
            'fecha_inicio_default' => $fechaInicioDefault->format('Y-m-d'),
            'fecha_corte_default' => $fechaCorteDefault->format('Y-m-d'),
            'clusters' => $listas['clusters'],
            'jerarquias' => $listas['jerarquias'],
        ];
    }
}
