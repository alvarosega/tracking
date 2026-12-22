<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GetAvanceBpcClientesAction
{
    private const CACHE_TTL_SECS = 300;

    public const BPC_JERARQUIA2 = [
        'AIR FRESHENER',
        'DEODORANTS & FRAGANCES',
        'DEODORANTS & FRAGRANCES',
        'DEODORANTS & GROOMING',
        'DIRECT APPLICATIONS AND OTHERS',
        'DISHWASH',
        'FABRIC CLEANERS',
        'FABRIC SENSATIONS',
        'HAIR',
        'HOUSEHOLD CARE',
        'HOUSEHOLD CLEANING',
        'MASS SKIN CARE',
        'MASS SKIN CLEANSING',
        'ORAL (CATEGORY)',
        'SAVOURY',
        'SOLUTION WASH',
    ];

    /**
     * Calcula la cartera de clientes activos totales y paretos BPC por Cluster T.
     *
     * @param string|null $mesEvaluado
     * @param string|null $fechaCorte
     * @param array<string>|null $canales
     * @param array<string>|null $rutas
     * @param array<string>|null $clusters
     * @return array<string, mixed>
     */
    public function execute(
        ?string $mesEvaluado = null,
        ?string $fechaCorte = null,
        ?array $canales = null,
        ?array $rutas = null,
        ?array $clusters = null
    ): array {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        $mesEvaluado = $this->resolverMesEvaluado($mesEvaluado, $fechaCorte);

        $canalesKey = !empty($canales) ? implode(',', $canales) : 'ALL';
        $rutasKey = !empty($rutas) ? implode(',', $rutas) : 'ALL';
        $clustersKey = !empty($clusters) ? implode(',', $clusters) : 'ALL';
        $cacheKey = 'avance_bpc_clientes_v2_' . md5("{$mesEvaluado}_{$canalesKey}_{$rutasKey}_{$clustersKey}");

        return Cache::remember($cacheKey, self::CACHE_TTL_SECS, function () use ($mesEvaluado, $canales, $rutas, $clusters) {
            return $this->procesarClientes($mesEvaluado, $canales, $rutas, $clusters);
        });
    }

    private function resolverMesEvaluado(?string $mesEvaluado, ?string $fechaCorte): string
    {
        if ($mesEvaluado && preg_match('/^\d{4}-\d{2}/', trim($mesEvaluado), $m) === 1) {
            return $m[0];
        }
        if ($fechaCorte && preg_match('/^\d{4}-\d{2}/', trim($fechaCorte), $m) === 1) {
            return $m[0];
        }
        $maxFecha = DB::connection('supervisor')->table('fact_ventas')
            ->where('monto_final', '>', 0)
            ->where('fecha_norm', '!=', '1900-01-01')
            ->max('fecha_norm');

        return ($maxFecha && strlen((string) $maxFecha) >= 7) ? substr((string) $maxFecha, 0, 7) : date('Y-m');
    }

    private function procesarClientes(
        string $mesEvaluado,
        ?array $canales,
        ?array $rutas,
        ?array $clusters
    ): array {
        $cBase = Carbon::createFromFormat('Y-m-d', $mesEvaluado . '-01') ?: Carbon::now()->startOfMonth();

        $pLM  = $cBase->copy()->subMonth();
        $pLM1 = $cBase->copy()->subMonths(2);
        $pLM2 = $cBase->copy()->subMonths(3);
        $pLM3 = $cBase->copy()->subMonths(4);
        $pLM4 = $cBase->copy()->subMonths(5);
        $pLM5 = $cBase->copy()->subMonths(6);

        $kLM  = $pLM->format('Y-m');
        $kLM1 = $pLM1->format('Y-m');
        $kLM2 = $pLM2->format('Y-m');
        $kLM3 = $pLM3->format('Y-m');
        $kLM4 = $pLM4->format('Y-m');
        $kLM5 = $pLM5->format('Y-m');

        $minFechaVentana = $pLM5->copy()->startOfMonth()->format('Y-m-d');
        $maxFechaVentana = $pLM->copy()->endOfMonth()->format('Y-m-d');

        // Consulta única optimizada sobre fact_ventas (sin LEFT JOIN costoso sobre dim_rutas)
        $query = DB::connection('supervisor')->table('fact_ventas as fv')
            ->where('fv.fecha_norm', '>=', $minFechaVentana)
            ->where('fv.fecha_norm', '<=', $maxFechaVentana)
            ->where('fv.monto_final', '>', 0)
            ->where(function ($q): void {
                $q->whereNull('fv.revertida')
                  ->orWhereRaw("LOWER(TRIM(fv.revertida)) != 'si'");
            })
            ->whereIn(DB::raw("TRIM(UPPER(COALESCE(fv.jerarquia2, '')))"), self::BPC_JERARQUIA2);

        if (!empty($canales)) {
            $canalesVal = array_values(array_filter(
                array_map(fn ($c) => strtoupper(trim((string) $c)), $canales),
                fn ($c) => $c !== '' && !in_array($c, ['TODOS', 'TODAS'], true)
            ));
            if (!empty($canalesVal)) {
                $rutasDelCanal = DB::connection('supervisor')->table('dim_rutas')
                    ->whereIn(DB::raw("TRIM(UPPER(COALESCE(canal, '')))"), $canalesVal)
                    ->pluck('ruta')
                    ->map(fn ($r) => strtoupper(trim((string) $r)))
                    ->filter()
                    ->unique()
                    ->values()
                    ->toArray();

                $query->where(function ($q) use ($canalesVal, $rutasDelCanal): void {
                    if (!empty($rutasDelCanal)) {
                        $q->whereIn(DB::raw("TRIM(UPPER(COALESCE(fv.ruta, '')))"), $rutasDelCanal)
                          ->orWhereIn(DB::raw("TRIM(UPPER(COALESCE(fv.canal, '')))"), $canalesVal);
                    } else {
                        $q->whereIn(DB::raw("TRIM(UPPER(COALESCE(fv.canal, '')))"), $canalesVal);
                    }
                });
            }
        }

        if (!empty($rutas)) {
            $rutasVal = array_values(array_filter(
                array_map(fn ($r) => strtoupper(trim((string) $r)), $rutas),
                fn ($r) => $r !== '' && !in_array($r, ['TODAS', 'TODOS'], true)
            ));
            if (!empty($rutasVal)) {
                $query->whereIn(DB::raw("TRIM(UPPER(COALESCE(fv.ruta, '')))"), $rutasVal);
            }
        }

        if (!empty($clusters)) {
            $clustersVal = array_values(array_filter(
                array_map(fn ($cl) => strtoupper(trim((string) $cl)), $clusters),
                fn ($cl) => $cl !== '' && !in_array($cl, ['TODOS', 'TODAS'], true)
            ));
            if (!empty($clustersVal)) {
                $query->whereIn(DB::raw("TRIM(UPPER(COALESCE(NULLIF(TRIM(fv.cluster_t), ''), 'SIN CLUSTER')))"), $clustersVal);
            }
        }

        $filas = $query
            ->selectRaw("
                COALESCE(NULLIF(TRIM(fv.cluster_t), ''), 'SIN CLUSTER') AS cluster,
                DATE_FORMAT(fv.fecha_norm, '%Y-%m') AS anio_mes,
                fv.cliente_id,
                SUM(fv.monto_final) AS monto
            ")
            ->groupByRaw("COALESCE(NULLIF(TRIM(fv.cluster_t), ''), 'SIN CLUSTER'), DATE_FORMAT(fv.fecha_norm, '%Y-%m'), fv.cliente_id")
            ->get();

        // 1. Calcular volumen total 6M por (cluster, cliente_id) para identificar Paretos (Top 80%)
        $volClientePorCluster = [];
        $periodosClave = [$kLM5, $kLM4, $kLM3, $kLM2, $kLM1, $kLM];
        $clientesPorClusterMes = [];

        foreach ($filas as $r) {
            $cl = (string) $r->cluster;
            $mes = (string) $r->anio_mes;
            $cid = (int) $r->cliente_id;
            $monto = (float) ($r->monto ?? 0.0);

            if (!isset($volClientePorCluster[$cl])) {
                $volClientePorCluster[$cl] = [];
            }
            $volClientePorCluster[$cl][$cid] = ($volClientePorCluster[$cl][$cid] ?? 0.0) + $monto;

            if (!isset($clientesPorClusterMes[$cl])) {
                $clientesPorClusterMes[$cl] = array_fill_keys($periodosClave, []);
            }
            if (isset($clientesPorClusterMes[$cl][$mes])) {
                $clientesPorClusterMes[$cl][$mes][$cid] = true;
            }
        }

        $paretosCidsPorCluster = [];
        foreach ($volClientePorCluster as $cl => $mapaClientes) {
            arsort($mapaClientes, SORT_NUMERIC);
            $volCluster = array_sum($mapaClientes);
            $acumVol = 0.0;
            $cidsSet = [];
            foreach ($mapaClientes as $cid => $totCli) {
                $acumVol += $totCli;
                $cidsSet[(int) $cid] = true;
                if ($volCluster > 0 && ($acumVol / $volCluster) >= 0.80001) {
                    break;
                }
            }
            $paretosCidsPorCluster[$cl] = $cidsSet;
        }

        ksort($clientesPorClusterMes);

        $filasTotales = [];
        $filasParetos = [];

        $totTLm345 = 0; $totTLm2 = 0; $totTLm1 = 0; $totTLm = 0; $totTAcm3m = 0;
        $totPLm345 = 0; $totPLm2 = 0; $totPLm1 = 0; $totPLm = 0; $totPAcm3m = 0;

        foreach ($clientesPorClusterMes as $cl => $mesesMap) {
            // Totales
            $cLM5 = count($mesesMap[$kLM5] ?? []);
            $cLM4 = count($mesesMap[$kLM4] ?? []);
            $cLM3 = count($mesesMap[$kLM3] ?? []);
            $cLM345 = $cLM5 + $cLM4 + $cLM3;

            $cLM2 = count($mesesMap[$kLM2] ?? []);
            $cLM1 = count($mesesMap[$kLM1] ?? []);
            $cLM  = count($mesesMap[$kLM] ?? []);
            $cAcm3m = $cLM2 + $cLM1 + $cLM;

            $totTLm345 += $cLM345;
            $totTLm2   += $cLM2;
            $totTLm1   += $cLM1;
            $totTLm    += $cLM;
            $totTAcm3m += $cAcm3m;

            $filasTotales[] = [
                'cluster' => $cl,
                'lm_3_4_5' => $cLM345,
                'lm_2' => $cLM2,
                'lm_1' => $cLM1,
                'lm' => $cLM,
                'acm_3m' => $cAcm3m,
            ];

            // Paretos
            $paretoSet = $paretosCidsPorCluster[$cl] ?? [];
            $contarParetos = fn (array $cidsMap): int => count(array_intersect_key($cidsMap, $paretoSet));

            $pLM5C = $contarParetos($mesesMap[$kLM5] ?? []);
            $pLM4C = $contarParetos($mesesMap[$kLM4] ?? []);
            $pLM3C = $contarParetos($mesesMap[$kLM3] ?? []);
            $pLM345C = $pLM5C + $pLM4C + $pLM3C;

            $pLM2C = $contarParetos($mesesMap[$kLM2] ?? []);
            $pLM1C = $contarParetos($mesesMap[$kLM1] ?? []);
            $pLMC  = $contarParetos($mesesMap[$kLM] ?? []);
            $pAcm3mC = $pLM2C + $pLM1C + $pLMC;

            $totPLm345 += $pLM345C;
            $totPLm2   += $pLM2C;
            $totPLm1   += $pLM1C;
            $totPLm    += $pLMC;
            $totPAcm3m += $pAcm3mC;

            $filasParetos[] = [
                'cluster' => $cl,
                'lm_3_4_5' => $pLM345C,
                'lm_2' => $pLM2C,
                'lm_1' => $pLM1C,
                'lm' => $pLMC,
                'acm_3m' => $pAcm3mC,
            ];
        }

        $mesesAbr = [1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic'];
        $etiquetas = [
            'lm_3_4_5' => "{$mesesAbr[(int)$pLM5->format('n')]}-{$mesesAbr[(int)$pLM3->format('n')]}",
            'lm_2' => "{$mesesAbr[(int)$pLM2->format('n')]}-{$pLM2->format('y')}",
            'lm_1' => "{$mesesAbr[(int)$pLM1->format('n')]}-{$pLM1->format('y')}",
            'lm' => "{$mesesAbr[(int)$pLM->format('n')]}-{$pLM->format('y')}",
            'acm_3m' => "ACM 3M ({$mesesAbr[(int)$pLM2->format('n')]}-{$mesesAbr[(int)$pLM->format('n')]})",
        ];

        return [
            'mes_evaluado' => $mesEvaluado,
            'periodos' => [
                'lm' => $kLM,
                'lm_1' => $kLM1,
                'lm_2' => $kLM2,
                'lm_3' => $kLM3,
                'lm_4' => $kLM4,
                'lm_5' => $kLM5,
                'etiquetas' => $etiquetas,
            ],
            'tabla_totales' => [
                'titulo' => 'Cartera Clientes Activos Totales (BPC)',
                'filas' => $filasTotales,
                'totales' => [
                    'cluster' => 'TOTAL GENERAL',
                    'lm_3_4_5' => $totTLm345,
                    'lm_2' => $totTLm2,
                    'lm_1' => $totTLm1,
                    'lm' => $totTLm,
                    'acm_3m' => $totTAcm3m,
                ],
            ],
            'tabla_paretos' => [
                'titulo' => 'Cartera Clientes Activos Paretos (BPC)',
                'filas' => $filasParetos,
                'totales' => [
                    'cluster' => 'TOTAL GENERAL',
                    'lm_3_4_5' => $totPLm345,
                    'lm_2' => $totPLm2,
                    'lm_1' => $totPLm1,
                    'lm' => $totPLm,
                    'acm_3m' => $totPAcm3m,
                ],
            ],
        ];
    }
}
