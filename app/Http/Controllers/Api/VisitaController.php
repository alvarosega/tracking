<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Api\Visitas\GetUltimasVisitasClienteAction;
use App\Actions\Api\Visitas\GetVisitasClientesAction;
use App\Actions\Api\Visitas\StoreVisitaAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceClienteDetalleFechasAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceClientesRutaAction;
use App\Actions\Web\Supervisor\Ingesta\ProcessProductosIngestaAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Visitas\StoreVisitaRequest;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VisitaController extends Controller
{
    /**
     * Retorna el listado ligero de clientes de la ruta para el submódulo de Visitas en Android.
     * Marca con 'visited' a los que corresponden al día asignado hoy en días de ruteo, y 'unvisited' al resto.
     * GET /api/visitas/clientes
     */
    public function clientes(Request $request, GetVisitasClientesAction $action): JsonResponse
    {
        $user = $request->user();
        $diaParam = $request->query('dia');

        $clientes = $action->execute(
            user: $user,
            diaParam: is_string($diaParam) ? $diaParam : null
        );

        return response()->json($clientes, 200);
    }

    /**
     * Procesa y registra una visita en campo.
     * POST /api/visitas (y /api/visitas/store)
     */
    public function store(StoreVisitaRequest $request, StoreVisitaAction $action): JsonResponse
    {
        $user = $request->user();
        $result = $action->execute(
            user: $user,
            data: $request->validated(),
            photo: $request->file('photo')
        );

        return response()->json([
            'message' => $result['message'],
            'id' => $result['id'],
            'uuid' => $result['uuid'],
            'photo_url' => $result['photo_url'],
        ], $result['status_code']);
    }

    /**
     * Retorna la compra sugerida y detalle de productos para un cliente en el Módulo de Visitas.
     * Reutiliza exactamente las mismas Actions del módulo Web (GetAvanceClienteDetalleFechasAction y GetAvanceClientesRutaAction)
     * para garantizar sincronía total y cero duplicidad de lógica.
     *
     * GET/POST /api/visitas/clientes/{clienteId}/sugerido
     */
    public function sugeridoCliente(
        Request $request,
        int|string $clienteId,
        GetAvanceClienteDetalleFechasAction $webDetalleAction,
        GetAvanceClientesRutaAction $webRutaAction
    ): JsonResponse {
        $cid = (int) $clienteId;
        if ($cid <= 0) {
            return response()->json(['error' => 'ID de cliente inválido'], 400);
        }

        $user = $request->user();

        $clienteRow = DB::connection('supervisor')
            ->table('pan_ruteo')
            ->where('cliente_id', $cid)
            ->select(['cliente', 'ruta', 'dia'])
            ->first();

        $clienteNombre = $clienteRow && !empty($clienteRow->cliente) ? trim((string) $clienteRow->cliente) : null;
        if (empty($clienteNombre)) {
            $clienteNombre = DB::connection('supervisor')
                ->table('fact_ventas')
                ->where('cliente_id', $cid)
                ->value('cliente') ?: "Cliente #{$cid}";
        }

        // 1. Resolver ruta del cliente (respetando la ruta solicitada o la oficial de cartera en pan_ruteo)
        $rutaReq = $request->input('ruta');
        $rutaOficial = ($clienteRow && !empty($clienteRow->ruta)) ? strtoupper(trim((string) $clienteRow->ruta)) : null;
        $rutaUsuarioFallback = $user ? strtoupper(trim((string) ($user->ruta ?: $user->username))) : '';
        $rutaClean = !empty($rutaReq)
            ? strtoupper(trim((string) $rutaReq))
            : ($rutaOficial ?: $rutaUsuarioFallback);

        // 2. Parámetros de filtro por defecto: ventana 3 meses, frecuencia 1, cantidad mínima 4 para Cobertura Core
        $kpiClave = (string) ($request->input('kpi') ?: 'cob_core');
        $defaultFrec = 1;
        $defaultCant = ($kpiClave === 'cob_core') ? 4 : ($request->input('omitir_unitarios_3m') ? 2 : 1);
        $cantidadMinima = max(1, (int) ($request->input('cantidad_minima') ?: $defaultCant));
        $frecuenciaMinima = max(1, (int) ($request->input('frecuencia_minima') ?: $defaultFrec));
        $mesesHistorico = max(1, min(8, (int) ($request->input('meses_historico') ?: 3)));
        $omitirUnitarios = filter_var($request->input('omitir_unitarios_3m', $request->input('omitir_unitarios', false)), FILTER_VALIDATE_BOOLEAN);

        // 3. Resolver día de visita y fecha de corte opcional
        $diaVisita = $request->input('dia');
        if (empty($diaVisita) && $clienteRow) {
            $diaVisita = $clienteRow->dia;
        }
        $fechaCorte = $request->input('fecha_corte')
            ? (string) $request->input('fecha_corte')
            : Carbon::now('America/La_Paz')->toDateString();

        // 4. Resolver cuota objetivo, objetivo al día y venta acumulada del cliente según la Web Action oficial
        $cuotaObjetivo = null;
        $objetivoAlDia = 0.0;
        $ventaAcumulada = 0.0;
        $totalSugeridoRuta = 0.0;
        $cuotaExplicita = $request->has('cuota_objetivo');
        if ($cuotaExplicita) {
            $cuotaObjetivo = (float) $request->input('cuota_objetivo');
        }

        try {
            if (!empty($rutaClean)) {
                $rutaData = $webRutaAction->execute(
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
                    if ((int) ($cli['cliente_id'] ?? 0) === $cid) {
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
            Log::warning("sugeridoCliente: error obteniendo cuota/avance de ruta {$rutaClean}: " . $e->getMessage());
        }

        if ($cuotaObjetivo === null || $cuotaObjetivo <= 0.0) {
            $cuotaObjetivo = ($kpiClave === 'cob_core') ? 150.0 : 0.0;
        }

        // 5. Ejecutar la acción Web oficial de cálculo sugerido (sin replicar lógica en API)
        try {
            $detalle = $webDetalleAction->execute(
                clienteId: $cid,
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
        } catch (\Throwable $e) {
            Log::error("sugeridoCliente error ejecutando Web Action para cliente {$cid}: " . $e->getMessage(), [
                'exception' => $e,
            ]);
            return response()->json([
                'error' => 'Error al calcular sugerido de compra: ' . $e->getMessage(),
            ], 500);
        }

        // 6. Mapear únicamente los 3 estados activos generados por la lógica Web oficial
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

        // 6.1 Consultar precios unificados (precio_lista y precio_marcaje) en una sola consulta ligera
        $preciosPorNorm = [];
        $normsConsulta = [];
        foreach ($detalle['productos'] ?? [] as $pItem) {
            $pNom = trim((string) ($pItem['producto'] ?? ''));
            if ($pNom !== '') {
                $normsConsulta[ProcessProductosIngestaAction::normalizeProductName($pNom)] = true;
            }
        }
        $normsLista = array_keys($normsConsulta);

        if (!empty($normsLista)) {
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

                // Fallback: si el nombre en fact_ventas coincide con dim_productos.descripcion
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
                Log::debug("sugeridoCliente: sin precios unificados disponibles: " . $e->getMessage());
            }
        }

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
                // Excluir histórico 3M inactivo (ni sugerido ni comprado en el mes actual)
                continue;
            }

            // Construir histórico mensual (3 meses cerrados + mes actual) y detalle por fecha de compra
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

        return response()->json([
            'status' => 'success',
            'cliente' => $clienteNombre,
            'cliente_id' => $cid,
            'ruta' => $rutaClean,
            'dia_visita' => $diaVisita ?: 'Sin Día',
            'objetivo_al_dia' => round($objetivoAlDia, 2),
            'venta_acumulada' => round($ventaAcumulada, 2),
            'total_sugerido' => round($totalSugeridoFinal, 2),
            'total_skus_sugeridos' => $skusConSugerido,
            'total_skus' => count($sugeridos),
            'sugeridos' => $sugeridos,
        ], 200);
    }

    /**
     * Endpoint dedicado ligero: devuelve únicamente objetivo_al_dia y venta_acumulada
     * de un cliente específico usando la Web Action oficial (sin duplicar lógica).
     */
    public function avanceCliente(
        Request $request,
        int|string $clienteId,
        GetAvanceClientesRutaAction $webRutaAction
    ): JsonResponse {
        $cid = (int) $clienteId;
        if ($cid <= 0) {
            return response()->json(['error' => 'ID de cliente inválido'], 400);
        }

        $user = $request->user();
        $clienteRow = DB::connection('supervisor')
            ->table('pan_ruteo')
            ->where('cliente_id', $cid)
            ->select(['ruta'])
            ->first();

        $rutaReq = $request->input('ruta');
        $rutaOficial = ($clienteRow && !empty($clienteRow->ruta)) ? strtoupper(trim((string) $clienteRow->ruta)) : null;
        $rutaUsuarioFallback = $user ? strtoupper(trim((string) ($user->ruta ?: $user->username))) : '';
        $rutaClean = !empty($rutaReq)
            ? strtoupper(trim((string) $rutaReq))
            : ($rutaOficial ?: $rutaUsuarioFallback);

        $fechaCorte = $request->input('fecha_corte')
            ? (string) $request->input('fecha_corte')
            : Carbon::now('America/La_Paz')->toDateString();
        $objetivoAlDia = 0.0;
        $ventaAcumulada = 0.0;

        try {
            if (!empty($rutaClean)) {
                $rutaData = $webRutaAction->execute(
                    ruta: $rutaClean,
                    kpiClave: 'cob_core',
                    fechaInicio: null,
                    fechaCorte: $fechaCorte
                );

                foreach ($rutaData['clientes'] ?? [] as $cli) {
                    if ((int) ($cli['cliente_id'] ?? 0) === $cid) {
                        $cuotaCli = (float) ($cli['cuota_objetivo'] ?? 150.0);
                        $objCorte = (float) ($cli['cuota_objetivo_al_corte'] ?? 0.0);
                        $objJornada = (float) ($cli['cuota_objetivo_jornada'] ?? 0.0);
                        $objetivoAlDia = $objCorte > 0 ? $objCorte : ($objJornada > 0 ? $objJornada : $cuotaCli);
                        $ventaAcumulada = (float) ($cli['venta_acumulada'] ?? 0.0);
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error("avanceCliente error ejecutando Web Action para cliente {$cid}: " . $e->getMessage(), [
                'exception' => $e,
            ]);
            return response()->json([
                'error' => 'Error al calcular avance del cliente: ' . $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'cliente_id' => $cid,
            'objetivo_al_dia' => round($objetivoAlDia, 2),
            'venta_acumulada' => round($ventaAcumulada, 2),
        ], 200);
    }

    /**
     * Endpoint a nivel de RUTA: devuelve objetivo mensual, objetivo al día,
     * venta acumulada y porcentaje de avance usando la Web Action oficial.
     *
     * GET/POST /api/visitas/ruta/avance (y alias /api/ruta/avance)
     */
    public function avanceRuta(
        Request $request,
        GetAvanceClientesRutaAction $webRutaAction
    ): JsonResponse {
        $user = $request->user();
        $rutaReq = $request->input('ruta');
        $rutaUsuario = $user ? trim((string) ($user->ruta ?: $user->username)) : '';
        $rutaClean = strtoupper(trim((string) (!empty($rutaReq) ? $rutaReq : $rutaUsuario)));

        if ($rutaClean === '') {
            return response()->json(['error' => 'Ruta no definida para el usuario autenticado'], 400);
        }

        $fechaCorte = $request->input('fecha_corte')
            ? (string) $request->input('fecha_corte')
            : Carbon::now('America/La_Paz')->toDateString();

        try {
            $rutaData = $webRutaAction->execute(
                ruta: $rutaClean,
                kpiClave: 'cob_core',
                fechaInicio: null,
                fechaCorte: $fechaCorte
            );
        } catch (\Throwable $e) {
            Log::error("avanceRuta error ejecutando Web Action para ruta {$rutaClean}: " . $e->getMessage(), [
                'exception' => $e,
            ]);
            return response()->json([
                'error' => 'Error al calcular avance de la ruta: ' . $e->getMessage(),
            ], 500);
        }

        $totales = $rutaData['totales'] ?? [];
        $objetivoMensual = round((float) ($totales['objetivo_mes'] ?? 0.0), 2);
        $objetivoAlDia = round((float) ($totales['objetivo_al_corte'] ?? 0.0), 2);
        $ventaAcumulada = round((float) ($totales['venta_acumulada'] ?? 0.0), 2);
        $pctAvance = $objetivoAlDia > 0.0
            ? round(($ventaAcumulada / $objetivoAlDia) * 100.0, 1)
            : 0.0;

        return response()->json([
            'status' => 'success',
            'ruta' => $rutaClean,
            'fecha_corte' => $fechaCorte,
            'objetivo_mensual' => $objetivoMensual,
            'objetivo_al_dia' => $objetivoAlDia,
            'venta_acumulada' => $ventaAcumulada,
            'pct_avance' => $pctAvance,
        ], 200);
    }

    /**
     * Retorna el estado de las últimas visitas de un cliente combinando
     * registros de la app móvil (mysql.visitas) y del ERP (supervisor.fact_visitas).
     * Por defecto devuelve las últimas 4 visitas (configurable con ?limit=).
     *
     * GET/POST /api/visitas/clientes/{clienteId}/ultimas
     */
    public function ultimasVisitasCliente(
        Request $request,
        int|string $clienteId,
        GetUltimasVisitasClienteAction $action
    ): JsonResponse {
        $cid = (int) $clienteId;
        if ($cid <= 0) {
            return response()->json(['error' => 'ID de cliente inválido'], 400);
        }

        $limit = (int) ($request->input('limit') ?: 4);

        try {
            $result = $action->execute(
                clienteId: $cid,
                limit: $limit
            );

            return response()->json($result, 200);
        } catch (\Throwable $e) {
            Log::error("ultimasVisitasCliente error para cliente {$cid}: " . $e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'error' => 'Error al consultar últimas visitas del cliente.',
            ], 500);
        }
    }
}
