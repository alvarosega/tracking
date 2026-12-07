<?php

declare(strict_types=1);

namespace App\Services\Avance;

use App\Services\GeoSpatialService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Calcula el Pareto geográfico de productos por cliente usando a todos los clientes vecinos
 * (de todos los canales) dentro de un radio configurable (por defecto 1,000 m = 1 km)
 * sobre el histórico de compras del mes anterior cerrado al corte evaluado.
 *
 * Ordenamiento (Penetración en la zona):
 *   1. Cantidad de clientes vecinos que compraron el producto (DESC)
 *   2. Unidades vendidas por esos vecinos (DESC)
 *   3. Monto total en Bs comprado por esos vecinos (DESC)
 *
 * Si el cliente no posee coordenadas válidas o no existen vecinos con compras en el radio,
 * aplica respaldo con el Pareto del mes anterior de su propia ruta (excluyendo al cliente).
 */
class ParetoGeograficoService
{
    public const RADIO_DEFAULT_METROS = 1000;

    /**
     * Paso de celda de la grilla espacial en grados (~1.11 km en latitud).
     */
    private const GRID_STEP = 0.01;

    /**
     * Caché en memoria por request de todos los clientes geocodificados de pan_ruteo.
     *
     * @var array{
     *   clientes: array<int, array<string, mixed>>,
     *   grid: array<string, array<int, int>>,
     *   por_ruta: array<string, array<int, int>>
     * }|null
     */
    private static ?array $geoIndex = null;

    /**
     * Caché en memoria por request de ventas agrupadas por cliente y producto del mes anterior.
     *
     * @var array<string, array{
     *   mes_ym: string,
     *   inicio: string,
     *   fin: string,
     *   por_cliente: array<int, array<string, array<string, mixed>>>,
     *   totales_cliente: array<int, array{monto: float, cantidad: int, skus: int}>
     * }>
     */
    private static array $ventasMesCache = [];

    /**
     * Caché en memoria por request de Pareto de respaldo por ruta y mes.
     *
     * @var array<string, array<string, array<string, mixed>>>
     */
    private static array $paretoRutaFallbackCache = [];

    /**
     * Calcula el mes anterior cerrado correspondiente a una fecha de corte.
     *
     * @return array{ym: string, inicio: string, fin: string, etiqueta: string}
     */
    public function resolverMesAnterior(string $fechaCorte): array
    {
        $corte = Carbon::parse($fechaCorte);
        $mesAnt = $corte->copy()->startOfMonth()->subMonth();

        $mesesEs = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
        ];
        $mesNombre = $mesesEs[(int) $mesAnt->month] ?? $mesAnt->format('M');

        return [
            'ym' => $mesAnt->format('Y-m'),
            'inicio' => $mesAnt->copy()->startOfMonth()->format('Y-m-d'),
            'fin' => $mesAnt->copy()->endOfMonth()->format('Y-m-d'),
            'etiqueta' => $mesNombre . ' ' . $mesAnt->format('Y'),
        ];
    }

    /**
     * Devuelve el catálogo geocodificado en memoria (todos los canales).
     *
     * @return array{
     *   clientes: array<int, array<string, mixed>>,
     *   grid: array<string, array<int, int>>,
     *   por_ruta: array<string, array<int, int>>
     * }
     */
    public function getGeoIndex(): array
    {
        if (self::$geoIndex !== null) {
            return self::$geoIndex;
        }

        $canalPorRuta = [];
        $dimRutasRows = DB::connection('supervisor')->table('dim_rutas')
            ->select([
                DB::raw("TRIM(UPPER(ruta)) as ruta"),
                DB::raw("TRIM(UPPER(COALESCE(canal, ''))) as canal"),
            ])
            ->get();
        foreach ($dimRutasRows as $dr) {
            $rKey = trim((string) ($dr->ruta ?? ''));
            $cVal = trim((string) ($dr->canal ?? ''));
            if ($rKey !== '' && $cVal !== '' && !is_numeric($cVal)) {
                $canalPorRuta[$rKey] = $cVal;
            }
        }

        $rows = DB::connection('supervisor')->table('pan_ruteo')
            ->where('cliente_id', '>', 0)
            ->select([
                'cliente_id',
                DB::raw("MAX(COALESCE(NULLIF(TRIM(cliente), ''), CONCAT('Cliente #', cliente_id))) as cliente"),
                DB::raw("MAX(COALESCE(NULLIF(TRIM(UPPER(ruta)), ''), 'SIN RUTA')) as ruta"),
                DB::raw("COALESCE(MAX(NULLIF(TRIM(dia_norm), '')), MAX(NULLIF(TRIM(dia), '')), 'Sin Día') as dia_visita"),
                DB::raw("MAX(COALESCE(NULLIF(TRIM(vendedor), ''), 'No Asignado')) as vendedor"),
                DB::raw("MAX(COALESCE(NULLIF(TRIM(UPPER(estado)), ''), 'ACTIVO')) as estado"),
                DB::raw("AVG(CASE WHEN latitud IS NOT NULL AND latitud != 0 THEN CAST(latitud AS DECIMAL(11,7)) ELSE NULL END) as latitud"),
                DB::raw("AVG(CASE WHEN longitud IS NOT NULL AND longitud != 0 THEN CAST(longitud AS DECIMAL(11,7)) ELSE NULL END) as longitud"),
            ])
            ->groupBy('cliente_id')
            ->get();

        $clientes = [];
        $grid = [];
        $porRuta = [];

        foreach ($rows as $row) {
            $cid = (int) $row->cliente_id;
            if ($cid <= 0) {
                continue;
            }

            $lat = $row->latitud !== null ? (float) $row->latitud : null;
            $lng = $row->longitud !== null ? (float) $row->longitud : null;
            $geoValido = GeoSpatialService::isValidCoordinates($lat, $lng);

            $ruta = strtoupper(trim((string) ($row->ruta ?? 'SIN RUTA')));
            $rutaFinal = $ruta !== '' ? $ruta : 'SIN RUTA';
            $canal = $canalPorRuta[$rutaFinal] ?? 'SC';
            $dia = ucfirst(strtolower(trim((string) ($row->dia_visita ?? 'Sin Día'))));

            $clientes[$cid] = [
                'cliente_id' => $cid,
                'cliente' => trim((string) ($row->cliente ?? "Cliente #{$cid}")),
                'ruta' => $rutaFinal,
                'canal' => $canal,
                'dia_visita' => $dia !== '' ? $dia : 'Sin Día',
                'vendedor' => trim((string) ($row->vendedor ?? 'No Asignado')),
                'estado' => strtoupper(trim((string) ($row->estado ?? 'ACTIVO'))),
                'latitud' => $geoValido ? round((float) $lat, 7) : null,
                'longitud' => $geoValido ? round((float) $lng, 7) : null,
                'geo_valido' => $geoValido,
            ];

            $porRuta[$clientes[$cid]['ruta']][] = $cid;

            if ($geoValido) {
                $cellKey = $this->cellKey((float) $lat, (float) $lng);
                $grid[$cellKey][] = $cid;
            }
        }

        self::$geoIndex = [
            'clientes' => $clientes,
            'grid' => $grid,
            'por_ruta' => $porRuta,
        ];

        return self::$geoIndex;
    }

    /**
     * Devuelve las ventas del mes anterior agrupadas por cliente y producto (todos los canales).
     *
     * @return array{
     *   mes_ym: string,
     *   inicio: string,
     *   fin: string,
     *   por_cliente: array<int, array<string, array<string, mixed>>>,
     *   totales_cliente: array<int, array{monto: float, cantidad: int, skus: int}>
     * }
     */
    public function getVentasMesAnterior(string $fechaCorte): array
    {
        $mesInfo = $this->resolverMesAnterior($fechaCorte);
        $ym = $mesInfo['ym'];

        if (isset(self::$ventasMesCache[$ym])) {
            return self::$ventasMesCache[$ym];
        }

        $rows = DB::connection('supervisor')->table('fact_ventas')
            ->where('fecha_norm', '>=', $mesInfo['inicio'])
            ->where('fecha_norm', '<=', $mesInfo['fin'])
            ->where('cliente_id', '>', 0)
            ->where('monto_final', '!=', 0)
            ->where(function ($q): void {
                $q->whereNull('revertida')->orWhere('revertida', '!=', 'Si');
            })
            ->select([
                'cliente_id',
                'codigo',
                'producto',
                DB::raw("MAX(COALESCE(categoria, '')) as categoria"),
                DB::raw("MAX(COALESCE(jerarquia1, '')) as jerarquia1"),
                DB::raw("SUM(COALESCE(cantidad, 0)) as total_cantidad"),
                DB::raw("SUM(COALESCE(monto_final, 0.0)) as total_monto"),
                DB::raw("COUNT(DISTINCT fecha_norm) as frecuencia"),
            ])
            ->groupBy('cliente_id', 'codigo', 'producto')
            ->get();

        $porCliente = [];
        $totalesCliente = [];

        foreach ($rows as $r) {
            $cid = (int) $r->cliente_id;
            if ($cid <= 0) {
                continue;
            }

            $cod = trim((string) ($r->codigo ?? ''));
            $prodNom = trim((string) ($r->producto ?? ''));
            $pKey = $prodNom !== '' ? mb_strtoupper($prodNom) : mb_strtoupper($cod);
            if ($pKey === '') {
                continue;
            }

            $cant = (int) ($r->total_cantidad ?? 0);
            $monto = (float) ($r->total_monto ?? 0.0);
            $freq = (int) ($r->frecuencia ?? 0);

            if ($cant <= 0 && $monto <= 0.0) {
                continue;
            }

            if (!isset($porCliente[$cid][$pKey])) {
                $porCliente[$cid][$pKey] = [
                    'pKey' => $pKey,
                    'producto' => $prodNom !== '' ? $prodNom : ($cod !== '' ? $cod : 'Sin descripción'),
                    'codigo' => $cod,
                    'categoria' => trim((string) ($r->categoria ?? '')),
                    'jerarquia1' => trim((string) ($r->jerarquia1 ?? '')),
                    'cantidad' => 0,
                    'monto' => 0.0,
                    'frecuencia' => 0,
                    'precio' => 0.0,
                ];
            }

            $porCliente[$cid][$pKey]['cantidad'] += $cant;
            $porCliente[$cid][$pKey]['monto'] += $monto;
            $porCliente[$cid][$pKey]['frecuencia'] += $freq;

            if ($porCliente[$cid][$pKey]['cantidad'] > 0 && $porCliente[$cid][$pKey]['monto'] > 0) {
                $porCliente[$cid][$pKey]['precio'] = round(
                    $porCliente[$cid][$pKey]['monto'] / $porCliente[$cid][$pKey]['cantidad'],
                    2
                );
            }
        }

        foreach ($porCliente as $cid => $prods) {
            $sumMonto = 0.0;
            $sumCant = 0;
            foreach ($prods as $p) {
                $sumMonto += (float) $p['monto'];
                $sumCant += (int) $p['cantidad'];
            }
            $totalesCliente[$cid] = [
                'monto' => round($sumMonto, 2),
                'cantidad' => $sumCant,
                'skus' => count($prods),
            ];
        }

        self::$ventasMesCache[$ym] = [
            'mes_ym' => $ym,
            'inicio' => $mesInfo['inicio'],
            'fin' => $mesInfo['fin'],
            'por_cliente' => $porCliente,
            'totales_cliente' => $totalesCliente,
        ];

        return self::$ventasMesCache[$ym];
    }

    /**
     * Obtiene el Pareto de Infaltables para un cliente específico:
     *   1) Todos los vecinos de todos los canales dentro de $radioMetros (excluyendo al propio cliente)
     *      usando las compras del mes anterior cerrado.
     *   2) Si no tiene GPS válido o no hay vecinos con compras en el radio, usa como respaldo el
     *      Pareto del mes anterior de toda su ruta (excluyendo al cliente).
     *
     * @return array{
     *   origen: string,
     *   radio_metros: int,
     *   mes_anterior: array{ym: string, inicio: string, fin: string, etiqueta: string},
     *   cliente_geo: array<string, mixed>|null,
     *   vecinos_total: int,
     *   vecinos_con_compra: int,
     *   vecinos: array<int, array<string, mixed>>,
     *   canales_resumen: array<int, array{canal: string, total: int, con_compra: int, monto_bs: float}>,
     *   pareto: array<string, array<string, mixed>>
     * }
     */
    public function obtenerParetoCliente(
        int $clienteId,
        string $fechaCorte,
        ?string $rutaFallback = null,
        int $radioMetros = self::RADIO_DEFAULT_METROS,
        bool $incluirDetalleVecinos = false
    ): array {
        $radioMetros = max(100, min(10000, $radioMetros));
        $mesInfo = $this->resolverMesAnterior($fechaCorte);
        $geo = $this->getGeoIndex();
        $ventas = $this->getVentasMesAnterior($fechaCorte);

        $cliGeo = $geo['clientes'][$clienteId] ?? null;
        $rutaRespaldo = strtoupper(trim((string) ($rutaFallback ?? ($cliGeo['ruta'] ?? ''))));

        $vecinosDetalle = [];
        $vecinosTotal = 0;
        $vecinosConCompra = 0;
        $canalesMap = [];
        $paretoMap = [];

        if ($cliGeo !== null && !empty($cliGeo['geo_valido'])) {
            $lat0 = (float) $cliGeo['latitud'];
            $lng0 = (float) $cliGeo['longitud'];

            $cLat0 = (int) floor($lat0 / self::GRID_STEP);
            $cLng0 = (int) floor($lng0 / self::GRID_STEP);

            $spanLat = (int) ceil(($radioMetros / 111000.0) / self::GRID_STEP);
            $cosLat = max(0.15, cos(deg2rad($lat0)));
            $spanLng = (int) ceil(($radioMetros / (111000.0 * $cosLat)) / self::GRID_STEP);

            for ($dLat = -$spanLat; $dLat <= $spanLat; $dLat++) {
                for ($dLng = -$spanLng; $dLng <= $spanLng; $dLng++) {
                    $cellKey = ($cLat0 + $dLat) . ':' . ($cLng0 + $dLng);
                    if (!isset($geo['grid'][$cellKey])) {
                        continue;
                    }
                    foreach ($geo['grid'][$cellKey] as $candId) {
                        if ($candId === $clienteId) {
                            continue;
                        }
                        $cand = $geo['clientes'][$candId];
                        $dist = GeoSpatialService::haversine(
                            $lat0,
                            $lng0,
                            (float) $cand['latitud'],
                            (float) $cand['longitud']
                        );
                        if ($dist > $radioMetros) {
                            continue;
                        }

                        $vecinosTotal++;
                        $prodsVecino = $ventas['por_cliente'][$candId] ?? null;
                        $totVecino = $ventas['totales_cliente'][$candId] ?? ['monto' => 0.0, 'cantidad' => 0, 'skus' => 0];
                        $compro = !empty($prodsVecino);
                        if ($compro) {
                            $vecinosConCompra++;
                        }

                        $canalV = $cand['canal'] ?: 'SC';
                        if (!isset($canalesMap[$canalV])) {
                            $canalesMap[$canalV] = [
                                'canal' => $canalV,
                                'total' => 0,
                                'con_compra' => 0,
                                'monto_bs' => 0.0,
                            ];
                        }
                        $canalesMap[$canalV]['total']++;
                        if ($compro) {
                            $canalesMap[$canalV]['con_compra']++;
                            $canalesMap[$canalV]['monto_bs'] += (float) $totVecino['monto'];
                        }

                        if ($incluirDetalleVecinos) {
                            $prodsCantMap = [];
                            if ($compro) {
                                foreach ($prodsVecino as $pkV => $pInfoV) {
                                    $prodsCantMap[(string) $pkV] = (int) ($pInfoV['cantidad'] ?? 0);
                                }
                            }
                            $vecinosDetalle[] = [
                                'cliente_id' => $candId,
                                'cliente' => $cand['cliente'],
                                'ruta' => $cand['ruta'],
                                'canal' => $canalV,
                                'dia_visita' => $cand['dia_visita'],
                                'vendedor' => $cand['vendedor'],
                                'latitud' => $cand['latitud'],
                                'longitud' => $cand['longitud'],
                                'distancia_m' => round($dist, 1),
                                'compro_mes_anterior' => $compro,
                                'monto_mes_anterior' => round((float) $totVecino['monto'], 2),
                                'cantidad_mes_anterior' => (int) $totVecino['cantidad'],
                                'skus_mes_anterior' => (int) $totVecino['skus'],
                                'productos_keys' => $compro ? array_keys($prodsVecino) : [],
                                'productos_cantidades' => $prodsCantMap,
                            ];
                        }

                        if (!$compro) {
                            continue;
                        }

                        foreach ($prodsVecino as $pKey => $pInfo) {
                            if (!isset($paretoMap[$pKey])) {
                                $paretoMap[$pKey] = [
                                    'pKey' => $pKey,
                                    'producto' => $pInfo['producto'],
                                    'codigo' => $pInfo['codigo'],
                                    'categoria' => $pInfo['categoria'],
                                    'jerarquia1' => $pInfo['jerarquia1'],
                                    'clientes_count' => 0,
                                    'total_cantidad' => 0,
                                    'total_monto' => 0.0,
                                    'frecuencia' => 0,
                                    'precio' => 0.0,
                                    'canales' => [],
                                ];
                            }
                            $paretoMap[$pKey]['clientes_count']++;
                            $paretoMap[$pKey]['total_cantidad'] += (int) $pInfo['cantidad'];
                            $paretoMap[$pKey]['total_monto'] += (float) $pInfo['monto'];
                            $paretoMap[$pKey]['frecuencia'] += (int) $pInfo['frecuencia'];
                            $paretoMap[$pKey]['canales'][$canalV] = ($paretoMap[$pKey]['canales'][$canalV] ?? 0) + 1;
                        }
                    }
                }
            }
        }

        $origen = 'PARETO_RADIO';
        if (empty($paretoMap)) {
            $origen = ($cliGeo === null || empty($cliGeo['geo_valido']))
                ? 'PARETO_RUTA_SIN_GPS'
                : 'PARETO_RUTA_SIN_VECINOS';
            if ($rutaRespaldo !== '') {
                $paretoMap = $this->obtenerParetoRutaRespaldo($rutaRespaldo, $fechaCorte, $clienteId);
            }
        }

        $paretoOrdenado = $this->finalizarYOrdenarPareto(
            $paretoMap,
            $origen === 'PARETO_RADIO' ? $vecinosConCompra : max(1, count($geo['por_ruta'][$rutaRespaldo] ?? []))
        );

        if ($incluirDetalleVecinos) {
            usort($vecinosDetalle, static fn ($a, $b) => $a['distancia_m'] <=> $b['distancia_m']);
        }

        $canalesResumen = array_values(array_map(static function ($c) {
            $c['monto_bs'] = round((float) $c['monto_bs'], 2);
            return $c;
        }, $canalesMap));
        usort($canalesResumen, static fn ($a, $b) => $b['con_compra'] <=> $a['con_compra'] ?: $b['total'] <=> $a['total']);

        return [
            'origen' => $origen,
            'radio_metros' => $radioMetros,
            'mes_anterior' => $mesInfo,
            'cliente_geo' => $cliGeo,
            'vecinos_total' => $vecinosTotal,
            'vecinos_con_compra' => $vecinosConCompra,
            'vecinos' => $vecinosDetalle,
            'canales_resumen' => $canalesResumen,
            'pareto' => $paretoOrdenado,
        ];
    }

    /**
     * Construye el Pareto de respaldo de toda la ruta en el mes anterior cerrado (excluyendo al cliente).
     *
     * @return array<string, array<string, mixed>>
     */
    private function obtenerParetoRutaRespaldo(string $rutaClean, string $fechaCorte, int $excluirClienteId): array
    {
        $ventas = $this->getVentasMesAnterior($fechaCorte);
        $geo = $this->getGeoIndex();
        $cacheKey = $ventas['mes_ym'] . '|' . $rutaClean;

        if (!isset(self::$paretoRutaFallbackCache[$cacheKey])) {
            $cidsRuta = $geo['por_ruta'][$rutaClean] ?? [];
            $base = [];
            foreach ($cidsRuta as $cid) {
                $prods = $ventas['por_cliente'][$cid] ?? null;
                if (empty($prods)) {
                    continue;
                }
                $canal = $geo['clientes'][$cid]['canal'] ?? 'SC';
                foreach ($prods as $pKey => $pInfo) {
                    if (!isset($base[$pKey])) {
                        $base[$pKey] = [
                            'pKey' => $pKey,
                            'producto' => $pInfo['producto'],
                            'codigo' => $pInfo['codigo'],
                            'categoria' => $pInfo['categoria'],
                            'jerarquia1' => $pInfo['jerarquia1'],
                            'clientes_ids' => [],
                            'total_cantidad' => 0,
                            'total_monto' => 0.0,
                            'frecuencia' => 0,
                            'canales' => [],
                        ];
                    }
                    $base[$pKey]['clientes_ids'][$cid] = [
                        'cantidad' => (int) $pInfo['cantidad'],
                        'monto' => (float) $pInfo['monto'],
                        'frecuencia' => (int) $pInfo['frecuencia'],
                        'canal' => $canal,
                    ];
                    $base[$pKey]['total_cantidad'] += (int) $pInfo['cantidad'];
                    $base[$pKey]['total_monto'] += (float) $pInfo['monto'];
                    $base[$pKey]['frecuencia'] += (int) $pInfo['frecuencia'];
                    $base[$pKey]['canales'][$canal] = ($base[$pKey]['canales'][$canal] ?? 0) + 1;
                }
            }
            self::$paretoRutaFallbackCache[$cacheKey] = $base;
        }

        $resultado = [];
        foreach (self::$paretoRutaFallbackCache[$cacheKey] as $pKey => $item) {
            $clientesCount = count($item['clientes_ids']);
            $totCant = (int) $item['total_cantidad'];
            $totMonto = (float) $item['total_monto'];
            $freq = (int) $item['frecuencia'];
            $canales = $item['canales'];

            if (isset($item['clientes_ids'][$excluirClienteId])) {
                $excl = $item['clientes_ids'][$excluirClienteId];
                $clientesCount--;
                $totCant -= (int) $excl['cantidad'];
                $totMonto -= (float) $excl['monto'];
                $freq -= (int) $excl['frecuencia'];
                $cEx = $excl['canal'];
                if (isset($canales[$cEx])) {
                    $canales[$cEx]--;
                    if ($canales[$cEx] <= 0) {
                        unset($canales[$cEx]);
                    }
                }
            }

            if ($clientesCount <= 0) {
                continue;
            }

            $resultado[$pKey] = [
                'pKey' => $pKey,
                'producto' => $item['producto'],
                'codigo' => $item['codigo'],
                'categoria' => $item['categoria'],
                'jerarquia1' => $item['jerarquia1'],
                'clientes_count' => $clientesCount,
                'total_cantidad' => max(0, $totCant),
                'total_monto' => max(0.0, $totMonto),
                'frecuencia' => max(0, $freq),
                'precio' => 0.0,
                'canales' => $canales,
            ];
        }

        return $resultado;
    }

    /**
     * Calcula precios, penetración, peso acumulado y ordena por penetración en la zona:
     * clientes_count DESC -> total_cantidad DESC -> total_monto DESC.
     *
     * @param array<string, array<string, mixed>> $paretoMap
     * @return array<string, array<string, mixed>>
     */
    private function finalizarYOrdenarPareto(array $paretoMap, int $baseClientesCompradores): array
    {
        if (empty($paretoMap)) {
            return [];
        }

        $totalMontoGlobal = 0.0;
        foreach ($paretoMap as &$item) {
            $cant = (int) ($item['total_cantidad'] ?? 0);
            $monto = (float) ($item['total_monto'] ?? 0.0);
            $item['total_monto'] = round($monto, 2);
            $item['precio'] = ($cant > 0 && $monto > 0.0) ? round($monto / $cant, 2) : 0.0;
            $item['pct_penetracion'] = $baseClientesCompradores > 0
                ? round(((int) $item['clientes_count'] / $baseClientesCompradores) * 100.0, 1)
                : 0.0;
            $totalMontoGlobal += $item['total_monto'];
        }
        unset($item);

        uasort($paretoMap, static function ($a, $b): int {
            if ($a['clientes_count'] !== $b['clientes_count']) {
                return $b['clientes_count'] <=> $a['clientes_count'];
            }
            if ($a['total_cantidad'] !== $b['total_cantidad']) {
                return $b['total_cantidad'] <=> $a['total_cantidad'];
            }
            return $b['total_monto'] <=> $a['total_monto'];
        });

        $rank = 0;
        $acumMonto = 0.0;
        foreach ($paretoMap as &$item) {
            $rank++;
            $acumMonto += (float) $item['total_monto'];
            $item['rank'] = $rank;
            $item['pct_monto'] = $totalMontoGlobal > 0 ? round(($item['total_monto'] / $totalMontoGlobal) * 100.0, 2) : 0.0;
            $item['pct_monto_acum'] = $totalMontoGlobal > 0 ? round(($acumMonto / $totalMontoGlobal) * 100.0, 1) : 0.0;
        }
        unset($item);

        return $paretoMap;
    }

    private function cellKey(float $lat, float $lng): string
    {
        return ((int) floor($lat / self::GRID_STEP)) . ':' . ((int) floor($lng / self::GRID_STEP));
    }
}
