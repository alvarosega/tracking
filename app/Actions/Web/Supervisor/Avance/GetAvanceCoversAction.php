<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GetAvanceCoversAction
{
    /**
     * Genera el reporte completo de Covers desde fact_ventas:
     * - Nivel 1: Código (fact_ventas.escala_producto)
     * - Nivel 2: Cluster (fact_ventas.cluster_t)
     * - Nivel 3: Ruta (fact_ventas.ruta)
     * - Nivel 4: Clientes (fact_ventas.cliente_id / cliente)
     * + Evolución diaria (serie_diaria) por nivel y distribución global por cluster.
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

        // 3. Consulta directa desde fact_ventas (solo filas con escala_producto no vacío)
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
                DB::raw("CAST(fecha_norm AS CHAR) as fecha"),
                'escala_producto',
                'cluster_t',
                'cliente_id',
                'cliente',
                'ruta',
                'canal',
                'producto',
                'cantidad',
                'monto_final',
                'monto',
                'descuento',
            ]);

        if (!empty($rutasFilterClean) && !in_array('TODAS', $rutasFilterClean, true)) {
            $query->whereIn(DB::raw("TRIM(UPPER(ruta))"), $rutasFilterClean);
        }

        $filas = $query->get();

        // 4. Agregación en 4 niveles + evolución diaria + resumen global por cluster
        $codigosMap = [];
        $clustersGlobalMap = [];
        $globalClientesSet = [];
        $globalRutasSet = [];
        $globalSerie = [];
        $fechasSet = [];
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

            $fecha = substr((string) ($row->fecha ?? ''), 0, 10);
            if ($fecha !== '') {
                $fechasSet[$fecha] = true;
            }

            $cid = (int) ($row->cliente_id ?? 0);
            $cliNombre = trim((string) ($row->cliente ?? ''));
            if ($cliNombre === '') {
                $cliNombre = $cid > 0 ? "Cliente #{$cid}" : 'Cliente S/N';
            }
            $cliKey = $cid > 0 ? (string) $cid : mb_strtoupper($cliNombre);

            $prodNombre = trim((string) ($row->producto ?? ''));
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
                    'serie' => [],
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
                    'serie' => [],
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
                    'serie' => [],
                    'clientes' => [],
                ];
            }

            if (!isset($codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay]['clientes'][$cliKey])) {
                $codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay]['clientes'][$cliKey] = [
                    'cliente_id' => $cid,
                    'cliente' => $cliNombre,
                    'unidades' => 0,
                    'venta_bs' => 0.0,
                    'descuento_bs' => 0.0,
                    'productos_set' => [],
                ];
            }

            if (!isset($clustersGlobalMap[$clusterKey])) {
                $clustersGlobalMap[$clusterKey] = [
                    'cluster' => $clusterDisplay,
                    'clientes_set' => [],
                    'codigos_set' => [],
                    'rutas_set' => [],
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
                $clustersGlobalMap[$clusterKey]['clientes_set'][$cid] = true;
            }

            $globalRutasSet[$rutaDisplay] = true;
            $clustersGlobalMap[$clusterKey]['codigos_set'][$codigoKey] = true;
            $clustersGlobalMap[$clusterKey]['rutas_set'][$rutaDisplay] = true;

            $codigosMap[$codigoKey]['unidades'] += $unidades;
            $codigosMap[$codigoKey]['venta_bs'] += $venta;
            $codigosMap[$codigoKey]['descuento_bs'] += $descuento;

            $codigosMap[$codigoKey]['clusters'][$clusterKey]['unidades'] += $unidades;
            $codigosMap[$codigoKey]['clusters'][$clusterKey]['venta_bs'] += $venta;
            $codigosMap[$codigoKey]['clusters'][$clusterKey]['descuento_bs'] += $descuento;

            $codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay]['unidades'] += $unidades;
            $codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay]['venta_bs'] += $venta;
            $codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay]['descuento_bs'] += $descuento;

            $cliRef = &$codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay]['clientes'][$cliKey];
            $cliRef['unidades'] += $unidades;
            $cliRef['venta_bs'] += $venta;
            $cliRef['descuento_bs'] += $descuento;
            if ($prodNombre !== '') {
                $cliRef['productos_set'][$prodNombre] = true;
            }
            unset($cliRef);

            $clustersGlobalMap[$clusterKey]['unidades'] += $unidades;
            $clustersGlobalMap[$clusterKey]['venta_bs'] += $venta;
            $clustersGlobalMap[$clusterKey]['descuento_bs'] += $descuento;

            if ($fecha !== '') {
                $this->acumularSerie($globalSerie, $fecha, $venta, $descuento, $unidades, $cid);
                $this->acumularSerie($codigosMap[$codigoKey]['serie'], $fecha, $venta, $descuento, $unidades, $cid);
                $this->acumularSerie($codigosMap[$codigoKey]['clusters'][$clusterKey]['serie'], $fecha, $venta, $descuento, $unidades, $cid);
                $this->acumularSerie($codigosMap[$codigoKey]['clusters'][$clusterKey]['rutas'][$rutaDisplay]['serie'], $fecha, $venta, $descuento, $unidades, $cid);
            }

            $totalUnidades += $unidades;
            $totalVenta += $venta;
            $totalDescuento += $descuento;
        }

        $fechasLista = array_keys($fechasSet);
        sort($fechasLista);

        // 5. Consolidar respuesta ordenada por venta descendente
        $codigosLista = [];
        $baseGlobalShare = $totalVenta > 0 ? $totalVenta : ($totalUnidades > 0 ? (float) $totalUnidades : 0.0);

        foreach ($codigosMap as $cData) {
            $ventaCod = round((float) $cData['venta_bs'], 2);
            $descuentoCod = round((float) $cData['descuento_bs'], 2);
            $unidadesCod = (int) $cData['unidades'];
            $clientesCod = count($cData['clientes_set']);
            $baseCodShare = $ventaCod > 0 ? $ventaCod : ($unidadesCod > 0 ? (float) $unidadesCod : 0.0);

            $clustersLista = [];
            foreach ($cData['clusters'] as $clData) {
                $ventaCl = round((float) $clData['venta_bs'], 2);
                $descuentoCl = round((float) $clData['descuento_bs'], 2);
                $unidadesCl = (int) $clData['unidades'];
                $clientesCl = count($clData['clientes_set']);
                $valorShareCl = $ventaCod > 0 ? $ventaCl : (float) $unidadesCl;
                $baseClShare = $ventaCl > 0 ? $ventaCl : ($unidadesCl > 0 ? (float) $unidadesCl : 0.0);

                $rutasLista = [];
                foreach ($clData['rutas'] as $rtData) {
                    $ventaRt = round((float) $rtData['venta_bs'], 2);
                    $descuentoRt = round((float) $rtData['descuento_bs'], 2);
                    $unidadesRt = (int) $rtData['unidades'];
                    $clientesRt = count($rtData['clientes_set']);
                    $valorShareRt = $ventaCl > 0 ? $ventaRt : (float) $unidadesRt;

                    $clientesDetalle = [];
                    foreach ($rtData['clientes'] as $cliData) {
                        $ventaCli = round((float) $cliData['venta_bs'], 2);
                        $descuentoCli = round((float) $cliData['descuento_bs'], 2);
                        $prods = array_keys($cliData['productos_set']);
                        $clientesDetalle[] = [
                            'cliente_id' => $cliData['cliente_id'],
                            'cliente' => $cliData['cliente'],
                            'unidades' => (int) $cliData['unidades'],
                            'venta_bs' => $ventaCli,
                            'descuento_bs' => $descuentoCli,
                            'desc_pct' => $this->calcDescPct($ventaCli, $descuentoCli),
                            'productos_count' => count($prods),
                            'productos_resumen' => implode(', ', array_slice($prods, 0, 3)),
                        ];
                    }

                    usort($clientesDetalle, fn (array $a, array $b): int => ($b['venta_bs'] <=> $a['venta_bs']) ?: ($b['unidades'] <=> $a['unidades']));

                    $rutasLista[] = [
                        'ruta' => $rtData['ruta'],
                        'clientes' => $clientesRt,
                        'unidades' => $unidadesRt,
                        'venta_bs' => $ventaRt,
                        'descuento_bs' => $descuentoRt,
                        'desc_pct' => $this->calcDescPct($ventaRt, $descuentoRt),
                        'drop_cliente' => $clientesRt > 0 ? round($ventaRt / $clientesRt, 1) : 0.0,
                        'share_pct' => $baseClShare > 0 ? round(($valorShareRt / $baseClShare) * 100, 1) : 0.0,
                        'serie_diaria' => $this->formatearSerie($rtData['serie']),
                        'clientes_detalle' => $clientesDetalle,
                    ];
                }

                usort($rutasLista, fn (array $a, array $b): int => ($b['venta_bs'] <=> $a['venta_bs']) ?: ($b['unidades'] <=> $a['unidades']) ?: strcmp($a['ruta'], $b['ruta']));

                $clustersLista[] = [
                    'cluster' => $clData['cluster'],
                    'clientes' => $clientesCl,
                    'unidades' => $unidadesCl,
                    'venta_bs' => $ventaCl,
                    'descuento_bs' => $descuentoCl,
                    'desc_pct' => $this->calcDescPct($ventaCl, $descuentoCl),
                    'drop_cliente' => $clientesCl > 0 ? round($ventaCl / $clientesCl, 1) : 0.0,
                    'share_pct' => $baseCodShare > 0 ? round(($valorShareCl / $baseCodShare) * 100, 1) : 0.0,
                    'rutas_count' => count($rutasLista),
                    'serie_diaria' => $this->formatearSerie($clData['serie']),
                    'rutas' => $rutasLista,
                ];
            }

            usort($clustersLista, fn (array $a, array $b): int => ($b['venta_bs'] <=> $a['venta_bs']) ?: ($b['unidades'] <=> $a['unidades']) ?: strcmp($a['cluster'], $b['cluster']));

            $valorShareCod = $totalVenta > 0 ? $ventaCod : (float) $unidadesCod;

            $codigosLista[] = [
                'codigo' => $cData['codigo'],
                'clientes' => $clientesCod,
                'unidades' => $unidadesCod,
                'venta_bs' => $ventaCod,
                'descuento_bs' => $descuentoCod,
                'desc_pct' => $this->calcDescPct($ventaCod, $descuentoCod),
                'drop_cliente' => $clientesCod > 0 ? round($ventaCod / $clientesCod, 1) : 0.0,
                'share_pct' => $baseGlobalShare > 0 ? round(($valorShareCod / $baseGlobalShare) * 100, 1) : 0.0,
                'clusters_count' => count($clustersLista),
                'serie_diaria' => $this->formatearSerie($cData['serie']),
                'clusters' => $clustersLista,
            ];
        }

        usort($codigosLista, fn (array $a, array $b): int => ($b['venta_bs'] <=> $a['venta_bs']) ?: ($b['unidades'] <=> $a['unidades']) ?: strcmp($a['codigo'], $b['codigo']));

        // Resumen global por cluster_t
        $resumenClusters = [];
        foreach ($clustersGlobalMap as $clG) {
            $vCl = round((float) $clG['venta_bs'], 2);
            $dCl = round((float) $clG['descuento_bs'], 2);
            $uCl = (int) $clG['unidades'];
            $cCl = count($clG['clientes_set']);
            $valShare = $totalVenta > 0 ? $vCl : (float) $uCl;

            $resumenClusters[] = [
                'cluster' => $clG['cluster'],
                'codigos_count' => count($clG['codigos_set']),
                'rutas_count' => count($clG['rutas_set']),
                'clientes' => $cCl,
                'unidades' => $uCl,
                'venta_bs' => $vCl,
                'descuento_bs' => $dCl,
                'desc_pct' => $this->calcDescPct($vCl, $dCl),
                'drop_cliente' => $cCl > 0 ? round($vCl / $cCl, 1) : 0.0,
                'share_pct' => $baseGlobalShare > 0 ? round(($valShare / $baseGlobalShare) * 100, 1) : 0.0,
            ];
        }
        usort($resumenClusters, fn (array $a, array $b): int => ($b['venta_bs'] <=> $a['venta_bs']) ?: ($b['unidades'] <=> $a['unidades']));

        $totalClientes = count($globalClientesSet);
        $ventaTotalRound = round($totalVenta, 2);
        $descTotalRound = round($totalDescuento, 2);

        return [
            'rango' => [
                'fecha_inicio' => $fechaInicio,
                'fecha_corte' => $fechaCorte,
            ],
            'fechas' => $fechasLista,
            'totales' => [
                'codigos_total' => count($codigosLista),
                'clusters_total' => count($clustersGlobalMap),
                'rutas_total' => count($globalRutasSet),
                'clientes_total' => $totalClientes,
                'unidades_total' => $totalUnidades,
                'venta_total' => $ventaTotalRound,
                'descuento_total' => $descTotalRound,
                'desc_pct' => $this->calcDescPct($ventaTotalRound, $descTotalRound),
                'drop_cliente' => $totalClientes > 0 ? round($ventaTotalRound / $totalClientes, 1) : 0.0,
                'serie_diaria' => $this->formatearSerie($globalSerie),
            ],
            'resumen_clusters' => $resumenClusters,
            'codigos' => $codigosLista,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $serie
     */
    private function acumularSerie(array &$serie, string $fecha, float $venta, float $descuento, int $unidades, int $cid): void
    {
        if (!isset($serie[$fecha])) {
            $serie[$fecha] = [
                'venta_bs' => 0.0,
                'descuento_bs' => 0.0,
                'unidades' => 0,
                'clientes_set' => [],
            ];
        }
        $serie[$fecha]['venta_bs'] += $venta;
        $serie[$fecha]['descuento_bs'] += $descuento;
        $serie[$fecha]['unidades'] += $unidades;
        if ($cid > 0) {
            $serie[$fecha]['clientes_set'][$cid] = true;
        }
    }

    /**
     * @param array<string, array<string, mixed>> $serie
     * @return array<string, array{venta_bs: float, descuento_bs: float, unidades: int, clientes: int}>
     */
    private function formatearSerie(array $serie): array
    {
        $out = [];
        foreach ($serie as $fecha => $d) {
            $out[$fecha] = [
                'venta_bs' => round((float) $d['venta_bs'], 2),
                'descuento_bs' => round((float) $d['descuento_bs'], 2),
                'unidades' => (int) $d['unidades'],
                'clientes' => count($d['clientes_set']),
            ];
        }
        return $out;
    }

    private function calcDescPct(float $ventaBs, float $descuentoBs): float
    {
        $bruto = $ventaBs + $descuentoBs;
        return $bruto > 0 ? round(($descuentoBs / $bruto) * 100, 1) : 0.0;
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
            'fechas' => [],
            'totales' => [
                'codigos_total' => 0,
                'clusters_total' => 0,
                'rutas_total' => 0,
                'clientes_total' => 0,
                'unidades_total' => 0,
                'venta_total' => 0.0,
                'descuento_total' => 0.0,
                'desc_pct' => 0.0,
                'drop_cliente' => 0.0,
                'serie_diaria' => [],
            ],
            'resumen_clusters' => [],
            'codigos' => [],
        ];
    }
}
