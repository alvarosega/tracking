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
     * Sell Out -> Cluster -> Ruta -> Grupo de Subcliente (tipo_negocio).
     */
    public function execute(
        ?string $fechaInicio = null,
        ?string $fechaCorte = null,
    ): array {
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

        $baseQuery = DB::connection('supervisor')->table('fact_ventas')
            ->where(function ($q): void {
                $q->whereNull('revertida')->orWhereRaw("LOWER(TRIM(revertida)) != 'si'");
            })
            ->where('monto_final', '>', 0)
            ->where(function ($q) use ($minTy, $maxTy, $minLy, $maxLy): void {
                $q->whereBetween('fecha_norm', [$minTy, $maxTy])
                  ->orWhereBetween('fecha_norm', [$minLy, $maxLy]);
            })
            ->select([
                DB::raw("COALESCE(NULLIF(TRIM(cluster_t), ''), 'SIN CLUSTER') as cluster"),
                DB::raw("COALESCE(NULLIF(TRIM(ruta), ''), 'SIN RUTA') as ruta"),
                DB::raw("COALESCE(NULLIF(TRIM(tipo_negocio), ''), 'SIN SUBCLIENTE') as subcliente"),
                DB::raw('CAST(fecha_norm AS CHAR) as fecha_norm'),
                'monto_final as valor',
            ]);

        $rawRows = DB::connection('supervisor')->query()
            ->fromSub($baseQuery, 'sub')
            ->select([
                'cluster',
                'ruta',
                'subcliente',
                'fecha_norm',
                DB::raw('SUM(valor) as valor'),
            ])
            ->groupBy('cluster', 'ruta', 'subcliente', 'fecha_norm')
            ->get();

        $fechasEmpresa = [];
        $fechasPorCluster = [];
        $fechasPorClusterRuta = [];
        $fechasPorClusterRutaSub = [];

        foreach ($rawRows as $r) {
            $cl = (string) ($r->cluster ?: 'SIN CLUSTER');
            $rt = (string) ($r->ruta ?: 'SIN RUTA');
            $sc = (string) ($r->subcliente ?: 'SIN SUBCLIENTE');
            $fVal = substr((string) $r->fecha_norm, 0, 10);
            $vVal = (float) ($r->valor ?? 0.0);

            $fechasEmpresa[$fVal] = ($fechasEmpresa[$fVal] ?? 0.0) + $vVal;
            $fechasPorCluster[$cl][$fVal] = ($fechasPorCluster[$cl][$fVal] ?? 0.0) + $vVal;
            $fechasPorClusterRuta[$cl][$rt][$fVal] = ($fechasPorClusterRuta[$cl][$rt][$fVal] ?? 0.0) + $vVal;
            $fechasPorClusterRutaSub[$cl][$rt][$sc][$fVal] = ($fechasPorClusterRutaSub[$cl][$rt][$sc][$fVal] ?? 0.0) + $vVal;
        }

        $sellOut = $this->calcMetricasNodo($fechasEmpresa, $mesesMeta, 2);
        $totalGeneralTy = (float) $sellOut['total_ty'];
        $totalGeneralLy = (float) $sellOut['total_ly'];

        $nombresOrdenados = $this->ordenarClusters(array_keys($fechasPorCluster));
        $clusters = [];

        foreach ($nombresOrdenados as $cl) {
            $metricasCl = $this->calcMetricasNodo($fechasPorCluster[$cl], $mesesMeta, 2);
            $totalClTy = (float) $metricasCl['total_ty'];
            $totalClLy = (float) $metricasCl['total_ly'];
            $shareCl = $totalGeneralTy > 0 ? round(($totalClTy / $totalGeneralTy) * 100.0, 1) : 0.0;
            $shareClLy = $totalGeneralLy > 0 ? round(($totalClLy / $totalGeneralLy) * 100.0, 1) : 0.0;

            $rutasNodes = [];
            foreach ($fechasPorClusterRuta[$cl] ?? [] as $rt => $fechasRt) {
                $metricasRt = $this->calcMetricasNodo($fechasRt, $mesesMeta, 2);
                $totalRtTy = (float) $metricasRt['total_ty'];
                $totalRtLy = (float) $metricasRt['total_ly'];
                $shareRt = $totalClTy > 0 ? round(($totalRtTy / $totalClTy) * 100.0, 1) : 0.0;
                $shareRtLy = $totalClLy > 0 ? round(($totalRtLy / $totalClLy) * 100.0, 1) : 0.0;

                $subNodes = [];
                foreach ($fechasPorClusterRutaSub[$cl][$rt] ?? [] as $sc => $fechasSc) {
                    $metricasSc = $this->calcMetricasNodo($fechasSc, $mesesMeta, 2);
                    $shareSc = $totalRtTy > 0 ? round(($metricasSc['total_ty'] / $totalRtTy) * 100.0, 1) : 0.0;
                    $shareScLy = $totalRtLy > 0 ? round(($metricasSc['total_ly'] / $totalRtLy) * 100.0, 1) : 0.0;

                    $subNodes[] = array_merge([
                        'subcliente' => $sc,
                        'share_pct' => $shareSc,
                        'share_ly_pct' => $shareScLy,
                    ], $metricasSc);
                }

                usort($subNodes, fn ($a, $b) => $b['total_ty'] <=> $a['total_ty']);

                $rutasNodes[] = array_merge([
                    'ruta' => $rt,
                    'share_pct' => $shareRt,
                    'share_ly_pct' => $shareRtLy,
                    'subclientes' => $subNodes,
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
     * Calcula métricas TY, LY comparable, Dif y % Crecimiento para cada mes y total consolidado.
     */
    private function calcMetricasNodo(array $fechasDict, array $mesesMeta, int $decimales = 2): array
    {
        $valoresMes = [];
        $totalTy = 0.0;
        $totalLy = 0.0;

        foreach ($mesesMeta as $m) {
            $mKey = $m['key'];
            $tyIni = $m['ty_ini'];
            $tyFin = $m['ty_fin'];
            $lyIni = $m['ly_ini'];
            $lyFinCorte = $m['ly_fin_corte'];

            $valTy = 0.0;
            $valLy = 0.0;

            foreach ($fechasDict as $f => $v) {
                if ($f >= $tyIni && $f <= $tyFin) {
                    $valTy += $v;
                }
                if ($f >= $lyIni && $f <= $lyFinCorte) {
                    $valLy += $v;
                }
            }

            $dif = $valTy - $valLy;
            $crecPct = $valLy > 0 ? (($valTy - $valLy) / $valLy) * 100.0 : ($valTy > 0 ? 100.0 : 0.0);

            $valoresMes[$mKey] = [
                'ty' => round($valTy, $decimales),
                'ly' => round($valLy, $decimales),
                'dif' => round($dif, $decimales),
                'crec_pct' => round($crecPct, 1),
                'es_cerrado' => $m['es_cerrado'],
            ];

            $totalTy += $valTy;
            $totalLy += $valLy;
        }

        $difTotal = $totalTy - $totalLy;
        $crecTotalPct = $totalLy > 0 ? (($totalTy - $totalLy) / $totalLy) * 100.0 : ($totalTy > 0 ? 100.0 : 0.0);

        return [
            'valores_mes' => $valoresMes,
            'total_ty' => round($totalTy, $decimales),
            'total_ly' => round($totalLy, $decimales),
            'dif_total' => round($difTotal, $decimales),
            'crec_total_pct' => round($crecTotalPct, 1),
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
