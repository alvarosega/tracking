<?php

declare(strict_types=1);

namespace App\Actions\Api\Visitas;

use App\Actions\Web\Supervisor\Avance\GetAvanceClienteDetalleFechasAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceClientesRutaAction;
use App\Actions\Web\Supervisor\Ingesta\ProcessProductosIngestaAction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GetSugeridoClienteAction
{
    public function __construct(
        protected GetAvanceClienteDetalleFechasAction $webDetalleAction,
        protected GetAvanceClientesRutaAction $webRutaAction
    ) {}

    /**
     * Calcula la compra sugerida y detalle de productos (incluyendo precio_lista y precio_marcaje)
     * para un cliente reutilizando las Web Actions oficiales de Avance/NEXO.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function execute(?User $user, int $clienteId, array $params = []): array
    {
        $clienteRow = DB::connection('supervisor')
            ->table('pan_ruteo')
            ->where('cliente_id', $clienteId)
            ->select(['cliente', 'ruta', 'dia'])
            ->first();

        $clienteNombre = $clienteRow && !empty($clienteRow->cliente) ? trim((string) $clienteRow->cliente) : null;
        if (empty($clienteNombre)) {
            $clienteNombre = DB::connection('supervisor')
                ->table('fact_ventas')
                ->where('cliente_id', $clienteId)
                ->value('cliente') ?: "Cliente #{$clienteId}";
        }

        // 1. Resolver ruta del cliente
        $rutaReq = $params['ruta'] ?? null;
        $rutaOficial = ($clienteRow && !empty($clienteRow->ruta)) ? strtoupper(trim((string) $clienteRow->ruta)) : null;
        $rutaUsuarioFallback = $user ? strtoupper(trim((string) ($user->ruta ?: $user->username))) : '';
        $rutaClean = !empty($rutaReq)
            ? strtoupper(trim((string) $rutaReq))
            : ($rutaOficial ?: $rutaUsuarioFallback);

        // 2. Parámetros de filtro por defecto
        $kpiClave = (string) ($params['kpi'] ?? 'cob_core') ?: 'cob_core';
        $defaultFrec = 1;
        $omitirUnitarios = filter_var($params['omitir_unitarios_3m'] ?? $params['omitir_unitarios'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $defaultCant = ($kpiClave === 'cob_core') ? 4 : ($omitirUnitarios ? 2 : 1);
        $cantidadMinima = max(1, (int) (($params['cantidad_minima'] ?? null) ?: $defaultCant));
        $frecuenciaMinima = max(1, (int) (($params['frecuencia_minima'] ?? null) ?: $defaultFrec));
        $mesesHistorico = max(1, min(8, (int) (($params['meses_historico'] ?? null) ?: 3)));

        // 3. Resolver día de visita y fecha de corte
        $diaVisita = $params['dia'] ?? null;
        if (empty($diaVisita) && $clienteRow) {
            $diaVisita = $clienteRow->dia;
        }
        $fechaCorte = !empty($params['fecha_corte'])
            ? (string) $params['fecha_corte']
            : Carbon::now('America/La_Paz')->toDateString();

        // 4. Resolver cuota objetivo, objetivo al día y venta acumulada del cliente
        $cuotaObjetivo = null;
        $objetivoAlDia = 0.0;
        $ventaAcumulada = 0.0;
        $totalSugeridoRuta = 0.0;
        $cuotaExplicita = array_key_exists('cuota_objetivo', $params) && $params['cuota_objetivo'] !== null;
        if ($cuotaExplicita) {
            $cuotaObjetivo = (float) $params['cuota_objetivo'];
        }

        try {
            if ($rutaClean !== '') {
                $rutaData = $this->webRutaAction->execute(
                    ruta: $rutaClean,
                    kpiClave: $kpiClave,
                    fechaInicio: null,
                    fechaCorte: $fechaCorte,
                    omitirUnitarios3m: $omitirUnitarios,
                    mesesHistorico: $mesesHistorico,
                    frecuenciaMinima: $frecuenciaMinima,
                    cantidadMinima: $cantidadMinima
                );

                foreach ($rutaData['clientes'] ?? [] as $cli) {
                    if ((int) ($cli['cliente_id'] ?? 0) === $clienteId) {
                        $cuotaCli = (float) ($cli['cuota_objetivo'] ?? 150.0);
                        if (!$cuotaExplicita) {
                            $cuotaObjetivo = $cuotaCli;
                        }
                        $objCorte = (float) ($cli['cuota_objetivo_al_corte'] ?? 0.0);
                        $objJornada = (float) ($cli['cuota_objetivo_jornada'] ?? 0.0);
                        $objetivoAlDia = $objCorte > 0 ? $objCorte : ($objJornada > 0 ? $objJornada : $cuotaCli);
                        $ventaAcumulada = (float) ($cli['venta_acumulada'] ?? 0.0);
                        $totalSugeridoRuta = (float) ($cli['total_sugerido'] ?? 0.0);
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning("GetSugeridoClienteAction: error obteniendo cuota/avance de ruta {$rutaClean}: " . $e->getMessage());
        }

        if ($cuotaObjetivo === null || $cuotaObjetivo <= 0.0) {
            $cuotaObjetivo = ($kpiClave === 'cob_core') ? 150.0 : 0.0;
        }

        // 5. Ejecutar Web Action oficial de detalle sugerido
        $detalle = $this->webDetalleAction->execute(
            clienteId: $clienteId,
            ruta: $rutaClean,
            fechaInicio: null,
            fechaCorte: $fechaCorte,
            kpiClave: $kpiClave,
            omitirUnitarios3m: $omitirUnitarios,
            mesesHistorico: $mesesHistorico,
            frecuenciaMinima: $frecuenciaMinima,
            cantidadMinima: $cantidadMinima,
            cuotaObjetivo: $cuotaObjetivo,
            diaVisita: is_string($diaVisita) ? $diaVisita : null
        );

        // 6. Consultar precios unificados en una sola consulta ligera
        $preciosPorNorm = $this->obtenerPreciosUnificados($detalle['productos'] ?? []);

        $mesesNombresCortos = [
            1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr',
            5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic',
        ];
        $carbonCorteApi = Carbon::parse($fechaCorte);
        $ymActualApi = $carbonCorteApi->format('Y-m');
        $mesesOrdenadosApi = [];
        foreach ($detalle['meses_cerrados'] ?? [] as $mc) {
            $ymMc = (string) ($mc['ym'] ?? '');
            if ($ymMc !== '') {
                $mesNum = (int) substr($ymMc, 5, 2);
                $mesesOrdenadosApi[] = [
                    'mes' => $ymMc,
                    'etiqueta' => $mesesNombresCortos[$mesNum] ?? $ymMc,
                    'es_mes_actual' => false,
                ];
            }
        }
        $mesesOrdenadosApi[] = [
            'mes' => $ymActualApi,
            'etiqueta' => $mesesNombresCortos[(int) $carbonCorteApi->month] ?? $ymActualApi,
            'es_mes_actual' => true,
        ];

        $sugeridosConOrden = [];
        $totalSugeridoBs = 0.0;
        $skusConSugerido = 0;

        foreach ($detalle['productos'] ?? [] as $prod) {
            $cantSugerida = (int) ($prod['cant_sugerida'] ?? 0);
            $cantMtd = (int) ($prod['total_cantidad_mes_actual'] ?? 0);
            $esCorePareto = (bool) ($prod['es_core_pareto'] ?? false);

            if ($cantSugerida > 0) {
                $estado = $esCorePareto ? 'Infaltable (PPA)' : 'Hábito de compra';
                $ordenGrupo = $esCorePareto ? 2 : 1;
                $pctAvance = round(($cantMtd / $cantSugerida) * 100.0, 1);

                $precioUnit = round((float) ($prod['precio_unitario'] ?? $prod['precio_ultima_compra'] ?? 0.0), 2);
                $montoSugerido = round((float) ($prod['monto_sugerido'] ?? $prod['monto_sugerido_bs'] ?? ($cantSugerida * $precioUnit)), 2);
                $skusConSugerido++;
                $totalSugeridoBs += $montoSugerido;
            } elseif ($cantMtd > 0) {
                $estado = 'Ampliación de Portafolio';
                $ordenGrupo = 3;
                $pctAvance = 0.0;
            } else {
                continue;
            }

            $mensualCantMap = [];
            $mensualMontoMap = [];
            $porFechaMap = [];

            $comprasTodas = array_merge(
                is_array($prod['compras_mes_actual'] ?? null) ? $prod['compras_mes_actual'] : [],
                is_array($prod['compras_3m'] ?? null) ? $prod['compras_3m'] : []
            );

            foreach ($comprasTodas as $cmp) {
                $fCmp = trim((string) ($cmp['fecha'] ?? ''));
                if ($fCmp === '') {
                    continue;
                }
                $ymCmp = substr($fCmp, 0, 7);
                $cCmp = (int) ($cmp['cantidad'] ?? 0);
                $mCmp = (float) ($cmp['monto_bs'] ?? 0.0);

                $mensualCantMap[$ymCmp] = ($mensualCantMap[$ymCmp] ?? 0) + $cCmp;
                $mensualMontoMap[$ymCmp] = ($mensualMontoMap[$ymCmp] ?? 0.0) + $mCmp;

                if (!isset($porFechaMap[$fCmp])) {
                    $porFechaMap[$fCmp] = [
                        'fecha' => $fCmp,
                        'cantidad' => 0,
                        'monto_bs' => 0.0,
                        'es_mes_actual' => ($ymCmp === $ymActualApi),
                    ];
                }
                $porFechaMap[$fCmp]['cantidad'] += $cCmp;
                $porFechaMap[$fCmp]['monto_bs'] += $mCmp;
            }

            $historicoMensual = [];
            foreach ($mesesOrdenadosApi as $mInfo) {
                $ymKey = $mInfo['mes'];
                $historicoMensual[] = [
                    'mes' => $ymKey,
                    'etiqueta' => $mInfo['etiqueta'],
                    'es_mes_actual' => $mInfo['es_mes_actual'],
                    'cantidad' => (int) ($mensualCantMap[$ymKey] ?? 0),
                    'monto_bs' => round((float) ($mensualMontoMap[$ymKey] ?? 0.0), 2),
                ];
            }

            krsort($porFechaMap);
            $historicoCompras = [];
            foreach ($porFechaMap as $fItem) {
                $historicoCompras[] = [
                    'fecha' => $fItem['fecha'],
                    'cantidad' => (int) $fItem['cantidad'],
                    'monto_bs' => round((float) $fItem['monto_bs'], 2),
                    'es_mes_actual' => (bool) $fItem['es_mes_actual'],
                ];
            }

            $productoStr = (string) ($prod['producto'] ?? '');
            $productoNormKey = $productoStr !== '' ? ProcessProductosIngestaAction::normalizeProductName($productoStr) : '';
            $precioInfo = $productoNormKey !== '' ? ($preciosPorNorm[$productoNormKey] ?? null) : null;

            $sugeridosConOrden[] = [
                '_orden' => $ordenGrupo,
                '_cant' => $cantSugerida,
                'item' => [
                    'producto' => $productoStr,
                    'cant_sugerida' => $cantSugerida,
                    'estado' => $estado,
                    'pct_avance' => $pctAvance,
                    'precio_lista' => $precioInfo['precio_lista'] ?? null,
                    'precio_marcaje' => $precioInfo['precio_marcaje'] ?? null,
                    'historico_mensual' => $historicoMensual,
                    'historico_compras' => $historicoCompras,
                ],
            ];
        }

        usort($sugeridosConOrden, static function (array $a, array $b): int {
            if ($a['_orden'] !== $b['_orden']) {
                return $a['_orden'] <=> $b['_orden'];
            }
            if ($a['_cant'] !== $b['_cant']) {
                return $b['_cant'] <=> $a['_cant'];
            }
            return strnatcasecmp($a['item']['producto'], $b['item']['producto']);
        });

        $sugeridos = array_map(static fn (array $row): array => $row['item'], $sugeridosConOrden);
        $totalSugeridoFinal = (float) ($detalle['resumen_cobertura']['total_monto_sugerido_bs'] ?? ($totalSugeridoBs > 0.0 ? $totalSugeridoBs : $totalSugeridoRuta));

        return [
            'status' => 'success',
            'cliente' => $clienteNombre,
            'cliente_id' => $clienteId,
            'ruta' => $rutaClean,
            'dia_visita' => $diaVisita ?: 'Sin Día',
            'objetivo_al_dia' => round($objetivoAlDia, 2),
            'venta_acumulada' => round($ventaAcumulada, 2),
            'total_sugerido' => round($totalSugeridoFinal, 2),
            'total_skus_sugeridos' => $skusConSugerido,
            'total_skus' => count($sugeridos),
            'sugeridos' => $sugeridos,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $productos
     * @return array<string, array{precio_lista: float|null, precio_marcaje: float|null}>
     */
    private function obtenerPreciosUnificados(array $productos): array
    {
        $preciosPorNorm = [];
        $normsConsulta = [];
        foreach ($productos as $pItem) {
            $pNom = trim((string) ($pItem['producto'] ?? ''));
            if ($pNom !== '') {
                $normsConsulta[ProcessProductosIngestaAction::normalizeProductName($pNom)] = true;
            }
        }
        $normsLista = array_keys($normsConsulta);

        if (empty($normsLista)) {
            return [];
        }

        try {
            $connSup = DB::connection('supervisor');
            $rowsPrecios = $connSup->table('dim_productos_precios')
                ->whereIn('producto_norm', $normsLista)
                ->select(['producto_norm', 'precio_lista', 'precio_marcaje'])
                ->get();

            foreach ($rowsPrecios as $rp) {
                $preciosPorNorm[(string) $rp->producto_norm] = [
                    'precio_lista' => $rp->precio_lista !== null ? round((float) $rp->precio_lista, 2) : null,
                    'precio_marcaje' => $rp->precio_marcaje !== null ? round((float) $rp->precio_marcaje, 2) : null,
                ];
            }

            $faltantes = array_values(array_diff($normsLista, array_keys($preciosPorNorm)));
            if (!empty($faltantes)) {
                $rowsFallback = $connSup->table('dim_productos as dp')
                    ->join('dim_productos_precios as pp', 'dp.producto_norm', '=', 'pp.producto_norm')
                    ->whereIn(DB::raw('UPPER(TRIM(dp.descripcion))'), $faltantes)
                    ->select([
                        DB::raw('UPPER(TRIM(dp.descripcion)) as desc_norm'),
                        'pp.precio_lista',
                        'pp.precio_marcaje',
                    ])
                    ->get();

                foreach ($rowsFallback as $rf) {
                    $dNorm = ProcessProductosIngestaAction::normalizeProductName((string) $rf->desc_norm);
                    if (!isset($preciosPorNorm[$dNorm])) {
                        $preciosPorNorm[$dNorm] = [
                            'precio_lista' => $rf->precio_lista !== null ? round((float) $rf->precio_lista, 2) : null,
                            'precio_marcaje' => $rf->precio_marcaje !== null ? round((float) $rf->precio_marcaje, 2) : null,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::debug('GetSugeridoClienteAction: sin precios unificados disponibles: ' . $e->getMessage());
        }

        return $preciosPorNorm;
    }
}
