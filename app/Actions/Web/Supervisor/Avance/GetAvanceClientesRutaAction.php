<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use App\Services\Avance\ParetoGeograficoService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GetAvanceClientesRutaAction
{
    use AvanceMetricHelpersTrait;

    private readonly ParetoGeograficoService $paretoGeoService;

    public function __construct(?ParetoGeograficoService $paretoGeoService = null)
    {
        $this->paretoGeoService = $paretoGeoService ?? app(ParetoGeograficoService::class);
    }

    /**
     * Obtiene el desglose auditado de una ruta: por clientes individuales y ventas por día acumuladas.
     *
     * @param string $ruta
     * @param string $kpiClave
     * @param string $fechaInicio
     * @param string $fechaCorte
     * @return array{
     *     ruta: string,
     *     kpi: string,
     *     fecha_inicio: string,
     *     fecha_corte: string,
     *     clientes: array<int, array<string, mixed>>,
     *     por_dia: array<int, array<string, mixed>>,
     *     resumen: array<string, mixed>
     * }
     */
    public function execute(
        string $ruta,
        string $kpiClave = 'vol_general',
        ?string $fechaInicio = null,
        ?string $fechaCorte = null,
        bool $omitirUnitarios3m = false,
        int $mesesHistorico = 3,
        int $frecuenciaMinima = 1,
        int $cantidadMinima = 1,
        ?string $vendedor = null,
        string $modoAgrupacion = 'ruta'
    ): array {
        $rutaClean = strtoupper(trim($ruta));
        $vendedorClean = trim((string) preg_replace('/\s+/', ' ', (string) ($vendedor ?? '')));
        $esVolumen = in_array($kpiClave, ['vol_general', 'vol_seda', 'vol_clinical'], true);
        $porVendedor = ($esVolumen && strtolower(trim($modoAgrupacion)) === 'vendedor' && $vendedorClean !== '');
        $vendedorNormObjetivo = $porVendedor ? $this->normalizarVendedor($vendedorClean) : '';
        if ($porVendedor && $vendedorNormObjetivo === '') {
            $vendedorNormObjetivo = 'sin asignar';
        }
        $mesesHistorico = max(1, min(8, $mesesHistorico));
        $frecuenciaMinima = max(1, $frecuenciaMinima);
        $cantidadMinima = $cantidadMinima > 1 ? $cantidadMinima : ($omitirUnitarios3m ? 2 : ($kpiClave === 'cob_core' ? 4 : 1));

        @ini_set('memory_limit', '512M');

        if (!$fechaCorte) {
            $maxFecha = DB::connection('supervisor')->table('fact_ventas')->where('monto_final', '>', 0)->max('fecha_norm');
            $fechaCorte = $maxFecha ?: date('Y-m-d');
        }
        $carbonCorte = Carbon::parse($fechaCorte);
        if (!$fechaInicio || Carbon::parse($fechaInicio)->format('Y-m') !== $carbonCorte->format('Y-m')) {
            $fechaInicio = $carbonCorte->copy()->startOfMonth()->format('Y-m-d');
        }

        $mesesCerrados = $this->obtenerMesesCerrados($carbonCorte, $mesesHistorico);
        $cantMesesEval = max(1, count($mesesCerrados));
        $ocurrenciasDiasMes = $this->calcularOcurrenciasDiasSemana($fechaInicio, $fechaCorte);

        // Obtener canal oficial de la ruta desde dim_rutas para aplicar umbrales de cobertura
        $canalRuta = 'SC';
        if (!$porVendedor && $rutaClean !== '') {
            $dimRuta = DB::connection('supervisor')->table('dim_rutas')
                ->where(DB::raw("TRIM(UPPER(ruta))"), $rutaClean)
                ->first();
            $canalRuta = ($dimRuta && !empty($dimRuta->canal) && !is_numeric($dimRuta->canal))
                ? strtoupper(trim((string) $dimRuta->canal))
                : 'SC';
        }
        $reglaCoberturaRuta = $this->obtenerUmbralCoberturaCanal($canalRuta, $rutaClean);

        // 1. Cartera Oficial desde pan_ruteo (solo para KPIs de Cobertura; en KPI Volumen NO se toma en cuenta pan_ruteo)
        $cartera = [];
        if (!$esVolumen) {
            $filasCartera = DB::connection('supervisor')->table('pan_ruteo')
                ->where(DB::raw("TRIM(UPPER(ruta))"), $rutaClean)
                ->where('cliente_id', '>', 0)
                ->where(function ($q): void {
                    $q->whereNull('estado')
                      ->orWhereIn(DB::raw("UPPER(TRIM(estado))"), ['ACTIVO', 'ACTIVA', 'VIGENTE']);
                })
                ->select([
                    'cliente_id',
                    DB::raw("MAX(COALESCE(NULLIF(TRIM(cliente), ''), CONCAT('Cliente #', cliente_id))) as cliente"),
                    DB::raw("MAX(COALESCE(NULLIF(TRIM(vendedor), ''), 'No Asignado')) as vendedor_ruteo"),
                    DB::raw("COALESCE(MAX(NULLIF(TRIM(dia_norm), '')), MAX(NULLIF(TRIM(dia), '')), 'Sin Día') as dia_visita"),
                ])
                ->groupBy('cliente_id')
                ->get();

            foreach ($filasCartera as $fc) {
                $cid = (int) $fc->cliente_id;
                $diaNorm = ucfirst(strtolower((string) $fc->dia_visita));
                $cartera[$cid] = [
                    'cliente_id' => $cid,
                    'cliente' => $fc->cliente,
                    'vendedor_ruteo' => $fc->vendedor_ruteo,
                    'dia' => $diaNorm ?: 'Sin Día',
                    'dia_visita' => $diaNorm ?: 'Sin Día',
                    'monto' => 0.0,
                    'cantidad' => 0,
                    'vendedores_factura' => [],
                    'rutas_factura' => [],
                    'fechas_compra' => [],
                ];
            }
        }

        $carteraClientIds = array_values(array_filter(array_keys($cartera), fn ($id) => is_numeric($id) && (int) $id > 0));

        // 2. Ventas registradas en fact_ventas (por vendedor o por ruta, sin pan_ruteo para Volumen)
        $ventasRutaQuery = DB::connection('supervisor')->table('fact_ventas')
            ->where('fecha_norm', '>=', $fechaInicio)
            ->where('fecha_norm', '<=', $fechaCorte)
            ->where('monto_final', '!=', 0)
            ->where(function ($q): void {
                $q->whereNull('revertida')->orWhere('revertida', '!=', 'Si');
            });

        if (!$porVendedor) {
            if ($rutaClean === 'SIN RUTA') {
                $ventasRutaQuery->where(function ($q): void {
                    $q->whereNull('ruta')
                      ->orWhere(DB::raw("TRIM(ruta)"), '')
                      ->orWhere(DB::raw("TRIM(UPPER(ruta))"), 'SIN RUTA');
                });
            } else {
                $ventasRutaQuery->where(DB::raw("TRIM(UPPER(ruta))"), $rutaClean);
            }
        }

        $ventasRuta = $ventasRutaQuery
            ->select([
                'cliente_id',
                DB::raw("COALESCE(NULLIF(TRIM(cliente), ''), 'CLIENTE S/N') as cliente_factura"),
                DB::raw("COALESCE(NULLIF(TRIM(UPPER(ruta)), ''), 'SIN RUTA') as ruta_factura"),
                DB::raw("CAST(fecha_norm AS CHAR) as fecha"),
                DB::raw("COALESCE(NULLIF(TRIM(nro_factura), ''), 'S/F') as nro_factura"),
                DB::raw("TRIM(codigo) as codigo"),
                DB::raw("COALESCE(producto, 'Sin descripción') as producto"),
                DB::raw("LOWER(TRIM(COALESCE(jerarquia3, ''))) as jerarquia3"),
                DB::raw("UPPER(TRIM(COALESCE(categoria, ''))) as categoria"),
                DB::raw("COALESCE(cantidad, 0) as cantidad"),
                DB::raw("COALESCE(monto_final, 0.0) as monto_final"),
                DB::raw("COALESCE(NULLIF(TRIM(vendedor), ''), 'Sin Asignar') as vendedor_factura"),
            ])
            ->orderBy('fecha_norm', 'asc')
            ->get();

        if ($porVendedor) {
            $ventasRuta = $ventasRuta->filter(function ($v) use ($vendedorNormObjetivo): bool {
                $vNorm = $this->normalizarVendedor((string) ($v->vendedor_factura ?? ''));
                if ($vNorm === '') {
                    $vNorm = 'sin asignar';
                }
                return $vNorm === $vendedorNormObjetivo;
            })->values();
        }

        $diasSemanaEs = [
            1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves',
            5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo',
        ];

        $comprasPorCliente = [];
        $diasAcum = [];
        $itemsVolumenMap = [];
        $mtdClienteProdsMap = [];
        $mtdClienteCodMap = [];
        $rutasFacturadasSet = [];

        foreach ($ventasRuta as $v) {
            $cid = (int) ($v->cliente_id ?: 0);
            if ($cid === 0) {
                $cid = -1 * (abs(crc32((string) $v->cliente_factura)) ?: 1);
            }

            $prod = (string) $v->producto;
            $j3 = (string) $v->jerarquia3;
            $cod = (string) $v->codigo;
            $cat = (string) $v->categoria;

            if ($this->aplicaTransaccion($kpiClave, $prod, $j3, $cod, $cat)) {
                $rFact = (string) ($v->ruta_factura ?? 'SIN RUTA');
                $vFactClean = trim((string) preg_replace('/\s+/', ' ', (string) ($v->vendedor_factura ?? 'Sin Asignar')));
                if ($rFact !== '') {
                    $rutasFacturadasSet[$rFact] = true;
                }

                if (!isset($cartera[$cid])) {
                    $cartera[$cid] = [
                        'cliente_id' => $cid,
                        'cliente' => $v->cliente_factura ?: "Cliente #{$cid}",
                        'vendedor_ruteo' => $vFactClean ?: 'Sin Asignar',
                        'dia' => 'Sin Día',
                        'dia_visita' => 'Sin Día',
                        'monto' => 0.0,
                        'cantidad' => 0,
                        'vendedores_factura' => [],
                        'rutas_factura' => [],
                        'fechas_compra' => [],
                    ];
                }

                $mVal = (float) $v->monto_final;
                $cVal = (int) $v->cantidad;
                $fVal = (string) $v->fecha;

                $comprasPorCliente[$cid][] = [$fVal, $mVal];

                $cartera[$cid]['monto'] += $mVal;
                $cartera[$cid]['cantidad'] += $cVal;
                $cartera[$cid]['fechas_compra'][$fVal] = true;
                if ($rFact !== '') {
                    $cartera[$cid]['rutas_factura'][$rFact] = true;
                }
                if ($vFactClean !== '' && $vFactClean !== 'Sin Asignar') {
                    $cartera[$cid]['vendedores_factura'][$vFactClean] = true;
                }

                // Agrupación MTD por Cliente y SKU para cálculo de match sugerido
                $vProdNombre = trim((string) $v->producto);
                $vKey = $vProdNombre !== '' ? mb_strtoupper($vProdNombre) : trim((string) $v->codigo);
                $vCod = trim((string) $v->codigo);

                if (!isset($mtdClienteProdsMap[$cid][$vKey])) {
                    $mtdClienteProdsMap[$cid][$vKey] = ['monto' => 0.0, 'cantidad' => 0];
                }
                $mtdClienteProdsMap[$cid][$vKey]['monto'] += $mVal;
                $mtdClienteProdsMap[$cid][$vKey]['cantidad'] += $cVal;

                if ($vCod !== '') {
                    if (!isset($mtdClienteCodMap[$cid][$vCod])) {
                        $mtdClienteCodMap[$cid][$vCod] = ['monto' => 0.0, 'cantidad' => 0];
                    }
                    $mtdClienteCodMap[$cid][$vCod]['monto'] += $mVal;
                    $mtdClienteCodMap[$cid][$vCod]['cantidad'] += $cVal;
                }

                // Agrupación por Día
                if (!isset($diasAcum[$fVal])) {
                    try {
                        $dt = Carbon::parse($fVal);
                        $diaNombre = $diasSemanaEs[$dt->dayOfWeekIso] ?? 'Otro';
                    } catch (\Throwable) {
                        $diaNombre = 'Otro';
                    }

                    $diasAcum[$fVal] = [
                        'fecha' => $fVal,
                        'dia_semana' => $diaNombre,
                        'venta_total' => 0.0,
                        'cantidad_total' => 0,
                        'clientes_map' => [],
                    ];
                }

                $diasAcum[$fVal]['venta_total'] += $mVal;
                $diasAcum[$fVal]['cantidad_total'] += $cVal;

                if (!isset($diasAcum[$fVal]['clientes_map'][$cid])) {
                    $diasAcum[$fVal]['clientes_map'][$cid] = [
                        'cliente_id' => $cid,
                        'cliente' => $cartera[$cid]['cliente'],
                        'vendedor' => $vFactClean,
                        'rutas' => [],
                        'dia_visita' => $cartera[$cid]['dia'],
                        'monto' => 0.0,
                        'cantidad' => 0,
                        'facturas' => [],
                    ];
                }
                if ($rFact !== '') {
                    $diasAcum[$fVal]['clientes_map'][$cid]['rutas'][$rFact] = true;
                }
                $diasAcum[$fVal]['clientes_map'][$cid]['monto'] += $mVal;
                $diasAcum[$fVal]['clientes_map'][$cid]['cantidad'] += $cVal;
                if ($v->nro_factura && $v->nro_factura !== 'S/F') {
                    $diasAcum[$fVal]['clientes_map'][$cid]['facturas'][$v->nro_factura] = true;
                }

                if ($esVolumen) {
                    $nf = trim((string) ($v->nro_factura ?: 'S/F'));
                    $itKey = "{$fVal}|{$cid}|{$vKey}|{$nf}";
                    if (!isset($itemsVolumenMap[$itKey])) {
                        $itemsVolumenMap[$itKey] = [
                            'fecha' => $fVal,
                            'dia_semana' => $diasAcum[$fVal]['dia_semana'],
                            'cliente_id' => $cid,
                            'codigo' => $vCod !== '' ? $vCod : 'S/C',
                            'producto_key' => $vKey,
                            'producto' => $vProdNombre !== '' ? $vProdNombre : ($vCod !== '' ? $vCod : 'Sin descripción'),
                            'categoria' => $cat,
                            'nro_factura' => $nf,
                            'cantidad' => 0,
                            'monto_bs' => 0.0,
                        ];
                    }
                    $itemsVolumenMap[$itKey]['cantidad'] += $cVal;
                    $itemsVolumenMap[$itKey]['monto_bs'] += $mVal;
                }
            }
        }

        // 3. Extracción de Histórico de los últimos N meses cerrados para los clientes de la ruta
        $histInicio = $mesesCerrados[0]['inicio'];
        $histFin = end($mesesCerrados)['fin'];

        $carteraClientIds = array_values(array_filter(array_keys($cartera), fn ($id) => is_numeric($id) && (int) $id > 0));

        // 2b. Enriquecer el/los días de visita reales desde pan_ruteo (sin alterar qué clientes ni ventas entran al cálculo)
        if (!empty($carteraClientIds)) {
            $diasRuteoPorCliente = [];
            foreach (array_chunk($carteraClientIds, 1000) as $chunkIds) {
                $filasDias = DB::connection('supervisor')->table('pan_ruteo')
                    ->whereIn('cliente_id', $chunkIds)
                    ->select([
                        'cliente_id',
                        DB::raw("UPPER(TRIM(COALESCE(ruta, ''))) as ruta_ruteo"),
                        DB::raw("UPPER(TRIM(COALESCE(estado, ''))) as estado_ruteo"),
                        DB::raw("COALESCE(NULLIF(TRIM(dia_norm), ''), NULLIF(TRIM(dia), '')) as dia_ruteo"),
                    ])
                    ->get();

                foreach ($filasDias as $fd) {
                    $cidR = (int) $fd->cliente_id;
                    $diaRaw = trim((string) ($fd->dia_ruteo ?? ''));
                    if ($diaRaw === '') {
                        continue;
                    }
                    $rutaR = (string) ($fd->ruta_ruteo ?? '');
                    $estR = (string) ($fd->estado_ruteo ?? '');
                    $esActivoR = ($estR === '' || in_array($estR, ['ACTIVO', 'ACTIVA', 'VIGENTE'], true));

                    if (!isset($diasRuteoPorCliente[$cidR])) {
                        $diasRuteoPorCliente[$cidR] = [
                            'activo_ruta' => [],
                            'activo_todos' => [],
                            'cualquiera' => [],
                        ];
                    }

                    $diasRuteoPorCliente[$cidR]['cualquiera'][] = $diaRaw;
                    if ($esActivoR) {
                        $diasRuteoPorCliente[$cidR]['activo_todos'][] = $diaRaw;
                        $coincideRuta = (!$porVendedor && $rutaClean !== '')
                            ? ($rutaR === $rutaClean)
                            : ($rutaR !== '' && isset($cartera[$cidR]['rutas_factura'][$rutaR]));
                        if ($coincideRuta) {
                            $diasRuteoPorCliente[$cidR]['activo_ruta'][] = $diaRaw;
                        }
                    }
                }
            }

            foreach ($carteraClientIds as $cidR) {
                $infoDiasCli = $diasRuteoPorCliente[$cidR] ?? null;
                $listaDias = [];
                if ($infoDiasCli) {
                    if (!empty($infoDiasCli['activo_ruta'])) {
                        $listaDias = $infoDiasCli['activo_ruta'];
                    } elseif (!empty($infoDiasCli['activo_todos'])) {
                        $listaDias = $infoDiasCli['activo_todos'];
                    } elseif (!empty($infoDiasCli['cualquiera'])) {
                        $listaDias = $infoDiasCli['cualquiera'];
                    }
                }
                $diaFormateado = $this->formatearDiasRuteo($listaDias);
                $cartera[$cidR]['dia'] = $diaFormateado;
                $cartera[$cidR]['dia_visita'] = $diaFormateado;
            }

            foreach ($diasAcum as &$dAcumItem) {
                foreach ($dAcumItem['clientes_map'] as $cidMap => &$cMapItem) {
                    if (isset($cartera[$cidMap])) {
                        $cMapItem['dia_visita'] = $cartera[$cidMap]['dia_visita'];
                    }
                }
                unset($cMapItem);
            }
            unset($dAcumItem);
        }

        $historico3mRaw = [];
        $sugeridoClienteMap = [];
        $histClienteMap = [];
        $ymsCerrados = array_column($mesesCerrados, 'ym');
        $totalesMesesRuta = array_fill_keys($ymsCerrados, 0.0);
        $totalRutaAcum3m = 0.0;
        foreach ($cartera as $cid => $item) {
            $histClienteMap[$cid] = array_fill_keys($ymsCerrados, 0.0);
        }

        $mesYm = $carbonCorte->format('Y-m');
        $objetivoMensualRuta = (!$porVendedor && $rutaClean !== '') ? $this->obtenerMetaMesRuta($rutaClean, $mesYm) : 0.0;
        $cuotaObjetivoMap = [];

        if (!empty($carteraClientIds)) {
            $historicoQuery = DB::connection('supervisor')->table('fact_ventas')
                ->whereIn('cliente_id', $carteraClientIds)
                ->where('fecha_norm', '>=', $histInicio)
                ->where('fecha_norm', '<=', $histFin)
                ->where('monto_final', '!=', 0)
                ->where(function ($q): void {
                    $q->whereNull('revertida')->orWhere('revertida', '!=', 'Si');
                });

            $historico3mRaw = $historicoQuery
                ->select([
                    'cliente_id',
                    DB::raw("DATE_FORMAT(fecha_norm, '%Y-%m') as mes_ym"),
                    DB::raw("SUM(monto_final) as total_monto"),
                ])
                ->groupBy('cliente_id', DB::raw("DATE_FORMAT(fecha_norm, '%Y-%m')"))
                ->get();

            foreach ($historico3mRaw as $h) {
                $cid = (int) $h->cliente_id;
                $ym = (string) $h->mes_ym;
                if (isset($histClienteMap[$cid][$ym])) {
                    $histClienteMap[$cid][$ym] += (float) $h->total_monto;
                }
            }

            // Totales de la ruta para los meses cerrados
            $totalesMesesRuta = array_fill_keys($ymsCerrados, 0.0);
            $totalRutaAcum3m = 0.0;
            foreach ($histClienteMap as $cid => $mMap) {
                foreach ($mMap as $ym => $val) {
                    $totalesMesesRuta[$ym] += $val;
                    $totalRutaAcum3m += $val;
                }
            }

            $mesYm = $carbonCorte->format('Y-m');
            $objetivoMensualRuta = (!$porVendedor && $rutaClean !== '') ? $this->obtenerMetaMesRuta($rutaClean, $mesYm) : 0.0;

            // Cuota objetivo por cliente:
            // Para Cobertura Core, algoritmo de balanceo iterativo (Waterfilling) con piso de 150 Bs
            // garantizando que la suma final de cuotas sea exactamente igual a ObjetivoRuta
            if ($kpiClave === 'cob_core') {
                $ventasHistMap = [];
                foreach ($cartera as $cid => $item) {
                    $ventasHistMap[$cid] = (float) array_sum($histClienteMap[$cid] ?? []);
                }
                $cuotaObjetivoMap = $this->asignarCuotasMensualesPorCliente(
                    objetivoRuta: (float) $objetivoMensualRuta,
                    pisoMinimo: 150.0,
                    ventasHistoricasMap: $ventasHistMap
                );
            } else {
                $cuotaObjetivoMap = [];
                foreach ($cartera as $cid => $item) {
                    $totCli = array_sum($histClienteMap[$cid] ?? []);
                    $cuota = ($totalRutaAcum3m > 0 && $objetivoMensualRuta > 0)
                        ? round(($totCli / $totalRutaAcum3m) * $objetivoMensualRuta, 2)
                        : 0.0;
                    $cuotaObjetivoMap[$cid] = $cuota;
                }
            }

            // Extracción de productos de los meses cerrados para calcular el Total Sugerido por Cliente y Pareto (solo cob_core)
            if ($kpiClave === 'cob_core') {
                $prodsRutaRaw = DB::connection('supervisor')->table('fact_ventas')
                ->whereIn('cliente_id', $carteraClientIds)
                ->where('fecha_norm', '>=', $histInicio)
                ->where('fecha_norm', '<=', $fechaCorte)
                ->where('monto_final', '!=', 0)
                ->where(function ($q): void {
                    $q->whereNull('revertida')->orWhere('revertida', '!=', 'Si');
                })
                ->select([
                    'cliente_id',
                    DB::raw("TRIM(codigo) as codigo"),
                    DB::raw("COALESCE(producto, 'Sin descripción') as producto"),
                    DB::raw("COALESCE(categoria, '') as categoria"),
                    DB::raw("COALESCE(jerarquia3, '') as jerarquia3"),
                    DB::raw("CAST(fecha_norm AS CHAR) as fecha"),
                    DB::raw("COALESCE(cantidad, 0) as cantidad"),
                    DB::raw("COALESCE(monto_final, 0.0) as monto_final"),
                    DB::raw("COALESCE(nro_factura, '') as nro_factura"),
                ])
                ->orderBy('fecha_norm', 'desc')
                ->orderBy('nro_factura', 'asc')
                ->orderBy('monto_final', 'desc')
                ->get();

            $clienteProdsMap = [];
            $paretoPorDia = [];
            $paretoRuta = [];

            foreach ($prodsRutaRaw as $pr) {
                $cId = (int) $pr->cliente_id;
                $diaVisita = $cartera[$cId]['dia_visita'] ?? 'Sin Día';
                $prodNombre = trim((string) $pr->producto);
                $pKey = $prodNombre !== '' ? mb_strtoupper($prodNombre) : trim((string) $pr->codigo);
                $cant = (int) $pr->cantidad;
                $monto = (float) $pr->monto_final;
                $f = (string) $pr->fecha;
                $fact = (string) ($pr->nro_factura ?? '');
                $cod = trim((string) $pr->codigo);
                $j3 = (string) ($pr->jerarquia3 ?? '');
                $cat = (string) ($pr->categoria ?? '');

                if (!$this->aplicaTransaccion($kpiClave, $prodNombre, $j3, $cod, $cat)) {
                    continue;
                }

                $es3m = ($f <= $histFin);

                // 1. Acumulado por cliente
                if (!isset($clienteProdsMap[$cId][$pKey])) {
                    $clienteProdsMap[$cId][$pKey] = [
                        'producto' => $prodNombre ?: $cod,
                        'codigo' => $cod,
                        'categoria' => $cat,
                        'jerarquia3' => $j3,
                        'cantidad_3m' => 0,
                        'precio_ultima_compra' => 0.0,
                        'fecha_precio' => null,
                        'fechas' => [],
                        'facturas' => [],
                        'meses' => [],
                    ];
                }

                if ($es3m) {
                    $clienteProdsMap[$cId][$pKey]['cantidad_3m'] += $cant;
                    if ($f) {
                        $clienteProdsMap[$cId][$pKey]['fechas'][$f] = true;
                        $ym = substr($f, 0, 7);
                        $clienteProdsMap[$cId][$pKey]['meses'][$ym] = true;
                    }
                    if ($fact !== '' && $fact !== 'S/F') {
                        $clienteProdsMap[$cId][$pKey]['facturas'][$fact] = true;
                    }
                }

                if ($cant > 0 && $monto > 0) {
                    if (($clienteProdsMap[$cId][$pKey]['precio_ultima_compra'] ?? 0.0) === 0.0) {
                        $clienteProdsMap[$cId][$pKey]['fecha_precio'] = $f;
                        $clienteProdsMap[$cId][$pKey]['precio_ultima_compra'] = round($monto / $cant, 2);
                    }
                }

                if (!$es3m) {
                    continue;
                }

                // 2. Acumulado Pareto por Día de Visita
                if (!isset($paretoPorDia[$diaVisita][$pKey])) {
                    $paretoPorDia[$diaVisita][$pKey] = [
                        'producto' => $prodNombre ?: $cod,
                        'codigo' => $cod,
                        'total_monto' => 0.0,
                        'total_cantidad' => 0,
                        'precio' => 0.0,
                        'fecha_precio' => null,
                        'fechas' => [],
                        'facturas' => [],
                        'clientes' => [],
                    ];
                }
                $paretoPorDia[$diaVisita][$pKey]['total_monto'] += $monto;
                $paretoPorDia[$diaVisita][$pKey]['total_cantidad'] += $cant;
                if ($f) {
                    $paretoPorDia[$diaVisita][$pKey]['fechas'][$f] = true;
                }
                if ($fact !== '' && $fact !== 'S/F') {
                    $paretoPorDia[$diaVisita][$pKey]['facturas'][$fact] = true;
                }
                if ($cId > 0) {
                    $paretoPorDia[$diaVisita][$pKey]['clientes'][$cId] = true;
                }
                if ($cant > 0 && $monto > 0) {
                    if (($paretoPorDia[$diaVisita][$pKey]['precio'] ?? 0.0) === 0.0) {
                        $paretoPorDia[$diaVisita][$pKey]['fecha_precio'] = $f;
                        $paretoPorDia[$diaVisita][$pKey]['precio'] = round($monto / $cant, 2);
                    }
                }

                // 3. Acumulado Pareto general de la Ruta (fallback)
                if (!isset($paretoRuta[$pKey])) {
                    $paretoRuta[$pKey] = [
                        'producto' => $prodNombre ?: $cod,
                        'codigo' => $cod,
                        'total_monto' => 0.0,
                        'total_cantidad' => 0,
                        'precio' => 0.0,
                        'fecha_precio' => null,
                        'fechas' => [],
                        'facturas' => [],
                        'clientes' => [],
                    ];
                }
                $paretoRuta[$pKey]['total_monto'] += $monto;
                $paretoRuta[$pKey]['total_cantidad'] += $cant;
                if ($f) {
                    $paretoRuta[$pKey]['fechas'][$f] = true;
                }
                if ($fact !== '' && $fact !== 'S/F') {
                    $paretoRuta[$pKey]['facturas'][$fact] = true;
                }
                if ($cId > 0) {
                    $paretoRuta[$pKey]['clientes'][$cId] = true;
                }
                if ($cant > 0 && $monto > 0) {
                    if (($paretoRuta[$pKey]['precio'] ?? 0.0) === 0.0) {
                        $paretoRuta[$pKey]['fecha_precio'] = $f;
                        $paretoRuta[$pKey]['precio'] = round($monto / $cant, 2);
                    }
                }
            }

            // Ordenar Pareto de cada día y de la ruta por cantidad comprada y frecuencia de compra descendente (no por monto)
            foreach ($paretoPorDia as $diaV => &$itemsDia) {
                foreach ($itemsDia as &$it) {
                    if (($it['precio'] ?? 0) <= 0 && $it['total_cantidad'] > 0 && $it['total_monto'] > 0) {
                        $it['precio'] = round($it['total_monto'] / $it['total_cantidad'], 2);
                    }
                    $it['frecuencia'] = max(count($it['fechas'] ?? []), count($it['facturas'] ?? []));
                    $it['clientes_count'] = count($it['clientes'] ?? []);
                }
                unset($it);
                uasort($itemsDia, function ($a, $b) {
                    if ($a['total_cantidad'] !== $b['total_cantidad']) {
                        return $b['total_cantidad'] <=> $a['total_cantidad'];
                    }
                    if ($a['frecuencia'] !== $b['frecuencia']) {
                        return $b['frecuencia'] <=> $a['frecuencia'];
                    }
                    return ($b['clientes_count'] ?? 0) <=> ($a['clientes_count'] ?? 0);
                });
            }
            unset($itemsDia);

            foreach ($paretoRuta as &$it) {
                if (($it['precio'] ?? 0) <= 0 && $it['total_cantidad'] > 0 && $it['total_monto'] > 0) {
                    $it['precio'] = round($it['total_monto'] / $it['total_cantidad'], 2);
                }
                $it['frecuencia'] = max(count($it['fechas'] ?? []), count($it['facturas'] ?? []));
                $it['clientes_count'] = count($it['clientes'] ?? []);
            }
            unset($it);
            uasort($paretoRuta, function ($a, $b) {
                if ($a['total_cantidad'] !== $b['total_cantidad']) {
                    return $b['total_cantidad'] <=> $a['total_cantidad'];
                }
                if ($a['frecuencia'] !== $b['frecuencia']) {
                    return $b['frecuencia'] <=> $a['frecuencia'];
                }
                return ($b['clientes_count'] ?? 0) <=> ($a['clientes_count'] ?? 0);
            });

                // MOTOR DE COMPRA SUGERIDA NIVELADA PARA COBERTURA CORE
                $estadoDesarrolloClienteMap = [];
                $brechaClienteMap = [];
                $excesoClienteMap = [];
                $sugeridosPorClienteMap = [];

                foreach ($cartera as $cId => $itemCart) {
                    $pList = $clienteProdsMap[$cId] ?? [];
                    $cuotaObj = $cuotaObjetivoMap[$cId] ?? 150.0;

                // 1. Identificar SKUs habituales del cliente según filtros superiores
                $habitualesCli = [];
                foreach ($pList as $pKey => $pData) {
                    $c3m = (int) ($pData['cantidad_3m'] ?? 0);
                    $mesesDistintos = count($pData['meses'] ?? []);
                    $pUlt = (float) ($pData['precio_ultima_compra'] ?? 0.0);
                    if ($pUlt <= 0.0 && $c3m > 0) {
                        $pUlt = (float) ($paretoRuta[$pKey]['precio'] ?? 0.0);
                    }
                    if ($mesesDistintos >= $frecuenciaMinima && $c3m >= $cantidadMinima && $pUlt > 0.0) {
                        $habitualesCli[$pKey] = [
                            'pKey' => $pKey,
                            'pData' => $pData,
                            'producto' => $pData['producto'] ?? $pKey,
                            'codigo_producto' => $pData['codigo'] ?? '',
                            'categoria' => $pData['categoria'] ?? 'GENERAL',
                            'precio' => $pUlt,
                            'total_bs_3m' => round($c3m * $pUlt, 2),
                            'cantidad_3m' => $c3m,
                            'frecuencia_compra' => max(1, count($pData['fechas'] ?? [])),
                            'tipo_origen' => 'HABITO_CLIENTE',
                        ];
                    }
                }

                $estadoDesarrolloClienteMap[$cId] = 'consolidado';

                // PASO 1: Participación histórica dentro de la tienda (Mix Propio)
                $ventaTotalHabitual = array_sum(array_column($habitualesCli, 'total_bs_3m'));

                // Ordenar habituales por rotación en Bs descendente
                uasort($habitualesCli, fn ($a, $b) => ($b['total_bs_3m'] ?? 0.0) <=> ($a['total_bs_3m'] ?? 0.0));

                // PASO 2 y 3: Asignación base de Hábito (hasta 85% del objetivo) + Infaltable PPA hasta alcanzar ~115% del objetivo
                // (margen comercial de +15% sobre el objetivo mensual, con techo estricto ~118%).
                $cuotaHabitoMax = round($cuotaObj * 0.85, 2);
                $minimoInfaltableBs = round($cuotaObj * 0.15, 2);
                $metaSugeridaBs = round($cuotaObj * 1.15, 2);
                $techoTotalSugerido = round($cuotaObj * 1.18, 2);
                $subtotalBase = 0.0;
                $habitualesSeleccionados = [];
                foreach ($habitualesCli as $pk => $hInfo) {
                    if ($subtotalBase >= $cuotaHabitoMax && !empty($habitualesSeleccionados)) {
                        break;
                    }
                    $mix_j = $ventaTotalHabitual > 0 ? ($hInfo['total_bs_3m'] / $ventaTotalHabitual) : (1.0 / count($habitualesCli));
                    $presupuestoTeorico_j = $cuotaHabitoMax * $mix_j;
                    $pj = $hInfo['precio'];
                    if ($pj <= 0.0) {
                        continue;
                    }

                    $c3m = (int) ($hInfo['cantidad_3m'] ?? 0);
                    $cantCalculada = max(1, (int) floor($presupuestoTeorico_j / $pj));
                    $cantBase = ($c3m > 0) ? min($cantCalculada, $c3m) : $cantCalculada;

                    // Ajustar cantidad si excede el techo de hábito (85%)
                    $disponibleHab = max(0.0, $cuotaHabitoMax - $subtotalBase);
                    if (($cantBase * $pj) > $disponibleHab) {
                        $cantQueCabe = (int) floor($disponibleHab / $pj);
                        if ($cantQueCabe >= 1) {
                            $cantBase = min($cantBase, $cantQueCabe);
                        } elseif (!empty($habitualesSeleccionados) && ($subtotalBase + $pj) > ($cuotaHabitoMax * 1.05)) {
                            continue;
                        } else {
                            $cantBase = 1;
                        }
                    }

                    $montoBase = round($cantBase * $pj, 2);
                    $hInfo['cant_sugerida'] = $cantBase;
                    $hInfo['monto_sugerido'] = $montoBase;
                    $habitualesSeleccionados[$pk] = $hInfo;
                    $subtotalBase = round($subtotalBase + $montoBase, 2);
                }
                $habitualesCli = $habitualesSeleccionados;

                // PASO 4: Si subtotalBase < cuotaHabitoMax (queda brecha dentro del 85% de hábito):
                // Prioridad 1: Productos que el cliente ya conoce (historial no habitual del cliente, 1 a 4 u según brecha)
                if ($subtotalBase < $cuotaHabitoMax) {
                    $candidatosHist = [];
                    foreach ($pList as $pKey => $pData) {
                        if (!isset($habitualesCli[$pKey])) {
                            $c3m = (int) ($pData['cantidad_3m'] ?? 0);
                            $pUlt = (float) ($pData['precio_ultima_compra'] ?? 0.0);
                            if ($pUlt <= 0.0 && $c3m > 0) {
                                $pUlt = (float) ($paretoRuta[$pKey]['precio'] ?? 0.0);
                            }
                            if ($c3m > 0 && $pUlt > 0.0) {
                                $candidatosHist[] = [
                                    'pKey' => $pKey,
                                    'pData' => $pData,
                                    'precio' => $pUlt,
                                    'cantidad_3m' => $c3m,
                                    'total_bs_3m' => round($c3m * $pUlt, 2),
                                ];
                            }
                        }
                    }
                    usort($candidatosHist, function ($a, $b) {
                        if ($a['cantidad_3m'] !== $b['cantidad_3m']) {
                            return $b['cantidad_3m'] <=> $a['cantidad_3m'];
                        }
                        return $b['total_bs_3m'] <=> $a['total_bs_3m'];
                    });

                    foreach ($candidatosHist as $cHist) {
                        $brechaHab = round($cuotaHabitoMax - $subtotalBase, 2);
                        if ($brechaHab <= 0.0) {
                            break;
                        }
                        $pk = $cHist['pKey'];
                        $pUlt = $cHist['precio'];
                        $cantNueva = min(4, (int) floor($brechaHab / $pUlt));
                        if ($cantNueva < 1) {
                            if (($subtotalBase + $pUlt) <= ($cuotaHabitoMax * 1.05)) {
                                $cantNueva = 1;
                            } else {
                                continue;
                            }
                        }
                        $montoNuevo = round($cantNueva * $pUlt, 2);

                        $habitualesCli[$pk] = [
                            'pKey' => $pk,
                            'pData' => $cHist['pData'],
                            'producto' => $cHist['pData']['producto'] ?? $pk,
                            'codigo_producto' => $cHist['pData']['codigo'] ?? '',
                            'categoria' => $cHist['pData']['categoria'] ?? 'GENERAL',
                            'precio' => $pUlt,
                            'total_bs_3m' => $cHist['total_bs_3m'],
                            'cantidad_3m' => $cHist['cantidad_3m'],
                            'frecuencia_compra' => max(1, count($cHist['pData']['fechas'] ?? [])),
                            'cant_sugerida' => $cantNueva,
                            'monto_sugerido' => $montoNuevo,
                            'tipo_origen' => 'HISTORIAL_CLIENTE',
                        ];
                        $subtotalBase = round($subtotalBase + $montoNuevo, 2);
                    }
                }

                // Prioridad 2: Infaltable (PPA) obligatorio cubriendo hasta 115% del objetivo mensual (margen de error +15%)
                // Ajustando unidades (1 a 4 u) para mantenerse ceñido al ~115%.
                $objetivoInfaltableBs = round(max($metaSugeridaBs - $subtotalBase, $minimoInfaltableBs), 2);
                if ($objetivoInfaltableBs > 0.0) {
                    $paretoGeoRes = $this->paretoGeoService->obtenerParetoCliente(
                        clienteId: $cId,
                        fechaCorte: $fechaCorte,
                        rutaFallback: $rutaClean,
                        radioMetros: ParetoGeograficoService::RADIO_DEFAULT_METROS,
                        incluirDetalleVecinos: false
                    );
                    $paretoCandidatos = $paretoGeoRes['pareto'] ?? [];
                    $origenPareto = (string) ($paretoGeoRes['origen'] ?? 'PARETO_RADIO');
                    $acumInfaltableBs = 0.0;
                    $infaltablesAgregados = 0;

                    foreach ($paretoCandidatos as $pKey => $pItem) {
                        if ($acumInfaltableBs >= $objetivoInfaltableBs) {
                            break;
                        }
                        if (isset($habitualesCli[$pKey])) {
                            continue;
                        }
                        $pUlt = (float) ($pItem['precio'] ?? 0.0);
                        if ($pUlt <= 0.0) {
                            continue;
                        }

                        $restanteInf = max(0.0, $objetivoInfaltableBs - $acumInfaltableBs);
                        $margenTecho = max(0.0, $techoTotalSugerido - $subtotalBase);
                        $cantIdeal = min(4, max(1, (int) ceil($restanteInf / $pUlt)));

                        if (($cantIdeal * $pUlt) > $margenTecho) {
                            $cantEnTecho = (int) floor($margenTecho / $pUlt);
                            if ($cantEnTecho >= 1) {
                                $cantIdeal = min($cantIdeal, $cantEnTecho);
                            } elseif ($infaltablesAgregados > 0) {
                                continue;
                            } else {
                                $cantIdeal = 1;
                            }
                        }

                        $cantNueva = $cantIdeal;
                        $montoNuevo = round($cantNueva * $pUlt, 2);

                        $habitualesCli[$pKey] = [
                            'pKey' => $pKey,
                            'pData' => [
                                'producto' => $pItem['producto'],
                                'codigo' => $pItem['codigo'],
                            ],
                            'producto' => $pItem['producto'],
                            'codigo_producto' => $pItem['codigo'],
                            'categoria' => $pItem['categoria'] ?? 'GENERAL',
                            'precio' => $pUlt,
                            'total_bs_3m' => 0.0,
                            'cantidad_3m' => 0,
                            'frecuencia_compra' => 1,
                            'cant_sugerida' => $cantNueva,
                            'monto_sugerido' => $montoNuevo,
                            'es_core_pareto' => true,
                            'tipo_origen' => $origenPareto,
                        ];
                        $infaltablesAgregados++;
                        $acumInfaltableBs = round($acumInfaltableBs + $montoNuevo, 2);
                        $subtotalBase = round($subtotalBase + $montoNuevo, 2);
                    }
                }

                $sugeridoClienteMap[$cId] = round($subtotalBase, 2);
                $excesoClienteMap[$cId] = round(max(0.0, $subtotalBase - $cuotaObj), 2);
                $brechaClienteMap[$cId] = round(max(0.0, $cuotaObj - $subtotalBase), 2);
                $sugeridosPorClienteMap[$cId] = $habitualesCli;
            }
        } else {
            $sugeridoClienteMap = [];
            $estadoDesarrolloClienteMap = [];
            $brechaClienteMap = [];
            $excesoClienteMap = [];
            $sugeridosPorClienteMap = [];
            foreach ($cartera as $cId => $itemCart) {
                $sugeridoClienteMap[$cId] = 0.0;
                $estadoDesarrolloClienteMap[$cId] = 'consolidado';
                $brechaClienteMap[$cId] = 0.0;
                $excesoClienteMap[$cId] = 0.0;
            }
        }
        }
        // Evidencia fotográfica del punto de venta (visit_evidences)
        $fotosClientesMap = [];
        if (!empty($carteraClientIds)) {
            $fotosRaw = DB::connection('mysql')->table('visit_evidences as ve')
                ->join('visitas as v', 've.visit_id', '=', 'v.id')
                ->whereIn('v.client_id', $carteraClientIds)
                ->whereNotNull('ve.photo_path')
                ->where('ve.photo_path', '!=', '')
                ->select(['v.client_id', 've.photo_path', DB::raw('COALESCE(ve.captured_at, v.visited_at) as visited_at'), 'v.status', 'v.comments', 've.activity_type'])
                ->orderByDesc(DB::raw('COALESCE(ve.captured_at, v.visited_at)'))
                ->orderByDesc('ve.id')
                ->get();

            foreach ($fotosRaw as $fRow) {
                $cId = (int) $fRow->client_id;
                if (!isset($fotosClientesMap[$cId])) {
                    $rawPath = ltrim(str_replace('\\', '/', (string) $fRow->photo_path), '/');
                    $url = '';
                    if ($rawPath !== '') {
                        if (str_starts_with($rawPath, 'http://') || str_starts_with($rawPath, 'https://')) {
                            $url = $rawPath;
                        } elseif (str_starts_with($rawPath, 'storage/')) {
                            $url = '/' . $rawPath;
                        } else {
                            $url = '/storage/' . $rawPath;
                        }
                    }

                    $fotosClientesMap[$cId] = [
                        'photo_url' => $url,
                        'visited_at' => (string) $fRow->visited_at,
                        'status' => (string) $fRow->status,
                        'comments' => (string) ($fRow->comments ?? ''),
                        'total_fotos' => 0,
                    ];
                }
                $fotosClientesMap[$cId]['total_fotos']++;
            }
        }

        $totalVentaRuta = array_sum(array_column($cartera, 'monto'));
        $clientesLista = [];

        foreach ($cartera as $cid => $item) {
            $skusSugeridosCli = 0;
            $skusCumplidosCli = 0;
            if ($kpiClave === 'cob_core') {
                $habs = $sugeridosPorClienteMap[$cid] ?? [];
                if (empty($habs)) {
                    // Pendiente de desarrollo (0 sugerido) -> Venta MTD = 0.00
                    $valLogro = 0;
                    $montoBsCli = 0.0;
                    $cantMtdCli = 0;
                    $tieneLogro = false;
                } else {
                    $montoMatchSum = 0.0;
                    $cantMatchSum = 0;
                    foreach ($habs as $pk => $hInfo) {
                        $montoSug = (float) ($hInfo['monto_sugerido'] ?? 0.0);
                        $cantSug = (int) ($hInfo['cant_sugerida'] ?? 0);
                        if ($montoSug <= 0.0 || $cantSug <= 0) {
                            continue;
                        }

                        $skusSugeridosCli++;

                        $compradoMonto = $mtdClienteProdsMap[$cid][$pk]['monto'] ?? 0.0;
                        $compradoCant = $mtdClienteProdsMap[$cid][$pk]['cantidad'] ?? 0;
                        $cod = $hInfo['pData']['codigo'] ?? '';
                        if ($compradoMonto <= 0.0 && $cod !== '') {
                            $compradoMonto = $mtdClienteCodMap[$cid][$cod]['monto'] ?? 0.0;
                            $compradoCant = $mtdClienteCodMap[$cid][$cod]['cantidad'] ?? 0;
                        }

                        if ($compradoCant >= $cantSug) {
                            $skusCumplidosCli++;
                        }

                        $montoMatchSum += min($compradoMonto, $montoSug);
                        $cantMatchSum += min($compradoCant, $cantSug);
                    }

                    $montoBsCli = round($montoMatchSum, 2);
                    $cantMtdCli = $cantMatchSum;
                    $tieneLogro = ($skusSugeridosCli > 0 && $skusCumplidosCli === $skusSugeridosCli);
                    $valLogro = $tieneLogro ? 1 : 0;
                }
            } else {
                $esCobertura = str_starts_with($kpiClave, 'cob_');
                $montoBsCli = round($item['monto'], 2);
                $cantMtdCli = $item['cantidad'];

                if ($kpiClave === 'cob_general') {
                    $tieneLogro = $this->clienteCumpleCoberturaCanal($montoBsCli, $canalRuta, $rutaClean);
                } else {
                    $tieneLogro = $esCobertura ? ($montoBsCli > 0 || $cantMtdCli > 0) : ($montoBsCli > 0);
                }
                $valLogro = $esCobertura ? ($tieneLogro ? 1 : 0) : $montoBsCli;
            }

            $vends = !empty($item['vendedores_factura'])
                ? implode(', ', array_keys($item['vendedores_factura']))
                : ($item['vendedor_ruteo'] ?: 'No Asignado');

            $pctRuta = ($totalVentaRuta > 0) ? round(($montoBsCli / $totalVentaRuta) * 100, 1) : 0.0;

            $comprasC = $comprasPorCliente[$cid] ?? [];
            $mAp = 0.0;
            $mRep = 0.0;
            if (!empty($comprasC)) {
                usort($comprasC, fn ($a, $b) => strcmp($a[0], $b[0]));
                $fPrimera = $comprasC[0][0];
                foreach ($comprasC as $c) {
                    if ($c[0] === $fPrimera) {
                        $mAp += $c[1];
                    } else {
                        $mRep += $c[1];
                    }
                }
            }

            // Datos del histórico de meses cerrados y sugerido
            $mesesBsCli = [];
            $mesesConCompra = 0;
            foreach ($mesesCerrados as $mObj) {
                $ym = $mObj['ym'];
                $valM = round($histClienteMap[$cid][$ym] ?? 0.0, 2);
                $mesesBsCli[$ym] = $valM;
                if ($valM > 0) {
                    $mesesConCompra++;
                }
            }
            $m1Val = round($mesesBsCli[$mesesCerrados[0]['ym'] ?? ''] ?? 0.0, 2);
            $m2Val = round($mesesBsCli[$mesesCerrados[1]['ym'] ?? ''] ?? 0.0, 2);
            $m3Val = round($mesesBsCli[$mesesCerrados[2]['ym'] ?? ''] ?? 0.0, 2);
            $totalCli3m = round(array_sum($mesesBsCli), 2);
            $pesoCli3m = ($totalRutaAcum3m > 0) ? round(($totalCli3m / $totalRutaAcum3m) * 100.0, 2) : 0.0;
            $cuotaObjetivo = ($kpiClave === 'cob_general') ? 0.0 : ($cuotaObjetivoMap[$cid] ?? (($totalRutaAcum3m > 0 && $objetivoMensualRuta > 0)
                ? round(($totalCli3m / $totalRutaAcum3m) * $objetivoMensualRuta, 2)
                : ($kpiClave === 'cob_core' ? 150.0 : 0.0)));
            $dowCli = $this->extraerDowPrimerDiaVisita($item['dia_visita'] ?? ($item['dia'] ?? ''));
            $infoJornadasCli = ($dowCli !== null && isset($ocurrenciasDiasMes['por_dow'][$dowCli]))
                ? $ocurrenciasDiasMes['por_dow'][$dowCli]
                : $ocurrenciasDiasMes['default'];
            $jornadasMesDia = (int) ($infoJornadasCli['total_mes'] ?? 0);
            $jornadasCorteDia = (int) ($infoJornadasCli['hasta_corte'] ?? 0);
            $cuotaObjetivoJornada = ($jornadasMesDia > 0 && $cuotaObjetivo > 0)
                ? round($cuotaObjetivo / $jornadasMesDia, 2)
                : 0.0;
            $cuotaObjetivoAlCorte = ($jornadasMesDia > 0 && $cuotaObjetivo > 0)
                ? round(($cuotaObjetivo / $jornadasMesDia) * $jornadasCorteDia, 2)
                : 0.0;
            $totalSugeridoCli = ($kpiClave === 'cob_general') ? 0.0 : round($sugeridoClienteMap[$cid] ?? 0.0, 2);
            $totalSugeridoJornadaCli = ($jornadasMesDia > 0 && $totalSugeridoCli > 0)
                ? round($totalSugeridoCli / $jornadasMesDia, 2)
                : 0.0;
            $totalSugeridoAlCorteCli = ($jornadasMesDia > 0 && $totalSugeridoCli > 0)
                ? round(($totalSugeridoCli / $jornadasMesDia) * $jornadasCorteDia, 2)
                : 0.0;

            $rutasFactCli = array_keys($item['rutas_factura'] ?? []);
            sort($rutasFactCli);

            $ventaAcumCli = round((float) ($item['monto'] ?? 0.0), 2);
            $cumpleCoberturaMinima = $this->clienteCumpleCoberturaCanal($ventaAcumCli, $canalRuta, $rutaClean);

            $clientesLista[] = [
                'cliente_id' => $cid,
                'cliente' => $item['cliente'],
                'vendedor' => $vends,
                'ruta' => !empty($rutasFactCli) ? implode(', ', $rutasFactCli) : $rutaClean,
                'rutas_factura' => $rutasFactCli,
                'canal' => $canalRuta,
                'umbral_minimo' => (float) ($reglaCoberturaRuta['min'] ?? 0.0),
                'umbral_operador' => (string) ($reglaCoberturaRuta['operador'] ?? '>='),
                'cumple_umbral' => $tieneLogro,
                'cumple_cobertura_minima' => $cumpleCoberturaMinima,
                'dia' => $item['dia'],
                'dia_visita' => $item['dia_visita'],
                'foto_pdv' => $fotosClientesMap[$cid]['photo_url'] ?? null,
                'total_fotos' => $fotosClientesMap[$cid]['total_fotos'] ?? 0,
                'fecha_ultima_foto' => $fotosClientesMap[$cid]['visited_at'] ?? null,
                'logrado' => $valLogro,
                'monto_bs' => $montoBsCli,
                'venta_acumulada' => $ventaAcumCli,
                'cantidad' => $cantMtdCli,
                'cantidad_acumulada' => (int) ($item['cantidad'] ?? 0),
                'monto_apertura' => round($mAp, 2),
                'monto_repeticion' => round($mRep, 2),
                'es_recompra' => ($mRep > 0),
                'total_visitas_compra' => count($item['fechas_compra']),
                'pct_ruta' => $pctRuta,
                'tiene_logro' => $tieneLogro,
                'meses_bs' => $mesesBsCli,
                'monto_mes_1' => $m1Val,
                'monto_mes_2' => $m2Val,
                'monto_mes_3' => $m3Val,
                'total_monto_3m' => $totalCli3m,
                'peso_3m' => $pesoCli3m,
                'total_sugerido' => $totalSugeridoCli,
                'total_sugerido_al_corte' => $totalSugeridoAlCorteCli,
                'total_sugerido_jornada' => $totalSugeridoJornadaCli,
                'habito_total' => $totalSugeridoCli,
                'cuota_objetivo' => $cuotaObjetivo,
                'cuota_objetivo_al_corte' => $cuotaObjetivoAlCorte,
                'cuota_objetivo_jornada' => $cuotaObjetivoJornada,
                'jornadas_mes_dia' => $jornadasMesDia,
                'jornadas_corte_dia' => $jornadasCorteDia,
                'brecha' => $brechaClienteMap[$cid] ?? round(max(0.0, $cuotaObjetivo - $totalSugeridoCli), 2),
                'exceso' => $excesoClienteMap[$cid] ?? round(max(0.0, $totalSugeridoCli - $cuotaObjetivo), 2),
                'estado_desarrollo' => $estadoDesarrolloClienteMap[$cid] ?? ($totalSugeridoCli > 0 ? 'consolidado' : 'pendiente_desarrollo'),
                'meses_con_compra' => $mesesConCompra,
                'tiene_historico' => ($totalCli3m > 0),
                'skus_sugeridos' => $skusSugeridosCli,
                'skus_cumplidos' => $skusCumplidosCli,
                'cumple_sugerido_total' => ($kpiClave === 'cob_core') ? $tieneLogro : false,
                'sugeridos' => array_values($sugeridosPorClienteMap[$cid] ?? []),
            ];
        }

        $totalVentaRuta = array_sum(array_column($clientesLista, 'monto_bs'));
        $totalVentaAcumuladaRuta = round(array_sum(array_column($clientesLista, 'venta_acumulada')), 2);
        $totalSugeridoRuta = round(array_sum($sugeridoClienteMap ?? []), 2);
        $totalSugeridoAlCorteRuta = round(array_sum(array_column($clientesLista, 'total_sugerido_al_corte')), 2);
        $totalObjetivoAlCorteRuta = round(array_sum(array_column($clientesLista, 'cuota_objetivo_al_corte')), 2);
        $coberturaMinimaClientesRuta = count(array_filter($clientesLista, fn ($c) => !empty($c['cumple_cobertura_minima'])));
        $pctCoberturaMinimaRuta = count($clientesLista) > 0
            ? round(($coberturaMinimaClientesRuta / count($clientesLista)) * 100.0, 1)
            : 0.0;

        // Cargar orden cronológico de visita desde pan_ruteo_cronologico para esta ruta
        $ordenCronoPorDiaCid = [];
        $ordenCronoPorCid = [];
        if ($rutaClean !== '' && Schema::connection('supervisor')->hasTable('pan_ruteo_cronologico')) {
            try {
                $ordRows = DB::connection('supervisor')->table('pan_ruteo_cronologico')
                    ->whereRaw('UPPER(TRIM(ruta)) = ?', [strtoupper(trim($rutaClean))])
                    ->select(['dia_norm', 'cliente_id', 'orden_visita'])
                    ->get();

                foreach ($ordRows as $or) {
                    $dNorm = strtr(strtoupper(trim((string) $or->dia_norm)), [
                        'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U',
                    ]);
                    $cidOrd = (int) $or->cliente_id;
                    $numOrd = (int) $or->orden_visita;
                    if ($cidOrd > 0 && $numOrd > 0) {
                        $ordenCronoPorDiaCid["{$dNorm}|{$cidOrd}"] = $numOrd;
                        if (!isset($ordenCronoPorCid[$cidOrd])) {
                            $ordenCronoPorCid[$cidOrd] = $numOrd;
                        }
                    }
                }
            } catch (\Throwable) {
                // Continuar sin orden cronológico si la tabla no responde
            }
        }

        // Cargar estados de visitas del mes (fact_visitas + mysql.visitas) para Coberturas Core
        $visitasMesPorCliente = [];
        if ($kpiClave === 'cob_core' && !empty($clientesLista)) {
            $mesInicioVis = $carbonCorte->copy()->startOfMonth()->toDateString();
            $mesFinVis = $carbonCorte->copy()->endOfMonth()->toDateString();
            $cidsCobCore = array_values(array_unique(array_filter(
                array_map(fn ($c) => (int) ($c['cliente_id'] ?? 0), $clientesLista),
                fn ($id) => $id > 0
            )));

            // Mapa cliente_norm -> cliente_id para cruzar fact_visitas
            $normToCidCob = [];
            foreach ($clientesLista as $cTmp) {
                $cidTmp = (int) ($cTmp['cliente_id'] ?? 0);
                $nomTmp = strtolower(trim((string) ($cTmp['cliente'] ?? '')));
                if ($cidTmp > 0 && $nomTmp !== '') {
                    $normToCidCob[$nomTmp] = $cidTmp;
                }
            }
            if (!empty($cidsCobCore)) {
                try {
                    foreach (array_chunk($cidsCobCore, 500) as $chunkIds) {
                        $prRows = DB::connection('supervisor')->table('pan_ruteo')
                            ->whereIn('cliente_id', $chunkIds)
                            ->select(['cliente_id', 'cliente', 'cliente_norm'])
                            ->get();
                        foreach ($prRows as $pr) {
                            $cidPr = (int) $pr->cliente_id;
                            $cn1 = strtolower(trim((string) ($pr->cliente_norm ?? '')));
                            $cn2 = strtolower(trim((string) ($pr->cliente ?? '')));
                            if ($cn1 !== '') {
                                $normToCidCob[$cn1] = $cidPr;
                            }
                            if ($cn2 !== '') {
                                $normToCidCob[$cn2] = $cidPr;
                            }
                        }
                    }
                } catch (\Throwable) {
                    // Continuar con mapa base
                }
            }

            $normalizarEstadoVisita = static function (?string $tipo, ?string $motivo, ?string $statusApp, float $monto = 0.0): ?string {
                if ($statusApp !== null && $statusApp !== '') {
                    $st = strtoupper(trim($statusApp));
                    $st = str_replace(' ', '_', $st);
                    return match ($st) {
                        'PREVENTA', 'VENTA' => 'PREVENTA',
                        'SIN_DINERO' => 'SIN_DINERO',
                        'TIENDA_CERRADA' => 'TIENDA_CERRADA',
                        'AUSENTE' => 'AUSENTE',
                        'CON_STOCK' => 'CON_STOCK',
                        default => null,
                    };
                }

                $tNorm = strtoupper(trim((string) $tipo));
                $mNorm = strtoupper(trim((string) $motivo));
                if ($tNorm === 'PREVENTA' || $monto > 0 || ($mNorm === '' && str_contains($tNorm, 'VENTA'))) {
                    return 'PREVENTA';
                }
                if (str_contains($mNorm, 'DINERO')) {
                    return 'SIN_DINERO';
                }
                if (str_contains($mNorm, 'CERRADA')) {
                    return 'TIENDA_CERRADA';
                }
                if (str_contains($mNorm, 'AUSENTE')) {
                    return 'AUSENTE';
                }
                if (str_contains($mNorm, 'STOCK')) {
                    return 'CON_STOCK';
                }
                return null;
            };

            $registrarEstado = static function (array &$mapa, int $cid, string $fecha, string $estado, string $fuente, string $hora = '', float $monto = 0.0): void {
                if (!isset($mapa[$cid][$fecha])) {
                    $mapa[$cid][$fecha] = [
                        'estado' => $estado,
                        'fuente' => $fuente,
                        'hora' => $hora,
                        'monto' => round($monto, 2),
                    ];
                    return;
                }
                $actual = $mapa[$cid][$fecha];
                // Regla 1: PREVENTA gana siempre sobre cualquier otro estado
                if ($estado === 'PREVENTA' && $actual['estado'] !== 'PREVENTA') {
                    $mapa[$cid][$fecha] = [
                        'estado' => $estado,
                        'fuente' => $fuente,
                        'hora' => $hora,
                        'monto' => round($monto, 2),
                    ];
                    return;
                }
                // Si ambos son PREVENTA, preferir el que tenga monto > 0 o ERP
                if ($estado === 'PREVENTA' && $actual['estado'] === 'PREVENTA') {
                    if ($monto > ($actual['monto'] ?? 0) || ($fuente === 'ERP' && $actual['fuente'] !== 'ERP')) {
                        $mapa[$cid][$fecha] = [
                            'estado' => $estado,
                            'fuente' => $fuente,
                            'hora' => $hora ?: ($actual['hora'] ?? ''),
                            'monto' => round(max($monto, (float) ($actual['monto'] ?? 0)), 2),
                        ];
                    }
                    return;
                }
                // Regla 2: Si ninguno es PREVENTA, ERP (fact_visitas) tiene prioridad sobre App (visitas)
                if ($actual['estado'] !== 'PREVENTA' && $fuente === 'ERP' && $actual['fuente'] !== 'ERP') {
                    $mapa[$cid][$fecha] = [
                        'estado' => $estado,
                        'fuente' => $fuente,
                        'hora' => $hora,
                        'monto' => round($monto, 2),
                    ];
                }
            };

            // 1. Fuente ERP: supervisor.fact_visitas
            try {
                if (!empty($normToCidCob) && Schema::connection('supervisor')->hasTable('fact_visitas')) {
                    $fvRows = DB::connection('supervisor')->table('fact_visitas')
                        ->whereBetween('fecha_norm', [$mesInicioVis, $mesFinVis])
                        ->select(['fecha_norm', 'cliente_norm', 'cliente', 'tipo', 'motivo', 'monto', 'check_in'])
                        ->get();

                    foreach ($fvRows as $fv) {
                        $cn = strtolower(trim((string) ($fv->cliente_norm ?? '')));
                        $cidFv = $normToCidCob[$cn] ?? ($normToCidCob[strtolower(trim((string) ($fv->cliente ?? '')))] ?? 0);
                        if ($cidFv <= 0) {
                            continue;
                        }
                        $fechaFv = substr((string) $fv->fecha_norm, 0, 10);
                        $montoFv = (float) ($fv->monto ?? 0.0);
                        $estFv = $normalizarEstadoVisita((string) ($fv->tipo ?? ''), (string) ($fv->motivo ?? ''), null, $montoFv);
                        if ($fechaFv !== '' && $estFv !== null) {
                            $horaFv = substr(trim((string) ($fv->check_in ?? '')), 0, 5);
                            $registrarEstado($visitasMesPorCliente, $cidFv, $fechaFv, $estFv, 'ERP', $horaFv, $montoFv);
                        }
                    }
                }
            } catch (\Throwable) {
                // Continuar si fact_visitas falla
            }

            // 2. Fuente App móvil: mysql.visitas
            try {
                if (!empty($cidsCobCore) && Schema::connection('mysql')->hasTable('visitas')) {
                    foreach (array_chunk($cidsCobCore, 500) as $chunkIds) {
                        $appRows = DB::connection('mysql')->table('visitas')
                            ->whereIn('client_id', $chunkIds)
                            ->whereNotNull('visited_at')
                            ->whereBetween('visited_at', ["{$mesInicioVis} 00:00:00", "{$mesFinVis} 23:59:59"])
                            ->select(['client_id', 'status', 'visited_at'])
                            ->orderBy('visited_at', 'asc')
                            ->get();

                        foreach ($appRows as $av) {
                            $cidAv = (int) $av->client_id;
                            $rawAt = (string) $av->visited_at;
                            $fechaAv = substr($rawAt, 0, 10);
                            $horaAv = strlen($rawAt) >= 16 ? substr($rawAt, 11, 5) : '';
                            $estAv = $normalizarEstadoVisita(null, null, (string) ($av->status ?? ''), 0.0);
                            if ($cidAv > 0 && $fechaAv !== '' && $estAv !== null) {
                                $registrarEstado($visitasMesPorCliente, $cidAv, $fechaAv, $estAv, 'App', $horaAv, 0.0);
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // Continuar si mysql.visitas falla
            }
        }

        foreach ($clientesLista as &$cItem) {
            $primerDiaRaw = explode(',', (string) ($cItem['dia_visita'] ?? ($cItem['dia'] ?? '')))[0] ?? '';
            $primerDiaKey = strtr(strtoupper(trim($primerDiaRaw)), [
                'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U',
            ]);
            $cidItem = (int) ($cItem['cliente_id'] ?? 0);
            $cItem['orden_visita'] = $ordenCronoPorDiaCid["{$primerDiaKey}|{$cidItem}"]
                ?? ($ordenCronoPorCid[$cidItem] ?? null);
            $cItem['visitas_mes'] = $visitasMesPorCliente[$cidItem] ?? [];

            $cItem['pct_ruta'] = ($totalVentaRuta > 0) ? round(($cItem['monto_bs'] / $totalVentaRuta) * 100, 1) : 0.0;
            $cItem['pct_avance_sugerido'] = ($cItem['total_sugerido'] > 0)
                ? round(($cItem['monto_bs'] / $cItem['total_sugerido']) * 100, 1)
                : 0.0;
            $cItem['pct_aporte_sugerido_ruta'] = ($totalSugeridoRuta > 0)
                ? round(($cItem['monto_bs'] / $totalSugeridoRuta) * 100, 2)
                : 0.0;
        }
        unset($cItem);

        // Ordenar clientes: para Cobertura Core por peso/total histórico 3M descendente; para otros por logro
        if ($kpiClave === 'cob_core') {
            usort($clientesLista, function ($a, $b) {
                if ($a['total_monto_3m'] !== $b['total_monto_3m']) {
                    return $b['total_monto_3m'] <=> $a['total_monto_3m'];
                }
                return strcmp((string) $a['cliente'], (string) $b['cliente']);
            });
        } else {
            usort($clientesLista, function ($a, $b) {
                if ($a['tiene_logro'] !== $b['tiene_logro']) {
                    return $b['tiene_logro'] ? 1 : -1;
                }
                if ($a['tiene_logro']) {
                    return $b['monto_bs'] <=> $a['monto_bs'];
                }
                return strcmp((string) $a['cliente'], (string) $b['cliente']);
            });
        }

        // Armar resultado por día cronológico y acumulado progresivo
        ksort($diasAcum);
        $diasOrdenados = [];
        $acumVentaDias = 0.0;

        foreach ($diasAcum as $fK => $dInfo) {
            $vDia = (float) $dInfo['venta_total'];
            $acumVentaDias += $vDia;

            $clientesDia = [];
            foreach ($dInfo['clientes_map'] as $cObj) {
                $rutasDiaCli = array_keys($cObj['rutas'] ?? []);
                sort($rutasDiaCli);
                $clientesDia[] = [
                    'cliente_id' => $cObj['cliente_id'],
                    'cliente' => $cObj['cliente'],
                    'vendedor' => $cObj['vendedor'],
                    'ruta' => !empty($rutasDiaCli) ? implode(', ', $rutasDiaCli) : $rutaClean,
                    'dia_visita' => $cObj['dia_visita'],
                    'monto_bs' => round((float) $cObj['monto'], 2),
                    'cantidad' => $cObj['cantidad'],
                    'facturas' => implode(', ', array_keys($cObj['facturas'])),
                ];
            }
            usort($clientesDia, fn ($a, $b) => $b['monto_bs'] <=> $a['monto_bs']);

            $diasOrdenados[] = [
                'fecha' => $fK,
                'dia_semana' => $dInfo['dia_semana'],
                'total_clientes' => count($dInfo['clientes_map']),
                'venta_total' => round($vDia, 2),
                'venta_acumulada' => round($acumVentaDias, 2),
                'cantidad_total' => $dInfo['cantidad_total'],
                'clientes' => $clientesDia,
            ];
        }

        $rutasFacturadasLista = array_keys($rutasFacturadasSet);
        sort($rutasFacturadasLista);

        $itemsVolumen = [];
        foreach ($itemsVolumenMap as $iv) {
            $iv['monto_bs'] = round((float) $iv['monto_bs'], 2);
            $itemsVolumen[] = $iv;
        }

        return [
            'ruta' => $rutaClean,
            'vendedor' => $porVendedor ? $vendedorClean : null,
            'modo_agrupacion' => $porVendedor ? 'vendedor' : 'ruta',
            'rutas_facturadas' => $rutasFacturadasLista,
            'canal' => $canalRuta,
            'regla_cobertura' => $reglaCoberturaRuta,
            'kpi' => $kpiClave,
            'fecha_inicio' => $fechaInicio,
            'fecha_corte' => $fechaCorte,
            'frecuencia_minima' => $frecuenciaMinima,
            'cantidad_minima' => $cantidadMinima,
            'meses_cerrados' => $mesesCerrados,
            'totales_3m_ruta' => [
                'meses_bs' => $totalesMesesRuta,
                'mes_1' => round($totalesMesesRuta[$mesesCerrados[0]['ym'] ?? ''] ?? 0.0, 2),
                'mes_2' => round($totalesMesesRuta[$mesesCerrados[1]['ym'] ?? ''] ?? 0.0, 2),
                'mes_3' => round($totalesMesesRuta[$mesesCerrados[2]['ym'] ?? ''] ?? 0.0, 2),
                'total_3m' => round($totalRutaAcum3m, 2),
                'total_sugerido' => $totalSugeridoRuta,
                'total_sugerido_al_corte' => $totalSugeridoAlCorteRuta,
                'objetivo_mes' => round($objetivoMensualRuta, 2),
                'objetivo_al_corte' => $totalObjetivoAlCorteRuta,
                'total_objetivo' => round($objetivoMensualRuta, 2),
                'venta_acumulada' => $totalVentaAcumuladaRuta,
                'cobertura_minima_clientes' => $coberturaMinimaClientesRuta,
                'pct_cobertura_minima' => $pctCoberturaMinimaRuta,
            ],
            'totales' => [
                'total_sugerido' => $totalSugeridoRuta,
                'total_sugerido_al_corte' => $totalSugeridoAlCorteRuta,
                'objetivo_mes' => round($objetivoMensualRuta, 2),
                'objetivo_al_corte' => $totalObjetivoAlCorteRuta,
                'total_objetivo' => round($objetivoMensualRuta, 2),
                'venta_mtd' => round($totalVentaRuta, 2),
                'venta_acumulada' => $totalVentaAcumuladaRuta,
                'cobertura_minima_clientes' => $coberturaMinimaClientesRuta,
                'pct_cobertura_minima' => $pctCoberturaMinimaRuta,
                'mes_1' => round($totalesMesesRuta[$mesesCerrados[0]['ym'] ?? ''] ?? 0.0, 2),
                'mes_2' => round($totalesMesesRuta[$mesesCerrados[1]['ym'] ?? ''] ?? 0.0, 2),
                'mes_3' => round($totalesMesesRuta[$mesesCerrados[2]['ym'] ?? ''] ?? 0.0, 2),
                'total_3m' => round($totalRutaAcum3m, 2),
            ],
            'clientes' => $clientesLista,
            'por_dia' => $diasOrdenados,
            'items_volumen' => $itemsVolumen,
            'sugeridos_por_cliente' => $sugeridosPorClienteMap ?? [],
            'resumen' => [
                'total_cartera' => count($cartera),
                'compradores_unicos' => count(array_filter($clientesLista, fn ($c) => $c['tiene_logro'])),
                'cobertura_minima_clientes' => $coberturaMinimaClientesRuta,
                'pct_cobertura_minima' => $pctCoberturaMinimaRuta,
                'con_historico_3m' => count(array_filter($clientesLista, fn ($c) => ($c['total_monto_3m'] ?? 0) > 0)),
                'venta_total_bs' => round($totalVentaRuta, 2),
                'venta_acumulada_bs' => $totalVentaAcumuladaRuta,
                'venta_historica_3m_bs' => round($totalRutaAcum3m, 2),
                'total_sugerido_ruta' => $totalSugeridoRuta,
                'total_sugerido_al_corte_ruta' => $totalSugeridoAlCorteRuta,
                'objetivo_mensual_ruta' => round($objetivoMensualRuta, 2),
                'objetivo_al_corte_ruta' => $totalObjetivoAlCorteRuta,
                'dias_con_venta' => count($diasOrdenados),
            ],
        ];
    }

    /**
     * Algoritmo AsignarCuotasMensualesPorCliente (Waterfilling / Balanceo Iterativo).
     * Garantiza que ningún cliente quede por debajo del piso de 150 Bs y que la suma de cuotas
     * asignadas coincida exactamente con el ObjetivoRuta, distribuyendo el remanente proporcionalmente.
     *
     * @param float $objetivoRuta Presupuesto total de la ruta (Bs)
     * @param float $pisoMinimo Umbral mínimo obligatorio por cliente (150.00 Bs)
     * @param array<int, float> $ventasHistoricasMap Arreglo de [cliente_id => venta_historica_3m]
     * @return array<int, float> Arreglo de [cliente_id => cuota_asignada]
     */
    public function asignarCuotasMensualesPorCliente(
        float $objetivoRuta,
        float $pisoMinimo,
        array $ventasHistoricasMap
    ): array {
        $totalClientes = count($ventasHistoricasMap);
        if ($totalClientes === 0 || $objetivoRuta <= 0.0) {
            return array_fill_keys(array_keys($ventasHistoricasMap), $pisoMinimo);
        }

        // 1. Validar viabilidad matemática
        $pisoTotalRequerido = $totalClientes * $pisoMinimo;
        if ($objetivoRuta < $pisoTotalRequerido) {
            // El objetivo no cubre el piso total; asignar piso mínimo a todos
            return array_fill_keys(array_keys($ventasHistoricasMap), $pisoMinimo);
        }

        // 2. Inicializar variables
        $presupuestoRestante = $objetivoRuta;
        $cuotasAsignadas = [];
        $fijados = [];
        $clientesRestantes = array_keys($ventasHistoricasMap);

        foreach ($clientesRestantes as $cid) {
            $cuotasAsignadas[$cid] = 0.0;
            $fijados[$cid] = false;
        }

        // 3. Bucle de balanceo iterativo (Waterfilling)
        // Garantiza que nadie quede bajo 150 y la suma sea exactamente igual a ObjetivoRuta
        do {
            $hayClientesBajoPiso = false;

            // Sumar venta histórica de clientes no fijados
            $sumaHistoricaRestante = 0.0;
            foreach ($clientesRestantes as $cid) {
                $sumaHistoricaRestante += (float) ($ventasHistoricasMap[$cid] ?? 0.0);
            }

            $nuevosFijadosEnEstaRonda = [];
            $cantRestantes = count($clientesRestantes);

            // Evaluar cuota proporcional sobre el presupuesto disponible
            foreach ($clientesRestantes as $cid) {
                $vHist = (float) ($ventasHistoricasMap[$cid] ?? 0.0);
                if ($sumaHistoricaRestante > 0.0) {
                    $pesoRelativo = $vHist / $sumaHistoricaRestante;
                    $cuotaCalculada = $presupuestoRestante * $pesoRelativo;
                } else {
                    // Si todos los restantes tienen 0 histórico, se reparte equitativamente
                    $cuotaCalculada = $cantRestantes > 0 ? ($presupuestoRestante / $cantRestantes) : $pisoMinimo;
                }

                // Si no alcanza el piso (o es cliente nuevo/cero ventas), se fija en 150
                if ($cuotaCalculada < $pisoMinimo) {
                    $cuotasAsignadas[$cid] = $pisoMinimo;
                    $fijados[$cid] = true;
                    $presupuestoRestante -= $pisoMinimo;
                    $hayClientesBajoPiso = true;
                    $nuevosFijadosEnEstaRonda[$cid] = true;
                } else {
                    $cuotasAsignadas[$cid] = $cuotaCalculada;
                }
            }

            // Filtrar la lista dejando solo los que no han sido fijados al piso
            $clientesRestantes = array_values(array_filter(
                $clientesRestantes,
                fn ($cid) => empty($nuevosFijadosEnEstaRonda[$cid]) && !$fijados[$cid]
            ));

        } while ($hayClientesBajoPiso && count($clientesRestantes) > 0);

        // 4. Redondeo a 2 decimales y ajuste de centavos
        $sumaFinalCuotas = 0.0;
        foreach ($cuotasAsignadas as $cid => $cuota) {
            $cuotaRedondeada = round($cuota, 2);
            $cuotasAsignadas[$cid] = $cuotaRedondeada;
            $sumaFinalCuotas += $cuotaRedondeada;
        }

        $diferenciaCentavos = round($objetivoRuta - $sumaFinalCuotas, 2);
        if ($diferenciaCentavos != 0.0 && !empty($cuotasAsignadas)) {
            // Asignar o restar la diferencia de centavos al cliente con mayor cuota
            $clienteMayorCuotaId = null;
            $maxCuota = -1.0;
            foreach ($cuotasAsignadas as $cid => $cuota) {
                if ($cuota > $maxCuota) {
                    $maxCuota = $cuota;
                    $clienteMayorCuotaId = $cid;
                }
            }

            if ($clienteMayorCuotaId !== null) {
                $cuotasAsignadas[$clienteMayorCuotaId] = round($cuotasAsignadas[$clienteMayorCuotaId] + $diferenciaCentavos, 2);
            }
        }

        return $cuotasAsignadas;
    }

    /**
     * Normaliza, deduplica y ordena cronológicamente los días de visita desde pan_ruteo.
     *
     * @param array<int, string> $diasRaw
     */
    private function formatearDiasRuteo(array $diasRaw): string
    {
        if (empty($diasRaw)) {
            return 'Sin Día';
        }

        $mapaDias = [
            'LUNES' => [1, 'Lunes'],
            'LUN' => [1, 'Lunes'],
            'MARTES' => [2, 'Martes'],
            'MAR' => [2, 'Martes'],
            'MIERCOLES' => [3, 'Miércoles'],
            'MIÉRCOLES' => [3, 'Miércoles'],
            'MIE' => [3, 'Miércoles'],
            'MIÉ' => [3, 'Miércoles'],
            'JUEVES' => [4, 'Jueves'],
            'JUE' => [4, 'Jueves'],
            'VIERNES' => [5, 'Viernes'],
            'VIE' => [5, 'Viernes'],
            'SABADO' => [6, 'Sábado'],
            'SÁBADO' => [6, 'Sábado'],
            'SAB' => [6, 'Sábado'],
            'SÁB' => [6, 'Sábado'],
            'DOMINGO' => [7, 'Domingo'],
            'DOM' => [7, 'Domingo'],
        ];

        $ordenados = [];
        $otros = [];

        foreach ($diasRaw as $raw) {
            $partes = preg_split('/[,\/;•]+/u', (string) $raw) ?: [];
            foreach ($partes as $parte) {
                $clean = trim($parte);
                if ($clean === '') {
                    continue;
                }
                $upper = mb_strtoupper($clean, 'UTF-8');
                if (isset($mapaDias[$upper])) {
                    [$ord, $label] = $mapaDias[$upper];
                    $ordenados[$ord] = $label;
                } else {
                    $label = mb_convert_case(mb_strtolower($clean, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
                    $otros[$upper] = $label;
                }
            }
        }

        if (empty($ordenados) && empty($otros)) {
            return 'Sin Día';
        }

        ksort($ordenados);
        $resultado = array_values($ordenados);
        if (!empty($otros)) {
            $resultado = array_merge($resultado, array_values($otros));
        }

        return implode(', ', $resultado);
    }

    /**
     * Calcula en lote el objetivo acumulado al corte (objetivo_al_corte) y la venta acumulada
     * (venta_acumulada) para múltiples rutas usando exactamente el mismo universo de cartera
     * (pan_ruteo + fact_ventas del mes), formatearDiasRuteo(), Waterfilling (piso Bs 150) y
     * calendario de jornadas que execute(), garantizando coincidencia exacta al centavo.
     *
     * @param array<int, string> $rutas
     * @param string $fechaCorte
     * @param array<string, float> $metasPorRutaMap Mapa [RUTA_UPPER => meta_mensual]
     * @return array<string, array{objetivo_al_corte: float, venta_acumulada: float}>
     */
    public function calcularObjetivosAlCorteRutas(
        array $rutas,
        string $fechaCorte,
        array $metasPorRutaMap = []
    ): array {
        $rutasClean = array_values(array_unique(array_filter(
            array_map(static fn ($r) => strtoupper(trim((string) $r)), $rutas),
            static fn (string $r) => $r !== ''
        )));
        if (empty($rutasClean)) {
            return [];
        }

        $carbonCorte = Carbon::parse($fechaCorte);
        $fechaInicio = $carbonCorte->copy()->startOfMonth()->format('Y-m-d');
        $mesYm = $carbonCorte->format('Y-m');
        $ocurrenciasDiasMes = $this->calcularOcurrenciasDiasSemana($fechaInicio, $fechaCorte);
        $mesesCerrados = $this->obtenerMesesCerrados($carbonCorte, 3);
        $histInicio = $mesesCerrados[0]['inicio'];
        $histFin = end($mesesCerrados)['fin'];

        // 1. Cartera activa por ruta en pan_ruteo (sin GROUP BY con expresiones para compatibilidad MySQL 8)
        $filasCartera = DB::connection('supervisor')->table('pan_ruteo')
            ->whereIn(DB::raw("TRIM(UPPER(ruta))"), $rutasClean)
            ->where('cliente_id', '>', 0)
            ->where(function ($q): void {
                $q->whereNull('estado')
                  ->orWhereIn(DB::raw("UPPER(TRIM(estado))"), ['ACTIVO', 'ACTIVA', 'VIGENTE']);
            })
            ->select(['ruta', 'cliente_id'])
            ->get();

        $carteraPorRuta = [];
        $todosClientIds = [];
        foreach ($filasCartera as $fc) {
            $rCode = strtoupper(trim((string) ($fc->ruta ?? '')));
            $cid = (int) $fc->cliente_id;
            if ($rCode === '' || $cid <= 0) {
                continue;
            }
            $carteraPorRuta[$rCode][$cid] = 'Sin Día';
            $todosClientIds[$cid] = $cid;
        }

        // 2. Ventas del mes en fact_ventas (sin GROUP BY con expresiones; suma exacta en PHP)
        $ventaAcumPorRuta = array_fill_keys($rutasClean, 0.0);
        $ventasMesRows = DB::connection('supervisor')->table('fact_ventas')
            ->whereIn(DB::raw("TRIM(UPPER(ruta))"), $rutasClean)
            ->where('fecha_norm', '>=', $fechaInicio)
            ->where('fecha_norm', '<=', $fechaCorte)
            ->where('monto_final', '!=', 0)
            ->where(function ($q): void {
                $q->whereNull('revertida')->orWhere('revertida', '!=', 'Si');
            })
            ->select(['ruta', 'cliente_id', 'cliente', 'monto_final'])
            ->get();

        foreach ($ventasMesRows as $vr) {
            $rCode = strtoupper(trim((string) ($vr->ruta ?? '')));
            if ($rCode === '') {
                continue;
            }
            $cid = (int) ($vr->cliente_id ?: 0);
            if ($cid === 0) {
                $cliNombreFact = trim((string) ($vr->cliente ?? '')) ?: 'CLIENTE S/N';
                $cid = -1 * (abs(crc32($cliNombreFact)) ?: 1);
            }
            $mVal = (float) ($vr->monto_final ?? 0.0);
            $ventaAcumPorRuta[$rCode] = ($ventaAcumPorRuta[$rCode] ?? 0.0) + $mVal;

            if (!isset($carteraPorRuta[$rCode][$cid])) {
                $carteraPorRuta[$rCode][$cid] = 'Sin Día';
            }
            if ($cid > 0) {
                $todosClientIds[$cid] = $cid;
            }
        }

        // 2b. Enriquecer días de visita exactamente igual que execute() usando formatearDiasRuteo()
        $diasRuteoPorCliente = [];
        if (!empty($todosClientIds)) {
            foreach (array_chunk(array_values($todosClientIds), 1000) as $chunkIds) {
                $filasDias = DB::connection('supervisor')->table('pan_ruteo')
                    ->whereIn('cliente_id', $chunkIds)
                    ->select([
                        'cliente_id',
                        DB::raw("UPPER(TRIM(COALESCE(ruta, ''))) as ruta_ruteo"),
                        DB::raw("UPPER(TRIM(COALESCE(estado, ''))) as estado_ruteo"),
                        DB::raw("COALESCE(NULLIF(TRIM(dia_norm), ''), NULLIF(TRIM(dia), '')) as dia_ruteo"),
                    ])
                    ->get();

                foreach ($filasDias as $fd) {
                    $cidR = (int) $fd->cliente_id;
                    $diaRaw = trim((string) ($fd->dia_ruteo ?? ''));
                    if ($diaRaw === '') {
                        continue;
                    }
                    $rutaR = (string) ($fd->ruta_ruteo ?? '');
                    $estR = (string) ($fd->estado_ruteo ?? '');
                    $esActivoR = ($estR === '' || in_array($estR, ['ACTIVO', 'ACTIVA', 'VIGENTE'], true));

                    if (!isset($diasRuteoPorCliente[$cidR])) {
                        $diasRuteoPorCliente[$cidR] = [
                            'por_ruta' => [],
                            'activo_todos' => [],
                            'cualquiera' => [],
                        ];
                    }

                    $diasRuteoPorCliente[$cidR]['cualquiera'][] = $diaRaw;
                    if ($esActivoR) {
                        $diasRuteoPorCliente[$cidR]['activo_todos'][] = $diaRaw;
                        if ($rutaR !== '') {
                            $diasRuteoPorCliente[$cidR]['por_ruta'][$rutaR][] = $diaRaw;
                        }
                    }
                }
            }
        }

        // 3. Ventas históricas 3M de esos clientes (1 sola consulta en lote)
        $ventas3mPorCliente = [];
        if (!empty($todosClientIds)) {
            foreach (array_chunk(array_values($todosClientIds), 1000) as $chunkIds) {
                $histRows = DB::connection('supervisor')->table('fact_ventas')
                    ->whereIn('cliente_id', $chunkIds)
                    ->where('fecha_norm', '>=', $histInicio)
                    ->where('fecha_norm', '<=', $histFin)
                    ->where('monto_final', '!=', 0)
                    ->where(function ($q): void {
                        $q->whereNull('revertida')->orWhere('revertida', '!=', 'Si');
                    })
                    ->select([
                        'cliente_id',
                        DB::raw('SUM(monto_final) as total_monto'),
                    ])
                    ->groupBy('cliente_id')
                    ->get();

                foreach ($histRows as $hr) {
                    $cIdH = (int) $hr->cliente_id;
                    $ventas3mPorCliente[$cIdH] = ($ventas3mPorCliente[$cIdH] ?? 0.0) + (float) $hr->total_monto;
                }
            }
        }

        // 4. Calcular objetivo al corte por ruta con Waterfilling idéntico a execute()
        $resultado = [];
        foreach ($rutasClean as $rCode) {
            $clientesRuta = $carteraPorRuta[$rCode] ?? [];
            $metaRuta = isset($metasPorRutaMap[$rCode])
                ? (float) $metasPorRutaMap[$rCode]
                : $this->obtenerMetaMesRuta($rCode, $mesYm);

            if (empty($clientesRuta)) {
                $resultado[$rCode] = [
                    'objetivo_al_corte' => 0.0,
                    'venta_acumulada' => round($ventaAcumPorRuta[$rCode] ?? 0.0, 2),
                ];
                continue;
            }

            $ventasHistMap = [];
            foreach ($clientesRuta as $cid => $diaVis) {
                $ventasHistMap[$cid] = max(0.0, (float) ($ventas3mPorCliente[$cid] ?? 0.0));
            }

            $cuotasMap = $metaRuta > 0.0
                ? $this->asignarCuotasMensualesPorCliente($metaRuta, 150.0, $ventasHistMap)
                : [];

            $totalObjCorte = 0.0;
            foreach ($clientesRuta as $cid => $diaVis) {
                $infoDiasCli = $diasRuteoPorCliente[$cid] ?? null;
                $listaDias = [];
                if ($infoDiasCli) {
                    if (!empty($infoDiasCli['por_ruta'][$rCode])) {
                        $listaDias = $infoDiasCli['por_ruta'][$rCode];
                    } elseif (!empty($infoDiasCli['activo_todos'])) {
                        $listaDias = $infoDiasCli['activo_todos'];
                    } elseif (!empty($infoDiasCli['cualquiera'])) {
                        $listaDias = $infoDiasCli['cualquiera'];
                    }
                }
                $diaFormateado = $this->formatearDiasRuteo($listaDias);

                $cuotaCli = (float) ($cuotasMap[$cid] ?? 150.0);
                $dowCli = $this->extraerDowPrimerDiaVisita($diaFormateado);
                $infoJornadasCli = ($dowCli !== null && isset($ocurrenciasDiasMes['por_dow'][$dowCli]))
                    ? $ocurrenciasDiasMes['por_dow'][$dowCli]
                    : $ocurrenciasDiasMes['default'];
                $jornadasMesDia = (int) ($infoJornadasCli['total_mes'] ?? 0);
                $jornadasCorteDia = (int) ($infoJornadasCli['hasta_corte'] ?? 0);

                if ($jornadasMesDia > 0 && $cuotaCli > 0.0) {
                    $totalObjCorte += round(($cuotaCli / $jornadasMesDia) * $jornadasCorteDia, 2);
                }
            }

            $resultado[$rCode] = [
                'objetivo_al_corte' => round($totalObjCorte, 2),
                'venta_acumulada' => round($ventaAcumPorRuta[$rCode] ?? 0.0, 2),
            ];
        }

        return $resultado;
    }

    /**
     * Calcula cuantas veces ocurre cada dia de la semana (0=Dom..6=Sab) en el mes calendario
     * de $fechaCorte y cuantas de esas ocurrencias caen dentro de [$fechaInicio .. $fechaCorte].
     *
     * @return array{por_dow: array<int, array{total_mes: int, hasta_corte: int}>, default: array{total_mes: int, hasta_corte: int}}
     */
    public function calcularOcurrenciasDiasSemana(string $fechaInicio, string $fechaCorte): array
    {
        $corte = Carbon::parse($fechaCorte);
        $inicioMes = $corte->copy()->startOfMonth();

        // Regla operativa de preventas: el último día del mes anterior cuenta para el objetivo
        // del mes actual (sus preventas facturan el día 1), siempre que no caiga domingo.
        $diaPrevio = $inicioMes->copy()->subDay();
        $inicioCalendario = ($diaPrevio->dayOfWeek !== Carbon::SUNDAY)
            ? $diaPrevio
            : $inicioMes->copy();

        // Excepción operativa Diciembre 2026: el objetivo se divide del 30 de noviembre al 23 de diciembre.
        // En el resto de meses, el último día hábil del mes se excluye porque sus preventas facturan al mes siguiente.
        if ($corte->format('Y-m') === '2026-12') {
            $finCalendario = $corte->copy()->setDay(23);
        } else {
            $finMesNatural = $corte->copy()->endOfMonth();
            $finCalendario = ($finMesNatural->dayOfWeek !== Carbon::SUNDAY)
                ? $finMesNatural->copy()->subDay()
                : $finMesNatural->copy();
        }

        $inicioEvalStr = $inicioCalendario->format('Y-m-d');
        if ($fechaInicio > $inicioMes->format('Y-m-d')) {
            $inicioEvalStr = $fechaInicio;
        }
        $corteStr = $corte->format('Y-m-d');

        $porDow = [];
        for ($dow = 0; $dow <= 6; $dow++) {
            $porDow[$dow] = ['total_mes' => 0, 'hasta_corte' => 0];
        }

        $totalDiasMes = 0;
        $diasHastaCorte = 0;

        $cursor = $inicioCalendario->copy();
        while ($cursor->lte($finCalendario)) {
            $dow = (int) $cursor->dayOfWeek; // 0=Dom .. 6=Sab
            $iso = $cursor->format('Y-m-d');
            $porDow[$dow]['total_mes']++;
            $totalDiasMes++;

            if ($iso >= $inicioEvalStr && $iso <= $corteStr) {
                $porDow[$dow]['hasta_corte']++;
                $diasHastaCorte++;
            }

            $cursor->addDay();
        }

        return [
            'por_dow' => $porDow,
            'default' => [
                'total_mes' => $totalDiasMes,
                'hasta_corte' => $diasHastaCorte,
            ],
        ];
    }

    /**
     * Extrae el dia de semana (0=Dom..6=Sab) del primer dia de visita configurado en pan_ruteo.
     */
    public function extraerDowPrimerDiaVisita(?string $diaStr): ?int
    {
        if (!$diaStr) {
            return null;
        }
        $partes = preg_split('/[,;\/|•]+/u', (string) $diaStr) ?: [];
        $primer = trim((string) ($partes[0] ?? ''));
        if ($primer === '') {
            return null;
        }
        $sinTilde = str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'Á', 'É', 'Í', 'Ó', 'Ú'],
            ['a', 'e', 'i', 'o', 'u', 'A', 'E', 'I', 'O', 'U'],
            $primer
        );
        $norm = strtoupper($sinTilde);

        if (str_starts_with($norm, 'LUN')) return 1;
        if (str_starts_with($norm, 'MAR')) return 2;
        if (str_starts_with($norm, 'MIE')) return 3;
        if (str_starts_with($norm, 'JUE')) return 4;
        if (str_starts_with($norm, 'VIE')) return 5;
        if (str_starts_with($norm, 'SAB')) return 6;
        if (str_starts_with($norm, 'DOM')) return 0;

        return null;
    }
}

