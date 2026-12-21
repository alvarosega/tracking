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
     * - Nivel 3: rutas (fact_ventas.ruta) dentro de cada cluster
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
                ->select(['ruta', 'canal'])
                ->get();
            foreach ($dimRutasRaw as $dr) {
                $rKey = strtoupper(trim((string) ($dr->ruta ?? '')));
                $c = strtoupper(trim((string) ($dr->canal ?? '')));
                if ($rKey !== '') {
                    $dimCanalesPorRuta[$rKey] = ($c !== '' && !is_numeric($c)) ? $c : 'SC';
                }
            }
        }

        // 3. Consulta directa desde fact_ventas (solo filas con escala_producto no vacío, sin GROUP BY)
        $query = DB::connection('supervisor')->table('fact_ventas')
            ->where('fecha_norm', '>=', $fechaInicio)
            ->where('fecha_norm', '<=', $fechaCorte)
            ->whereNotNull('escala_producto')
            ->whereRaw("TRIM(escala_producto) != ''")
            ->where(function ($q): void {
                $q->where('monto_final', '>', 0)
                  ->orWhere('descuento', '>', 0)
                  ->orWhere('cantidad', '>', 0);
            })
            ->where(function ($q): void {
                $q->whereNull('revertida')->orWhere('revertida', '!=', 'Si');
            })
            ->select([
                'escala_producto',
                'cluster_t',
                'cliente_id',
                'ruta',
                'canal',
                'cantidad',
                'monto_final',
                'monto',
                'descuento',
            ]);

        if (!empty($rutasFilterClean) && !in_array('TODAS', $rutasFilterClean, true)) {
            $query->whereIn(DB::raw("TRIM(UPPER(ruta))"), $rutasFilterClean);
        }

        $filas = $query->get();

        // 4. Agregación en 3 niveles: Nivel 1 (código escala_producto) -> Nivel 2 (cluster_t) -> Nivel 3 (ruta)
        $codigosMap = [];
        $globalClientesSet = [];
        $globalClustersSet = [];
        $totalUnidades = 0;
        $totalVenta = 0.0;
        $totalDescuento = 0.0;

        foreach ($filas as $row) {
            $rutaDisplay = strtoupper(trim((string) ($row->ruta ?? '')));
            if ($rutaDisplay === '') {
                $rutaDisplay = 'SIN RUTA';
            }

            if ($filtrarCanales) {
                $canalVenta = strtoupper(trim((string) ($row->canal ?? '')));
                $canalEval = ($rutaDisplay !== 'SIN RUTA' && isset($dimCanalesPorRuta[$rutaDisplay]))
                    ? $dimCanalesPorRuta[$rutaDisplay]
                    : ($canalVenta !== '' ? $canalVenta : 'SC');
                if (!in_array($canalEval, $canalesFilterClean, true)) {
                    continue;
                }
            }

            $codigoDisplay = trim((string) ($row->escala_producto ?? ''));
            if ($codigoDisplay === '') {
                continue;
            }
            $codigoKey = mb_strtoupper($codigoDisplay);

            $clusterDisplay = trim((string) ($row->cluster_t ?? ''));
            if ($clusterDisplay === '') {
                $clusterDisplay = 'SIN CLUSTER';
            }
            $clusterKey = mb_strtoupper($clusterDisplay);

            $cid = (int) ($row->cliente_id ?? 0);
            $unidades = (int) ($row->cantidad ?? 0);
            $venta = (float) ($row->monto_final ?? ($row->monto ?? 0.0));
            $descuento = (float) ($row->descuento ?? 0.0);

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
                    'rutas' => [],
                ];
            }

            if (!isset($codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay])) {
                $codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay] = [
                    'ruta' => $rutaDisplay,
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
                $codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay]['clientes_set'][$cid] = true;
            }

            $globalClustersSet[$clusterKey] = true;

            $codigosMap[$codigoKey]['unidades'] += $unidades;
            $codigosMap[$codigoKey]['venta_bs'] += $venta;
            $codigosMap[$codigoKey]['descuento_bs'] += $descuento;

            $codigosMap[$codigoKey]['clusters'][$clusterKey]['unidades'] += $unidades;
            $codigosMap[$codigoKey]['clusters'][$clusterKey]['venta_bs'] += $venta;
            $codigosMap[$codigoKey]['clusters'][$clusterKey]['descuento_bs'] += $descuento;

            $codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay]['unidades'] += $unidades;
            $codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay]['venta_bs'] += $venta;
            $codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay]['descuento_bs'] += $descuento;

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
                $baseClShare = $ventaCl > 0 ? $ventaCl : ($unidadesCl > 0 ? (float) $unidadesCl : 0.0);

                $rutasLista = [];
                foreach ($clData['rutas'] as $rtData) {
                    $ventaRt = round((float) $rtData['venta_bs'], 2);
                    $descuentoRt = round((float) $rtData['descuento_bs'], 2);
                    $unidadesRt = (int) $rtData['unidades'];
                    $valorShareRt = $ventaCl > 0 ? $ventaRt : (float) $unidadesRt;

                    $rutasLista[] = [
                        'ruta' => $rtData['ruta'],
                        'clientes' => count($rtData['clientes_set']),
                        'unidades' => $unidadesRt,
                        'venta_bs' => $ventaRt,
                        'descuento_bs' => $descuentoRt,
                        'share_pct' => $baseClShare > 0 ? round(($valorShareRt / $baseClShare) * 100, 1) : 0.0,
                    ];
                }

                usort($rutasLista, function (array $a, array $b): int {
                    $cmp = $b['venta_bs'] <=> $a['venta_bs'];
                    if ($cmp !== 0) {
                        return $cmp;
                    }
                    $cmpU = $b['unidades'] <=> $a['unidades'];
                    if ($cmpU !== 0) {
                        return $cmpU;
                    }
                    return strcmp($a['ruta'], $b['ruta']);
                });

                $clustersLista[] = [
                    'cluster' => $clData['cluster'],
                    'clientes' => count($clData['clientes_set']),
                    'unidades' => $unidadesCl,
                    'venta_bs' => $ventaCl,
                    'descuento_bs' => $descuentoCl,
                    'share_pct' => $baseCodShare > 0 ? round(($valorShareCl / $baseCodShare) * 100, 1) : 0.0,
                    'rutas_count' => count($rutasLista),
                    'rutas' => $rutasLista,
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
