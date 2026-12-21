<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GetAvanceCoversAction
{
    /**
     * Calcula la matriz dinámica de Acumulado Covers desde fact_ventas:
     * - Nivel 1: códigos distintos encontrados en fact_ventas.escala_producto
     * - Nivel 2: clusters (fact_ventas.cluster_t) donde se facturó cada código
     *
     * @param string|null $fechaInicio
     * @param string|null $fechaCorte
     * @param array<int, string> $canales
     * @param array<int, string> $rutas
     * @return array<string, mixed>
     */
    public function execute(
        ?string $fechaInicio = null,
        ?string $fechaCorte = null,
        array $canales = [],
        array $rutas = []
    ): array {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        // 1. Fechas del rango evaluado desde fact_ventas
        if (!$fechaCorte) {
            $maxFecha = DB::connection('supervisor')->table('fact_ventas')
                ->where(function ($q): void {
                    $q->where('monto_final', '>', 0)
                      ->orWhere('descuento', '>', 0);
                })
                ->where(function ($q): void {
                    $q->whereNull('revertida')->orWhere('revertida', '!=', 'Si');
                })
                ->max('fecha_norm');
            $fechaCorte = $maxFecha ?: date('Y-m-d');
        }

        $carbonCorte = Carbon::parse($fechaCorte);
        if (!$fechaInicio) {
            $fechaInicio = $carbonCorte->copy()->startOfMonth()->format('Y-m-d');
        }

        if ($fechaInicio > $fechaCorte) {
            $temp = $fechaInicio;
            $fechaInicio = $fechaCorte;
            $fechaCorte = $temp;
        }

        $rutasFilterClean = array_values(array_filter(array_map(fn ($r) => strtoupper(trim((string) $r)), $rutas)));
        $canalesFilterClean = array_values(array_filter(array_map(fn ($c) => strtoupper(trim((string) $c)), $canales)));

        if (in_array('__NINGUNA__', $rutasFilterClean, true) || in_array('__NINGUNO__', $canalesFilterClean, true)) {
            return $this->respuestaVacia($fechaInicio, $fechaCorte);
        }

        // 2. Mapa auxiliar de canal por ruta (dim_rutas) solo para filtrar por canal
        $filtrarCanales = !empty($canalesFilterClean) && !in_array('TODOS', $canalesFilterClean, true);
        $dimCanalesPorRuta = [];
        if ($filtrarCanales) {
            $dimRutasRaw = DB::connection('supervisor')->table('dim_rutas')
                ->select([
                    DB::raw("TRIM(UPPER(ruta)) as ruta_clean"),
                    DB::raw("COALESCE(NULLIF(TRIM(UPPER(canal)), ''), 'SC') as canal_clean"),
                ])
                ->get();
            foreach ($dimRutasRaw as $dr) {
                $c = (string) $dr->canal_clean;
                $dimCanalesPorRuta[(string) $dr->ruta_clean] = is_numeric($c) ? 'SC' : $c;
            }
        }

        // 3. Consulta agrupada desde fact_ventas (solo filas con escala_producto no vacío)
        $query = DB::connection('supervisor')->table('fact_ventas')
            ->where('fecha_norm', '>=', $fechaInicio)
            ->where('fecha_norm', '<=', $fechaCorte)
            ->whereNotNull('escala_producto')
            ->where(DB::raw("TRIM(escala_producto)"), '!=', '')
            ->where(function ($q): void {
                $q->where('monto_final', '>', 0)
                  ->orWhere('descuento', '>', 0);
            })
            ->where(function ($q): void {
                $q->whereNull('revertida')->orWhere('revertida', '!=', 'Si');
            });

        if (!empty($rutasFilterClean) && !in_array('TODAS', $rutasFilterClean, true)) {
            $query->whereIn(DB::raw("TRIM(UPPER(ruta))"), $rutasFilterClean);
        }

        $selectCols = [
            DB::raw("TRIM(escala_producto) as codigo"),
            DB::raw("COALESCE(NULLIF(TRIM(cluster_t), ''), 'SIN CLUSTER') as cluster"),
            'cliente_id',
            DB::raw("SUM(COALESCE(cantidad, 0)) as unidades"),
            DB::raw("SUM(COALESCE(monto_final, monto, 0)) as venta_bs"),
            DB::raw("SUM(COALESCE(descuento, 0)) as descuento_bs"),
        ];

        $groupCols = [
            DB::raw("TRIM(escala_producto)"),
            DB::raw("COALESCE(NULLIF(TRIM(cluster_t), ''), 'SIN CLUSTER')"),
            'cliente_id',
        ];

        if ($filtrarCanales) {
            $selectCols[] = DB::raw("COALESCE(NULLIF(TRIM(UPPER(ruta)), ''), 'SIN RUTA') as ruta_clean");
            $selectCols[] = DB::raw("COALESCE(NULLIF(TRIM(UPPER(canal)), ''), 'SC') as canal_venta");
            $groupCols[] = DB::raw("COALESCE(NULLIF(TRIM(UPPER(ruta)), ''), 'SIN RUTA')");
            $groupCols[] = DB::raw("COALESCE(NULLIF(TRIM(UPPER(canal)), ''), 'SC')");
        }

        $filas = $query
            ->select($selectCols)
            ->groupBy($groupCols)
            ->get();

        // 4. Agregación en 2 niveles: Nivel 1 (código escala_producto) -> Nivel 2 (cluster_t)
        $codigosMap = [];
        $globalClientesSet = [];
        $globalClustersSet = [];
        $totalUnidades = 0;
        $totalVenta = 0.0;
        $totalDescuento = 0.0;

        foreach ($filas as $row) {
            if ($filtrarCanales) {
                $rKey = (string) ($row->ruta_clean ?? 'SIN RUTA');
                $canalEval = $dimCanalesPorRuta[$rKey] ?? (string) ($row->canal_venta ?? 'SC');
                if (!in_array(strtoupper($canalEval), $canalesFilterClean, true)) {
                    continue;
                }
            }

            $codigoDisplay = trim((string) ($row->codigo ?? ''));
            if ($codigoDisplay === '') {
                continue;
            }
            $codigoKey = mb_strtoupper($codigoDisplay);

            $clusterDisplay = trim((string) ($row->cluster ?? ''));
            if ($clusterDisplay === '') {
                $clusterDisplay = 'SIN CLUSTER';
            }
            $clusterKey = mb_strtoupper($clusterDisplay);

            $cid = (int) ($row->cliente_id ?? 0);
            $unidades = (int) ($row->unidades ?? 0);
            $venta = (float) ($row->venta_bs ?? 0.0);
            $descuento = (float) ($row->descuento_bs ?? 0.0);

            if (!isset($codigosMap[$codigoKey])) {
                $codigosMap[$codigoKey] = [
                    'codigo' => $codigoDisplay,
                    'clientes_set' => [],
                    'unidades' => 0,
                    'venta_bs' => 0.0,
                    'descuento_bs' => 0.0,
                    'clusters' => [],
                ];
            }

            if (!isset($codigosMap[$codigoKey]['clusters'][$clusterKey])) {
                $codigosMap[$codigoKey]['clusters'][$clusterKey] = [
                    'cluster' => $clusterDisplay,
                    'clientes_set' => [],
                    'unidades' => 0,
                    'venta_bs' => 0.0,
                    'descuento_bs' => 0.0,
                ];
            }

            if ($cid > 0) {
                $globalClientesSet[$cid] = true;
                $codigosMap[$codigoKey]['clientes_set'][$cid] = true;
                $codigosMap[$codigoKey]['clusters'][$clusterKey]['clientes_set'][$cid] = true;
            }

            $globalClustersSet[$clusterKey] = true;

            $codigosMap[$codigoKey]['unidades'] += $unidades;
            $codigosMap[$codigoKey]['venta_bs'] += $venta;
            $codigosMap[$codigoKey]['descuento_bs'] += $descuento;

            $codigosMap[$codigoKey]['clusters'][$clusterKey]['unidades'] += $unidades;
            $codigosMap[$codigoKey]['clusters'][$clusterKey]['venta_bs'] += $venta;
            $codigosMap[$codigoKey]['clusters'][$clusterKey]['descuento_bs'] += $descuento;

            $totalUnidades += $unidades;
            $totalVenta += $venta;
            $totalDescuento += $descuento;
        }

        // 5. Consolidar respuesta ordenada por venta descendente
        $codigosLista = [];
        $baseGlobalShare = $totalVenta > 0 ? $totalVenta : ($totalUnidades > 0 ? (float) $totalUnidades : 0.0);

        foreach ($codigosMap as $cData) {
            $ventaCod = round((float) $cData['venta_bs'], 2);
            $descuentoCod = round((float) $cData['descuento_bs'], 2);
            $unidadesCod = (int) $cData['unidades'];
            $baseCodShare = $ventaCod > 0 ? $ventaCod : ($unidadesCod > 0 ? (float) $unidadesCod : 0.0);

            $clustersLista = [];
            foreach ($cData['clusters'] as $clData) {
                $ventaCl = round((float) $clData['venta_bs'], 2);
                $descuentoCl = round((float) $clData['descuento_bs'], 2);
                $unidadesCl = (int) $clData['unidades'];
                $valorShareCl = $ventaCod > 0 ? $ventaCl : (float) $unidadesCl;

                $clustersLista[] = [
                    'cluster' => $clData['cluster'],
                    'clientes' => count($clData['clientes_set']),
                    'unidades' => $unidadesCl,
                    'venta_bs' => $ventaCl,
                    'descuento_bs' => $descuentoCl,
                    'share_pct' => $baseCodShare > 0 ? round(($valorShareCl / $baseCodShare) * 100, 1) : 0.0,
                ];
            }

            usort($clustersLista, function (array $a, array $b): int {
                $cmp = $b['venta_bs'] <=> $a['venta_bs'];
                if ($cmp !== 0) {
                    return $cmp;
                }
                $cmpU = $b['unidades'] <=> $a['unidades'];
                if ($cmpU !== 0) {
                    return $cmpU;
                }
                return strcmp($a['cluster'], $b['cluster']);
            });

            $valorShareCod = $totalVenta > 0 ? $ventaCod : (float) $unidadesCod;

            $codigosLista[] = [
                'codigo' => $cData['codigo'],
                'clientes' => count($cData['clientes_set']),
                'unidades' => $unidadesCod,
                'venta_bs' => $ventaCod,
                'descuento_bs' => $descuentoCod,
                'share_pct' => $baseGlobalShare > 0 ? round(($valorShareCod / $baseGlobalShare) * 100, 1) : 0.0,
                'clusters_count' => count($clustersLista),
                'clusters' => $clustersLista,
            ];
        }

        usort($codigosLista, function (array $a, array $b): int {
            $cmp = $b['venta_bs'] <=> $a['venta_bs'];
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmpU = $b['unidades'] <=> $a['unidades'];
            if ($cmpU !== 0) {
                return $cmpU;
            }
            return strcmp($a['codigo'], $b['codigo']);
        });

        return [
            'rango' => [
                'fecha_inicio' => $fechaInicio,
                'fecha_corte' => $fechaCorte,
            ],
            'totales' => [
                'codigos_total' => count($codigosLista),
                'clusters_total' => count($globalClustersSet),
                'clientes_total' => count($globalClientesSet),
                'unidades_total' => $totalUnidades,
                'venta_total' => round($totalVenta, 2),
                'descuento_total' => round($totalDescuento, 2),
            ],
            'codigos' => $codigosLista,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function respuestaVacia(string $fechaInicio, string $fechaCorte): array
    {
        return [
            'rango' => [
                'fecha_inicio' => $fechaInicio,
                'fecha_corte' => $fechaCorte,
            ],
            'totales' => [
                'codigos_total' => 0,
                'clusters_total' => 0,
                'clientes_total' => 0,
                'unidades_total' => 0,
                'venta_total' => 0.0,
                'descuento_total' => 0.0,
            ],
            'codigos' => [],
        ];
    }
}
