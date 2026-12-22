<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GetAvanceBpcCatalogoAction
{
    private const CACHE_TTL_SECS = 1800;

    /**
     * Devuelve el catálogo de filtros disponible para el submódulo BPC.
     *
     * @return array{
     *     canales: array<string>,
     *     rutas: array<array{ruta: string, canal: string}>,
     *     clusters: array<string>,
     *     meses: array<string>,
     *     submodulos: array<string>,
     *     mes_evaluado_defecto: string,
     *     fecha_corte_defecto: string
     * }
     */
    public function execute(): array
    {
        return Cache::remember('avance_bpc_catalogo_filtros_v2', self::CACHE_TTL_SECS, function () {
            // 1. Canales únicos
            $canales = DB::connection('supervisor')
                ->table('dim_rutas')
                ->whereNotNull('canal')
                ->whereRaw("TRIM(canal) != ''")
                ->distinct()
                ->orderBy('canal')
                ->pluck('canal')
                ->map(fn ($c) => strtoupper(trim((string) $c)))
                ->filter(fn ($c) => $c !== '' && !is_numeric($c))
                ->unique()
                ->values()
                ->toArray();

            // 2. Rutas con Canal
            $rutasRows = DB::connection('supervisor')
                ->table('dim_rutas')
                ->whereNotNull('ruta')
                ->whereRaw("TRIM(ruta) != ''")
                ->select([
                    DB::raw("TRIM(UPPER(ruta)) as ruta"),
                    DB::raw("COALESCE(NULLIF(TRIM(UPPER(canal)), ''), 'SC') as canal"),
                ])
                ->orderBy('ruta')
                ->get();

            $rutas = $rutasRows->map(fn ($r) => [
                'ruta' => (string) $r->ruta,
                'canal' => is_numeric($r->canal) ? 'SC' : (string) $r->canal,
            ])->unique('ruta')->values()->toArray();

            // 3. Clusters T únicos desde fact_ventas
            $clusters = DB::connection('supervisor')
                ->table('fact_ventas')
                ->whereNotNull('cluster_t')
                ->whereRaw("TRIM(cluster_t) != ''")
                ->distinct()
                ->orderBy('cluster_t')
                ->pluck('cluster_t')
                ->map(fn ($cl) => trim((string) $cl))
                ->filter(fn ($cl) => $cl !== '')
                ->unique()
                ->values()
                ->toArray();

            // 4. Meses y fechas disponibles (sin 1900-01-01 y compatible con ONLY_FULL_GROUP_BY)
            $mesesRows = DB::connection('supervisor')
                ->table('fact_ventas')
                ->whereNotNull('fecha_norm')
                ->where('fecha_norm', '!=', '1900-01-01')
                ->selectRaw("DATE_FORMAT(fecha_norm, '%Y-%m') as anio_mes, CAST(MAX(fecha_norm) AS CHAR) as max_fecha")
                ->groupByRaw("DATE_FORMAT(fecha_norm, '%Y-%m')")
                ->orderByDesc('anio_mes')
                ->get();

            $meses = $mesesRows->pluck('anio_mes')
                ->map(fn ($m) => trim((string) $m))
                ->filter(fn ($m) => preg_match('/^\d{4}-\d{2}$/', $m) === 1)
                ->values()
                ->toArray();

            $maxFecha = $mesesRows->first()?->max_fecha ? (string) $mesesRows->first()->max_fecha : date('Y-m-d');
            $mesDefecto = $meses[0] ?? date('Y-m');

            return [
                'canales' => $canales,
                'rutas' => $rutas,
                'clusters' => $clusters,
                'meses' => $meses,
                'submodulos' => ['cant_clientes', 'sell_out'],
                'mes_evaluado_defecto' => $mesDefecto,
                'fecha_corte_defecto' => $maxFecha,
            ];
        });
    }
}
