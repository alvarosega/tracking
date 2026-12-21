<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GetAvanceClusterMatrizAction
{
    private const MESES_NOMBRES = [
        1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr',
        5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
        9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic',
    ];

    private const ORDEN_ESTANDAR_CLUSTERS = [
        'TDB', 'MZO', 'MAY', 'MICROMERCADO', 'FARMACIAS', 'OTROS', 'PROVINCIA',
    ];

    public function __construct(
        private readonly GetAvanceClusterCatalogoAction $catalogoAction,
    ) {}

    /**
     * Genera la matriz mensual unificada de Sell Out (TY vs LY) con jerarquía:
     * Sell Out -> Cluster -> Ruta (los clientes de cada ruta se cargan bajo demanda).
     */
    public function execute(
        ?string $fechaInicio = null,
        ?string $fechaCorte = null,
        array $clusters = [],
        array $jerarquia1 = [],
        array $jerarquia2 = [],
        array $jerarquia3 = [],
    ): array {
        [$fIni, $fCorte] = $this->resolverRangoFechas($fechaInicio, $fechaCorte);

        $mesesMeta = $this->generarMesesRango($fIni, $fCorte);
        if (empty($mesesMeta)) {
            return [
                'meses' => [],
                'sell_out' => null,
                'clusters' => [],
                'unidad' => 'Bs',
                'fecha_inicio' => $fIni->format('Y-m-d'),
                'fecha_corte' => $fCorte->format('Y-m-d'),
            ];
        }

        $minTy = min(array_column($mesesMeta, 'ty_ini'));
        $maxTy = max(array_column($mesesMeta, 'ty_fin'));
        $minLy = min(array_column($mesesMeta, 'ly_ini'));
        $maxLy = max(array_column($mesesMeta, 'ly_fin_full'));

        $clustersValidos = $this->normalizarFiltroLista($clusters);
        $j1Validos = $this->normalizarFiltroLista($jerarquia1);
        $j2Validos = $this->normalizarFiltroLista($jerarquia2);
        $j3Validos = $this->normalizarFiltroLista($jerarquia3);

        $baseQuery = DB::connection('supervisor')->table('fact_ventas')
            ->where(function ($q): void {
                $q->whereNull('revertida')->orWhereRaw("LOWER(TRIM(revertida)) != 'si'");
            })
            ->where('monto_final', '>', 0)
            ->where(function ($q) use ($minTy, $maxTy, $minLy, $maxLy): void {
                $q->whereBetween('fecha_norm', [$minTy, $maxTy])
                  ->orWhereBetween('fecha_norm', [$minLy, $maxLy]);
            });

        if (!empty($clustersValidos)) {
            $baseQuery->whereIn(DB::raw("UPPER(COALESCE(NULLIF(TRIM(cluster_t), ''), 'SIN CLUSTER'))"), $clustersValidos);
        }

        $this->aplicarFiltrosJerarquia($baseQuery, $j1Validos, $j2Validos, $j3Validos);

        $baseQuery->select([
            DB::raw("COALESCE(NULLIF(TRIM(cluster_t), ''), 'SIN CLUSTER') as cluster"),
            DB::raw("COALESCE(NULLIF(TRIM(ruta), ''), 'SIN RUTA') as ruta"),
            DB::raw('CAST(fecha_norm AS CHAR) as fecha_norm'),
            'venta_id',
            'monto_final as valor',
        ]);

        $rawRows = DB::connection('supervisor')->query()
            ->fromSub($baseQuery, 'sub')
            ->select([
                'cluster',
                'ruta',
                'fecha_norm',
                DB::raw('SUM(valor) as valor'),
                DB::raw('COUNT(DISTINCT venta_id) as facturas'),
            ])
            ->groupBy('cluster', 'ruta', 'fecha_norm')
            ->get();

        $fechasEmpresa = [];
        $facturasEmpresa = [];
        $fechasPorCluster = [];
        $facturasPorCluster = [];
        $fechasPorClusterRuta = [];
        $facturasPorClusterRuta = [];

        foreach ($rawRows as $r) {
            $cl = (string) ($r->cluster ?: 'SIN CLUSTER');
            $rt = (string) ($r->ruta ?: 'SIN RUTA');
            $fVal = substr((string) $r->fecha_norm, 0, 10);
            $vVal = (float) ($r->valor ?? 0.0);
            $facVal = (int) ($r->facturas ?? 0);

            $fechasEmpresa[$fVal] = ($fechasEmpresa[$fVal] ?? 0.0) + $vVal;
            $facturasEmpresa[$fVal] = ($facturasEmpresa[$fVal] ?? 0) + $facVal;

            $fechasPorCluster[$cl][$fVal] = ($fechasPorCluster[$cl][$fVal] ?? 0.0) + $vVal;
            $facturasPorCluster[$cl][$fVal] = ($facturasPorCluster[$cl][$fVal] ?? 0) + $facVal;

            $fechasPorClusterRuta[$cl][$rt][$fVal] = ($fechasPorClusterRuta[$cl][$rt][$fVal] ?? 0.0) + $vVal;
            $facturasPorClusterRuta[$cl][$rt][$fVal] = ($facturasPorClusterRuta[$cl][$rt][$fVal] ?? 0) + $facVal;
        }

        $clientesQuery = DB::connection('supervisor')->table('fact_ventas')
            ->where(function ($q): void {
                $q->whereNull('revertida')->orWhereRaw("LOWER(TRIM(revertida)) != 'si'");
            })
            ->where('monto_final', '>', 0)
            ->where(function ($q) use ($minTy, $maxTy, $minLy, $maxLy): void {
                $q->whereBetween('fecha_norm', [$minTy, $maxTy])
                  ->orWhereBetween('fecha_norm', [$minLy, $maxLy]);
            });

        if (!empty($clustersValidos)) {
            $clientesQuery->whereIn(DB::raw("UPPER(COALESCE(NULLIF(TRIM(cluster_t), ''), 'SIN CLUSTER'))"), $clustersValidos);
        }

        $this->aplicarFiltrosJerarquia($clientesQuery, $j1Validos, $j2Validos, $j3Validos);

        $clientesRows = $clientesQuery
            ->selectRaw("
                COALESCE(NULLIF(TRIM(cluster_t), ''), 'SIN CLUSTER') as cluster,
                COALESCE(NULLIF(TRIM(ruta), ''), 'SIN RUTA') as ruta,
                CAST(fecha_norm AS CHAR) as fecha_norm,
                CASE
                    WHEN COALESCE(cliente_id, 0) > 0 THEN CONCAT('ID:', cliente_id)
                    ELSE CONCAT('NM:', UPPER(COALESCE(NULLIF(TRIM(cliente), ''), 'CLIENTE S/N')))
                END as cliente_key
            ")
            ->distinct()
            ->get();

        $clientesEmpresaSet = ['_total' => []];
        $clientesClusterSet = [];
        $clientesRutaSet = [];
        $clientesEmpresaLySet = ['_total' => []];
        $clientesClusterLySet = [];
        $clientesRutaLySet = [];

        $rangosTyPorYm = [];
        $rangosLyPorYm = [];
        foreach ($mesesMeta as $m) {
            $rangosTyPorYm[$m['key']] = [$m['ty_ini'], $m['ty_fin']];
            $rangosLyPorYm[substr($m['ly_ini'], 0, 7)] = [$m['key'], $m['ly_ini'], $m['ly_fin_corte']];
        }

        foreach ($clientesRows as $cr) {
            $cl = (string) ($cr->cluster ?: 'SIN CLUSTER');
            $rt = (string) ($cr->ruta ?: 'SIN RUTA');
            $fVal = substr((string) ($cr->fecha_norm ?: ''), 0, 10);
            $ymRaw = substr($fVal, 0, 7);
            $cKey = (string) ($cr->cliente_key ?: '');
            if ($fVal === '' || $cKey === '') {
                continue;
            }

            if (isset($rangosTyPorYm[$ymRaw])) {
                [$tyIni, $tyFin] = $rangosTyPorYm[$ymRaw];
                if ($fVal >= $tyIni && $fVal <= $tyFin) {
                    $clientesEmpresaSet[$ymRaw][$cKey] = true;
                    $clientesEmpresaSet['_total'][$cKey] = true;

                    $clientesClusterSet[$cl][$ymRaw][$cKey] = true;
                    $clientesClusterSet[$cl]['_total'][$cKey] = true;

                    $clientesRutaSet[$cl][$rt][$ymRaw][$cKey] = true;
                    $clientesRutaSet[$cl][$rt]['_total'][$cKey] = true;
                }
            }

            if (isset($rangosLyPorYm[$ymRaw])) {
                [$mKeyTy, $lyIni, $lyFinCorte] = $rangosLyPorYm[$ymRaw];
                if ($fVal >= $lyIni && $fVal <= $lyFinCorte) {
                    $clientesEmpresaLySet[$mKeyTy][$cKey] = true;
                    $clientesEmpresaLySet['_total'][$cKey] = true;

                    $clientesClusterLySet[$cl][$mKeyTy][$cKey] = true;
                    $clientesClusterLySet[$cl]['_total'][$cKey] = true;

                    $clientesRutaLySet[$cl][$rt][$mKeyTy][$cKey] = true;
                    $clientesRutaLySet[$cl][$rt]['_total'][$cKey] = true;
                }
            }
        }

        $contarSets = static function (array $sets): array {
            $out = [];
            foreach ($sets as $k => $dict) {
                $out[$k] = count($dict);
            }
            return $out;
        };

        $sellOut = $this->calcMetricasNodo(
            $fechasEmpresa,
            $mesesMeta,
            2,
            $facturasEmpresa,
            $contarSets($clientesEmpresaSet),
            $contarSets($clientesEmpresaLySet)
        );
        $totalGeneralTy = (float) $sellOut['total_ty'];
        $totalGeneralLy = (float) $sellOut['total_ly'];

        $nombresOrdenados = $this->ordenarClusters(array_keys($fechasPorCluster));
        $clusters = [];

        foreach ($nombresOrdenados as $cl) {
            $metricasCl = $this->calcMetricasNodo(
                $fechasPorCluster[$cl],
                $mesesMeta,
                2,
                $facturasPorCluster[$cl] ?? [],
                $contarSets($clientesClusterSet[$cl] ?? []),
                $contarSets($clientesClusterLySet[$cl] ?? [])
            );
            $totalClTy = (float) $metricasCl['total_ty'];
            $totalClLy = (float) $metricasCl['total_ly'];
            $shareCl = $totalGeneralTy > 0 ? round(($totalClTy / $totalGeneralTy) * 100.0, 1) : 0.0;
            $shareClLy = $totalGeneralLy > 0 ? round(($totalClLy / $totalGeneralLy) * 100.0, 1) : 0.0;

            $rutasNodes = [];
            foreach ($fechasPorClusterRuta[$cl] ?? [] as $rt => $fechasRt) {
                $metricasRt = $this->calcMetricasNodo(
                    $fechasRt,
                    $mesesMeta,
                    2,
                    $facturasPorClusterRuta[$cl][$rt] ?? [],
                    $contarSets($clientesRutaSet[$cl][$rt] ?? []),
                    $contarSets($clientesRutaLySet[$cl][$rt] ?? [])
                );
                $totalRtTy = (float) $metricasRt['total_ty'];
                $totalRtLy = (float) $metricasRt['total_ly'];
                $shareRt = $totalClTy > 0 ? round(($totalRtTy / $totalClTy) * 100.0, 1) : 0.0;
                $shareRtLy = $totalClLy > 0 ? round(($totalRtLy / $totalClLy) * 100.0, 1) : 0.0;

                $rutasNodes[] = array_merge([
                    'ruta' => $rt,
                    'share_pct' => $shareRt,
                    'share_ly_pct' => $shareRtLy,
                ], $metricasRt);
            }

            usort($rutasNodes, fn ($a, $b) => $b['total_ty'] <=> $a['total_ty']);

            $clusters[] = array_merge([
                'cluster' => $cl,
                'share_pct' => $shareCl,
                'share_ly_pct' => $shareClLy,
                'rutas' => $rutasNodes,
            ], $metricasCl);
        }

        return [
            'meses' => $mesesMeta,
            'sell_out' => $sellOut,
            'clusters' => $clusters,
            'unidad' => 'Bs',
            'fecha_inicio' => $fIni->format('Y-m-d'),
            'fecha_corte' => $fCorte->format('Y-m-d'),
        ];
    }

    /**
     * Genera el desglose mensual TY vs LY por cliente para un cluster y ruta específicos.
     */
    public function executeClientesRuta(
        string $cluster,
        string $ruta,
        ?string $fechaInicio = null,
        ?string $fechaCorte = null,
        array $jerarquia1 = [],
        array $jerarquia2 = [],
        array $jerarquia3 = [],
    ): array {
        $clusterClean = trim($cluster);
        $rutaClean = trim($ruta);

        [$fIni, $fCorte] = $this->resolverRangoFechas($fechaInicio, $fechaCorte);
        $mesesMeta = $this->generarMesesRango($fIni, $fCorte);

        if ($clusterClean === '' || $rutaClean === '' || empty($mesesMeta)) {
            return [
                'cluster' => $clusterClean,
                'ruta' => $rutaClean,
                'clientes' => [],
            ];
        }

        $minTy = min(array_column($mesesMeta, 'ty_ini'));
        $maxTy = max(array_column($mesesMeta, 'ty_fin'));
        $minLy = min(array_column($mesesMeta, 'ly_ini'));
        $maxLy = max(array_column($mesesMeta, 'ly_fin_full'));

        $j1Validos = $this->normalizarFiltroLista($jerarquia1);
        $j2Validos = $this->normalizarFiltroLista($jerarquia2);
        $j3Validos = $this->normalizarFiltroLista($jerarquia3);

        $baseQuery = DB::connection('supervisor')->table('fact_ventas')
            ->where(function ($q): void {
                $q->whereNull('revertida')->orWhereRaw("LOWER(TRIM(revertida)) != 'si'");
            })
            ->where('monto_final', '>', 0)
            ->where(function ($q) use ($minTy, $maxTy, $minLy, $maxLy): void {
                $q->whereBetween('fecha_norm', [$minTy, $maxTy])
                  ->orWhereBetween('fecha_norm', [$minLy, $maxLy]);
            })
            ->whereRaw("COALESCE(NULLIF(TRIM(cluster_t), ''), 'SIN CLUSTER') = ?", [$clusterClean])
            ->whereRaw("COALESCE(NULLIF(TRIM(ruta), ''), 'SIN RUTA') = ?", [$rutaClean]);

        $this->aplicarFiltrosJerarquia($baseQuery, $j1Validos, $j2Validos, $j3Validos);

        $baseQuery->select([
            DB::raw('COALESCE(cliente_id, 0) as cliente_id'),
            DB::raw("COALESCE(NULLIF(TRIM(cliente), ''), 'CLIENTE S/N') as cliente"),
            DB::raw('CAST(fecha_norm AS CHAR) as fecha_norm'),
            'venta_id',
            'monto_final as valor',
        ]);

        $rawRows = DB::connection('supervisor')->query()
            ->fromSub($baseQuery, 'sub')
            ->select([
                'cliente_id',
                DB::raw('MAX(cliente) as cliente'),
                'fecha_norm',
                DB::raw('SUM(valor) as valor'),
                DB::raw('COUNT(DISTINCT venta_id) as facturas'),
            ])
            ->groupBy('cliente_id', 'fecha_norm')
            ->get();

        $fechasPorCliente = [];
        $facturasPorCliente = [];
        $nombresCliente = [];
        $fechasRuta = [];
        $facturasRuta = [];

        foreach ($rawRows as $r) {
            $cid = (int) ($r->cliente_id ?? 0);
            $cKey = $cid > 0 ? "id_{$cid}" : 'nm_' . strtoupper(trim((string) ($r->cliente ?? 'CLIENTE S/N')));
            $fVal = substr((string) $r->fecha_norm, 0, 10);
            $vVal = (float) ($r->valor ?? 0.0);
            $facVal = (int) ($r->facturas ?? 0);

            if (!isset($nombresCliente[$cKey]) || trim((string) $r->cliente) !== '') {
                $nombresCliente[$cKey] = [
                    'cliente_id' => $cid,
                    'cliente' => trim((string) ($r->cliente ?: 'CLIENTE S/N')),
                ];
            }

            $fechasPorCliente[$cKey][$fVal] = ($fechasPorCliente[$cKey][$fVal] ?? 0.0) + $vVal;
            $facturasPorCliente[$cKey][$fVal] = ($facturasPorCliente[$cKey][$fVal] ?? 0) + $facVal;
            $fechasRuta[$fVal] = ($fechasRuta[$fVal] ?? 0.0) + $vVal;
            $facturasRuta[$fVal] = ($facturasRuta[$fVal] ?? 0) + $facVal;
        }

        $metricasRuta = $this->calcMetricasNodo($fechasRuta, $mesesMeta, 2, $facturasRuta);
        $totalRtTy = (float) $metricasRuta['total_ty'];
        $totalRtLy = (float) $metricasRuta['total_ly'];

        // Consultar estado del cliente en pan_ruteo (priorizando coincidencia con la ruta actual y estado activo)
        $estadosPorCliente = [];
        $clientIds = array_values(array_unique(array_filter(
            array_map(static fn (array $info): int => (int) ($info['cliente_id'] ?? 0), $nombresCliente),
            static fn (int $id): bool => $id > 0
        )));

        if (!empty($clientIds)) {
            $rutaUpper = mb_strtoupper($rutaClean);
            $prioridadPorCliente = [];

            foreach (array_chunk($clientIds, 1000) as $chunkIds) {
                $filasRuteo = DB::connection('supervisor')->table('pan_ruteo')
                    ->whereIn('cliente_id', $chunkIds)
                    ->select(['cliente_id', 'ruta', 'estado'])
                    ->get();

                foreach ($filasRuteo as $fr) {
                    $cid = (int) ($fr->cliente_id ?? 0);
                    if ($cid <= 0) {
                        continue;
                    }
                    $estRaw = trim((string) ($fr->estado ?? ''));
                    $estUpper = mb_strtoupper($estRaw);
                    $rutaRowUpper = mb_strtoupper(trim((string) ($fr->ruta ?? '')));

                    $esMismaRuta = $rutaRowUpper !== '' && $rutaRowUpper === $rutaUpper;
                    $esActivo = in_array($estUpper, ['ACTIVO', 'ACTIVA', 'VIGENTE'], true);

                    $prio = ($esMismaRuta ? 4 : 0) + ($esActivo ? 2 : 0) + ($estRaw !== '' ? 1 : 0);
                    if (!isset($prioridadPorCliente[$cid]) || $prio > $prioridadPorCliente[$cid]) {
                        $prioridadPorCliente[$cid] = $prio;
                        $estadosPorCliente[$cid] = $estRaw;
                    }
                }
            }
        }

        $clientes = [];
        foreach ($fechasPorCliente as $cKey => $fechasCli) {
            $metricasCli = $this->calcMetricasNodo($fechasCli, $mesesMeta, 2, $facturasPorCliente[$cKey] ?? []);
            $shareCli = $totalRtTy > 0 ? round(($metricasCli['total_ty'] / $totalRtTy) * 100.0, 1) : 0.0;
            $shareCliLy = $totalRtLy > 0 ? round(($metricasCli['total_ly'] / $totalRtLy) * 100.0, 1) : 0.0;
            $cid = (int) $nombresCliente[$cKey]['cliente_id'];

            $clientes[] = array_merge([
                'cliente_key' => $cKey,
                'cliente_id' => $cid,
                'cliente' => $nombresCliente[$cKey]['cliente'],
                'estado' => $cid > 0 ? ($estadosPorCliente[$cid] ?? null) : null,
                'share_pct' => $shareCli,
                'share_ly_pct' => $shareCliLy,
            ], $metricasCli);
        }

        usort($clientes, fn ($a, $b) => $b['total_ty'] <=> $a['total_ty'] ?: $b['total_ly'] <=> $a['total_ly']);

        return [
            'cluster' => $clusterClean,
            'ruta' => $rutaClean,
            'clientes' => $clientes,
        ];
    }

    /**
     * Normaliza un arreglo de filtros a valores en mayúsculas limpios.
     *
     * @param array<int, mixed> $valores
     * @return array<int, string>
     */
    private function normalizarFiltroLista(array $valores): array
    {
        $limpios = [];
        foreach ($valores as $v) {
            $txt = mb_strtoupper(trim((string) $v));
            if ($txt !== '' && $txt !== 'TODOS' && $txt !== 'TODAS') {
                $limpios[$txt] = true;
            }
        }
        return array_keys($limpios);
    }

    /**
     * Aplica filtros opcionales de Jerarquía 1, 2 y 3 sobre la consulta de fact_ventas.
     *
     * @param \Illuminate\Database\Query\Builder $query
     * @param array<int, string> $j1
     * @param array<int, string> $j2
     * @param array<int, string> $j3
     */
    private function aplicarFiltrosJerarquia($query, array $j1, array $j2, array $j3): void
    {
        if (!empty($j1)) {
            $query->whereIn(DB::raw("UPPER(TRIM(COALESCE(jerarquia1, '')))"), $j1);
        }
        if (!empty($j2)) {
            $query->whereIn(DB::raw("UPPER(TRIM(COALESCE(jerarquia2, '')))"), $j2);
        }
        if (!empty($j3)) {
            $query->whereIn(DB::raw("UPPER(TRIM(COALESCE(jerarquia3, '')))"), $j3);
        }
    }

    /**
     * Resuelve el rango [fIni, fCorte] normalizado.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolverRangoFechas(?string $fechaInicio, ?string $fechaCorte): array
    {
        if ($fechaInicio && $fechaCorte) {
            $fIni = Carbon::parse($fechaInicio);
            $fCorte = Carbon::parse($fechaCorte);
        } else {
            $catalogo = $this->catalogoAction->execute();
            $dMax = $catalogo['max_fecha'] ? Carbon::parse($catalogo['max_fecha']) : Carbon::today();
            $dDefIni = $catalogo['fecha_inicio_default'] ? Carbon::parse($catalogo['fecha_inicio_default']) : $dMax->copy()->startOfYear();

            $fIni = $fechaInicio ? Carbon::parse($fechaInicio) : $dDefIni;
            $fCorte = $fechaCorte ? Carbon::parse($fechaCorte) : $dMax;
        }

        if ($fIni->greaterThan($fCorte)) {
            [$fIni, $fCorte] = [$fCorte, $fIni];
        }

        return [$fIni, $fCorte];
    }

    /**
     * Construye la lista de meses comprendidos entre fIni y fCorte con sus límites TY y comparables LY.
     */
    private function generarMesesRango(Carbon $fIni, Carbon $fCorte): array
    {
        $resultado = [];
        $cur = $fIni->copy()->startOfMonth();
        $corteLimit = $fCorte->copy()->startOfDay();

        while ($cur->lessThanOrEqualTo($corteLimit)) {
            $y = $cur->year;
            $m = $cur->month;
            $uDiaTy = $cur->daysInMonth;

            $esMesCorte = ($y === $fCorte->year && $m === $fCorte->month);
            $esCerrado = !($esMesCorte && $fCorte->day < $uDiaTy);

            $tyDiaIni = ($y === $fIni->year && $m === $fIni->month) ? $fIni->day : 1;
            $tyDiaFin = $esMesCorte ? $fCorte->day : $uDiaTy;

            $tyFIni = Carbon::createFromDate($y, $m, $tyDiaIni)->format('Y-m-d');
            $tyFFin = Carbon::createFromDate($y, $m, $tyDiaFin)->format('Y-m-d');

            $lyY = $y - 1;
            $lyUDia = Carbon::createFromDate($lyY, $m, 1)->daysInMonth;

            $lyDiaIni = min($tyDiaIni, $lyUDia);
            $lyDiaFinCorte = min($tyDiaFin, $lyUDia);
            $lyDiaFinFull = $lyUDia;

            $lyFIni = Carbon::createFromDate($lyY, $m, $lyDiaIni)->format('Y-m-d');
            $lyFFinCorte = Carbon::createFromDate($lyY, $m, $lyDiaFinCorte)->format('Y-m-d');
            $lyFFinFull = Carbon::createFromDate($lyY, $m, $lyDiaFinFull)->format('Y-m-d');

            $nombreMes = self::MESES_NOMBRES[$m] ?? "M{$m}";
            $etiquetaTy = $esCerrado ? "{$nombreMes} {$y}" : "{$nombreMes} (al {$tyDiaFin})";
            $etiquetaLy = $esCerrado ? "{$nombreMes} {$lyY}" : "{$nombreMes} {$lyY} (al {$lyDiaFinCorte})";

            $resultado[] = [
                'key' => sprintf('%04d-%02d', $y, $m),
                'anio' => $y,
                'mes' => $m,
                'nombre' => $nombreMes,
                'es_cerrado' => $esCerrado,
                'etiqueta' => $etiquetaTy,
                'etiqueta_ly' => $etiquetaLy,
                'ty_ini' => $tyFIni,
                'ty_fin' => $tyFFin,
                'ly_ini' => $lyFIni,
                'ly_fin_corte' => $lyFFinCorte,
                'ly_fin_full' => $lyFFinFull,
            ];

            $cur->addMonthNoOverflow()->startOfMonth();
        }

        return $resultado;
    }

    /**
     * Calcula métricas TY, LY comparable, Dif, % Crecimiento, Drop Size y Clientes TY para cada mes y total consolidado.
     */
    private function calcMetricasNodo(
        array $fechasDict,
        array $mesesMeta,
        int $decimales = 2,
        array $facturasDict = [],
        array $clientesTyDict = [],
        array $clientesLyDict = [],
    ): array {
        $valoresMes = [];
        $totalTy = 0.0;
        $totalLy = 0.0;
        $totalFactTy = 0;
        $totalFactLy = 0;

        foreach ($mesesMeta as $m) {
            $mKey = $m['key'];
            $tyIni = $m['ty_ini'];
            $tyFin = $m['ty_fin'];
            $lyIni = $m['ly_ini'];
            $lyFinCorte = $m['ly_fin_corte'];

            $valTy = 0.0;
            $valLy = 0.0;
            $facTy = 0;
            $facLy = 0;

            foreach ($fechasDict as $f => $v) {
                if ($f >= $tyIni && $f <= $tyFin) {
                    $valTy += $v;
                }
                if ($f >= $lyIni && $f <= $lyFinCorte) {
                    $valLy += $v;
                }
            }

            foreach ($facturasDict as $f => $cnt) {
                if ($f >= $tyIni && $f <= $tyFin) {
                    $facTy += (int) $cnt;
                }
                if ($f >= $lyIni && $f <= $lyFinCorte) {
                    $facLy += (int) $cnt;
                }
            }

            $dif = $valTy - $valLy;
            $crecPct = $valLy > 0 ? (($valTy - $valLy) / $valLy) * 100.0 : ($valTy > 0 ? 100.0 : 0.0);
            $dropTy = $facTy > 0 ? round($valTy / $facTy, 1) : 0.0;
            $dropLy = $facLy > 0 ? round($valLy / $facLy, 1) : 0.0;
            $crecDropMesPct = $dropLy > 0
                ? round((($dropTy - $dropLy) / $dropLy) * 100.0, 1)
                : ($dropTy > 0 ? 100.0 : 0.0);

            $valoresMes[$mKey] = [
                'ty' => round($valTy, $decimales),
                'ly' => round($valLy, $decimales),
                'dif' => round($dif, $decimales),
                'crec_pct' => round($crecPct, 1),
                'drop_size_ty' => $dropTy,
                'drop_size_ly' => $dropLy,
                'crec_drop_size_pct' => $crecDropMesPct,
                'facturas_ty' => $facTy,
                'facturas_ly' => $facLy,
                'clientes_ty' => (int) ($clientesTyDict[$mKey] ?? ($valTy > 0 ? 1 : 0)),
                'clientes_ly' => (int) ($clientesLyDict[$mKey] ?? ($valLy > 0 ? 1 : 0)),
                'es_cerrado' => $m['es_cerrado'],
            ];

            $totalTy += $valTy;
            $totalLy += $valLy;
            $totalFactTy += $facTy;
            $totalFactLy += $facLy;
        }

        $difTotal = $totalTy - $totalLy;
        $crecTotalPct = $totalLy > 0 ? (($totalTy - $totalLy) / $totalLy) * 100.0 : ($totalTy > 0 ? 100.0 : 0.0);
        $dropTotalTy = $totalFactTy > 0 ? round($totalTy / $totalFactTy, 1) : 0.0;
        $dropTotalLy = $totalFactLy > 0 ? round($totalLy / $totalFactLy, 1) : 0.0;
        $crecDropPct = $dropTotalLy > 0
            ? round((($dropTotalTy - $dropTotalLy) / $dropTotalLy) * 100.0, 1)
            : ($dropTotalTy > 0 ? 100.0 : 0.0);

        $clientesTotalTy = (int) ($clientesTyDict['_total'] ?? ($totalTy > 0 ? 1 : 0));
        $clientesTotalLy = (int) ($clientesLyDict['_total'] ?? ($totalLy > 0 ? 1 : 0));
        $crecClientesPct = $clientesTotalLy > 0
            ? round((($clientesTotalTy - $clientesTotalLy) / $clientesTotalLy) * 100.0, 1)
            : ($clientesTotalTy > 0 ? 100.0 : 0.0);

        return [
            'valores_mes' => $valoresMes,
            'total_ty' => round($totalTy, $decimales),
            'total_ly' => round($totalLy, $decimales),
            'dif_total' => round($difTotal, $decimales),
            'crec_total_pct' => round($crecTotalPct, 1),
            'drop_size_ty' => $dropTotalTy,
            'drop_size_ly' => $dropTotalLy,
            'crec_drop_size_pct' => $crecDropPct,
            'facturas_ty' => $totalFactTy,
            'facturas_ly' => $totalFactLy,
            'clientes_ty' => $clientesTotalTy,
            'clientes_ly' => $clientesTotalLy,
            'crec_clientes_pct' => $crecClientesPct,
        ];
    }

    /**
     * Ordena los clusters según el estándar comercial conocido.
     */
    private function ordenarClusters(array $clusters): array
    {
        $ordenados = [];
        foreach (self::ORDEN_ESTANDAR_CLUSTERS as $c) {
            if (in_array($c, $clusters, true)) {
                $ordenados[] = $c;
            }
        }
        sort($clusters);
        foreach ($clusters as $c) {
            if (!in_array($c, $ordenados, true)) {
                $ordenados[] = $c;
            }
        }
        return $ordenados;
    }
}
