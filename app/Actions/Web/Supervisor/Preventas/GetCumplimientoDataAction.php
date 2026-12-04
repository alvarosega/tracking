<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Preventas;

use App\Actions\Web\Supervisor\Avance\GetAvanceClientesRutaAction;
use App\Actions\Web\Supervisor\Ruteo\GetCatalogoRutasAction;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GetCumplimientoDataAction
{
    private const UMBRAL_HORARIO_SEGUNDOS = 29400; // 08:10:00 (8*3600 + 10*60)
    private const UMBRAL_EFECTIVIDAD_PCT = 80.0;
    private const UMBRAL_COMPRA_MINIMA_BS = 70.0;
    private const UMBRAL_REPOSICION_PCT = 20.0;
    private const PISO_REPOSICION_PCT = 20.0;
    private const UMBRAL_AMPLIACION_PCT = 30.0;
    private const UMBRAL_COVERS_PCT = 50.0;
    private const EVALUAR_KPI6_REPOSICION = true; // KPI 6: Pedido de Reposición (Canasta Habitual 60% · 15 pts) activado
    private const EVALUAR_KPI7_AMPLIACION = false; // KPI 7: Ampliación de Portafolio queda pendiente de desarrollo (solo se evalúan 7 KPIs)
    private const EVALUAR_KPI8_COVERS = true; // KPI 8: Covers (Descuento >= 50% · 5 pts) activado

    public function __construct(
        private readonly GetCatalogoRutasAction $catalogoAction,
        private readonly GetAvanceClientesRutaAction $avanceClientesRutaAction,
    ) {}

    /**
     * Motor analítico de disciplina operativa y ejecución comercial de la fuerza de ventas.
     * Fundamentado en el Modelo Unilever DSD (Criterio Binario "Todo o Nada" sobre 100 Puntos Base).
     *
     * @param string $fecha
     * @param array<int, string> $canales
     * @param array<int, string> $rutas
     * @param bool $estrictoHorario
     * @param int $semanasHistoria
     * @param bool $validarApp
     * @return array<string, mixed>
     */
    public function execute(
        string $fecha,
        array $canales = [],
        array $rutas = [],
        bool $estrictoHorario = false,
        int $semanasHistoria = 13,
        bool $validarApp = false
    ): array {
        $validarApp = $validarApp || $estrictoHorario;
        // 1. Obtener catálogo y filtrar rutas objetivo
        $catalogoData = $this->catalogoAction->execute();
        $catalogoRutas = $catalogoData['catalogo']; // Colección de objetos ruta con vendedor, canal, etc.

        $rutasFiltradas = $rutas;
        if (!empty($canales)) {
            $rutasPorCanal = $catalogoRutas->whereIn('canal', $canales)->pluck('ruta')->toArray();
            $rutasFiltradas = !empty($rutas)
                ? array_values(array_intersect($rutas, $rutasPorCanal))
                : $rutasPorCanal;
        }

        if (empty($rutasFiltradas)) {
            $rutasFiltradas = $catalogoRutas->pluck('ruta')->toArray();
        }

        // Mapeo rápido de datos de ruta por código
        $metaRutas = $catalogoRutas->keyBy('ruta');

        @ini_set('memory_limit', '1024M');

        // 2. Cálculo del día de la semana para pan_ruteo
        $carbonFecha = Carbon::parse($fecha);
        $fechaNorm = $carbonFecha->toDateString();
        $diasMap = [
            1 => ['lunes', 'Lunes'],
            2 => ['martes', 'Martes'],
            3 => ['miercoles', 'miércoles', 'Miercoles', 'Miércoles'],
            4 => ['jueves', 'Jueves'],
            5 => ['viernes', 'Viernes'],
            6 => ['sabado', 'sábado', 'Sabado', 'Sábado'],
            7 => ['domingo', 'Domingo'],
        ];
        $diaSemana = $diasMap[$carbonFecha->dayOfWeekIso][1] ?? 'Lunes';
        $diasFiltro = $diasMap[$carbonFecha->dayOfWeekIso] ?? ['lunes', 'Lunes'];

        // 3. Extracción de Datos Heterogéneos

        // A. pan_ruteo: Cartera oficial activa asignada al día de visita
        $carteraRaw = collect();
        try {
            $carteraRaw = DB::connection('supervisor')->table('pan_ruteo as pr')
                ->whereIn(DB::raw("TRIM(UPPER(pr.ruta))"), array_map('strtoupper', array_map('trim', $rutasFiltradas)))
                ->where(function ($q) use ($diasFiltro): void {
                    $q->whereIn('pr.dia_norm', $diasFiltro)
                      ->orWhereIn('pr.dia', $diasFiltro);
                })
                ->where('pr.cliente_id', '>', 0)
                ->whereRaw("TRIM(UPPER(COALESCE(pr.estado, ''))) = 'ACTIVO'")
                ->select([
                    'pr.id',
                    'pr.ruta',
                    'pr.cliente_id',
                    'pr.vendedor',
                    'pr.vendedor_norm',
                    DB::raw("COALESCE(NULLIF(pr.cliente, ''), pr.cliente_norm, CONCAT('Cliente #', pr.cliente_id)) as cliente"),
                    DB::raw("COALESCE(pr.cliente_norm, pr.cliente) as cliente_norm"),
                    'pr.estado',
                    'pr.dia_norm',
                    'pr.direccion',
                    'pr.tipo_negocio',
                    'pr.latitud',
                    'pr.longitud',
                ])
                ->get();
        } catch (\Throwable $e) {
            Log::warning('Error consultando pan_ruteo en Cumplimiento: ' . $e->getMessage());
        }

        $carteraPorRuta = $carteraRaw->groupBy(fn ($item) => strtoupper(trim((string) $item->ruta)));

        // Mapeo de cliente a ruta oficial desde pan_ruteo (cruce por cliente, agrupado por ruta, sin tomar en cuenta vendedor)
        // Prioridad 1: Clientes programados para HOY en la cartera de cada ruta
        $clienteARutaNorm = [];
        $clienteARutaAlfa = [];

        foreach ($carteraRaw as $cRow) {
            $r = strtoupper(trim((string) $cRow->ruta));
            $n1 = $this->normalizarTexto((string) $cRow->cliente);
            $n2 = $this->normalizarTexto((string) $cRow->cliente_norm);
            $a1 = $this->normalizarAlfanumerico((string) $cRow->cliente);
            $a2 = $this->normalizarAlfanumerico((string) $cRow->cliente_norm);
            if ($n1 !== '') $clienteARutaNorm[$n1] = $r;
            if ($n2 !== '') $clienteARutaNorm[$n2] = $r;
            if ($a1 !== '') $clienteARutaAlfa[$a1] = $r;
            if ($a2 !== '') $clienteARutaAlfa[$a2] = $r;
        }

        // Prioridad 2: Otros días de la semana para clientes que no estén programados hoy
        try {
            $clientesRutasTodas = DB::connection('supervisor')->table('pan_ruteo')
                ->whereIn(DB::raw("TRIM(UPPER(ruta))"), array_map('strtoupper', array_map('trim', $rutasFiltradas)))
                ->where('cliente_id', '>', 0)
                ->whereRaw("TRIM(UPPER(COALESCE(estado, ''))) = 'ACTIVO'")
                ->select(['cliente', 'cliente_norm', 'ruta'])
                ->get();

            foreach ($clientesRutasTodas as $cRow) {
                $r = strtoupper(trim((string) $cRow->ruta));
                $n1 = $this->normalizarTexto((string) $cRow->cliente);
                $n2 = $this->normalizarTexto((string) $cRow->cliente_norm);
                $a1 = $this->normalizarAlfanumerico((string) $cRow->cliente);
                $a2 = $this->normalizarAlfanumerico((string) $cRow->cliente_norm);
                if ($n1 !== '' && !isset($clienteARutaNorm[$n1])) $clienteARutaNorm[$n1] = $r;
                if ($n2 !== '' && !isset($clienteARutaNorm[$n2])) $clienteARutaNorm[$n2] = $r;
                if ($a1 !== '' && !isset($clienteARutaAlfa[$a1])) $clienteARutaAlfa[$a1] = $r;
                if ($a2 !== '' && !isset($clienteARutaAlfa[$a2])) $clienteARutaAlfa[$a2] = $r;
            }
            unset($clientesRutasTodas);
        } catch (\Throwable $e) {
            Log::debug('Error precargando rutas de clientes en Cumplimiento: ' . $e->getMessage());
        }

        // Mapeo de vendedor a ruta para clasificar marcajes web por el empleado que realizó la visita
        $vendedorARuta = [];
        foreach ($catalogoRutas as $cRuta) {
            $r = strtoupper(trim((string) ($cRuta->ruta ?? ($cRuta['ruta'] ?? ''))));
            $vNom = trim((string) ($cRuta->vendedor ?? ($cRuta['vendedor'] ?? '')));
            $vNorm = trim((string) ($cRuta->vendedor_norm ?? ($cRuta['vendedor_norm'] ?? '')));
            if ($r !== '') {
                if ($vNom !== '') {
                    $vendedorARuta[$this->normalizarTexto($vNom)] = $r;
                    $vendedorARuta[$this->normalizarAlfanumerico($vNom)] = $r;
                }
                if ($vNorm !== '') {
                    $vendedorARuta[$this->normalizarTexto($vNorm)] = $r;
                    $vendedorARuta[$this->normalizarAlfanumerico($vNorm)] = $r;
                }
            }
        }

        try {
            $prevSuplentes = DB::connection('supervisor')->table('fact_preventas')
                ->where('fecha_norm', $fecha)
                ->whereNotNull('vendedor')
                ->where('vendedor', '!=', '')
                ->select(['ruta', 'vendedor'])
                ->distinct()
                ->get();
            foreach ($prevSuplentes as $ps) {
                $r = strtoupper(trim((string) $ps->ruta));
                $v = trim((string) $ps->vendedor);
                if ($r !== '' && $v !== '') {
                    $vendedorARuta[$this->normalizarTexto($v)] = $r;
                    $vendedorARuta[$this->normalizarAlfanumerico($v)] = $r;
                }
            }
        } catch (\Throwable $e) {
            // Ignore
        }

        // B. fact_visitas: Marcajes del sistema central (web ERP)
        $factVisitasRaw = collect();
        try {
            $rawVisitas = DB::connection('supervisor')->table('fact_visitas')
                ->where('fecha_norm', $fecha)
                ->orderBy('check_in', 'asc')
                ->get();

            $rutasTargetSet = array_flip(array_map('strtoupper', array_map('trim', $rutasFiltradas)));

            $factVisitasRaw = $rawVisitas->map(function ($row) use ($vendedorARuta, $clienteARutaNorm, $clienteARutaAlfa) {
                $e1 = $this->normalizarTexto((string) ($row->empleado ?? ''));
                $e2 = $this->normalizarTexto((string) ($row->empleado_norm ?? ''));
                $ea1 = $this->normalizarAlfanumerico((string) ($row->empleado ?? ''));
                $ea2 = $this->normalizarAlfanumerico((string) ($row->empleado_norm ?? ''));

                // Prioridad 1: Asignar a la ruta del empleado que realizó la visita
                $rutaEmp = $vendedorARuta[$e1]
                    ?? $vendedorARuta[$e2]
                    ?? $vendedorARuta[$ea1]
                    ?? $vendedorARuta[$ea2]
                    ?? null;

                if ($rutaEmp) {
                    $row->ruta = $rutaEmp;
                    return $row;
                }

                // Prioridad 2: Si no se reconoce al empleado, cruzar por cliente catalogado
                $n1 = $this->normalizarTexto((string) $row->cliente);
                $n2 = $this->normalizarTexto((string) $row->cliente_norm);
                $a1 = $this->normalizarAlfanumerico((string) $row->cliente);
                $a2 = $this->normalizarAlfanumerico((string) $row->cliente_norm);

                $row->ruta = $clienteARutaNorm[$n1]
                    ?? $clienteARutaNorm[$n2]
                    ?? $clienteARutaAlfa[$a1]
                    ?? $clienteARutaAlfa[$a2]
                    ?? null;
                return $row;
            })->filter(function ($row) use ($rutasTargetSet) {
                $r = strtoupper(trim((string) ($row->ruta ?? '')));
                return $r !== '' && isset($rutasTargetSet[$r]);
            });
            unset($rawVisitas);
        } catch (\Throwable $e) {
            Log::warning('Error consultando fact_visitas en Cumplimiento: ' . $e->getMessage());
        }

        $factVisitasPorRuta = $factVisitasRaw->groupBy(fn ($item) => strtoupper(trim((string) $item->ruta)));
        unset($factVisitasRaw);

        // C. visitas (Local MySQL): Marcajes móviles desde la app Android
        $visitasMovilRaw = collect();
        try {
            $rutasFiltradasUpper = array_values(array_unique(array_filter(
                array_map(static fn ($rf) => strtoupper(trim((string) $rf)), $rutasFiltradas),
                static fn (string $r) => $r !== ''
            )));

            $visitasMovilRaw = DB::connection('mysql')->table('visitas as v')
                ->leftJoin('users as u', 'v.user_id', '=', 'u.id')
                ->where(function ($q) use ($fecha): void {
                    $q->whereDate('v.visited_at', $fecha)
                      ->orWhere(function ($sub) use ($fecha): void {
                          $sub->whereNull('v.visited_at')
                              ->whereDate('v.created_at', $fecha);
                      });
                })
                ->where(function ($q) use ($rutasFiltradas, $rutasFiltradasUpper): void {
                    $q->whereIn('v.route', $rutasFiltradas);
                    if (!empty($rutasFiltradasUpper)) {
                        $q->orWhereIn(DB::raw("TRIM(UPPER(COALESCE(v.route, '')))"), $rutasFiltradasUpper)
                          ->orWhereIn(DB::raw("TRIM(UPPER(COALESCE(u.ruta, '')))"), $rutasFiltradasUpper)
                          ->orWhereIn(DB::raw("TRIM(UPPER(COALESCE(u.username, '')))"), $rutasFiltradasUpper);
                    }
                })
                ->where(function ($q): void {
                    $q->whereNull('v.is_opportunity')
                      ->orWhere('v.is_opportunity', 0);
                })
                ->select([
                    'v.id',
                    'v.client_id',
                    'v.route',
                    'v.status',
                    'v.comments',
                    'v.visited_at',
                    'v.created_at',
                    'v.latitude',
                    'v.longitude',
                    'v.photo_path',
                    'u.username as vendedor_movil',
                    'u.ruta as user_ruta',
                ])
                ->orderBy('v.visited_at', 'asc')
                ->get();
        } catch (\Throwable $e) {
            Log::warning('Error consultando visitas móviles en Cumplimiento: ' . $e->getMessage());
        }

        $visitasMovilPorRuta = $visitasMovilRaw->groupBy(
            fn ($item) => strtoupper(trim((string) ($item->route ?: ($item->user_ruta ?: ($item->vendedor_movil ?? '')))))
        );
        unset($visitasMovilRaw);

        // C.1 user_workdays (Local MySQL): Inicio de jornada laboral en app móvil
        $workdaysMovilRaw = collect();
        try {
            $workdaysMovilRaw = DB::table('user_workdays as uw')
                ->join('users as u', 'uw.user_id', '=', 'u.id')
                ->whereDate('uw.work_date', $fecha)
                ->whereNotNull('uw.started_at')
                ->select([
                    'uw.id',
                    'uw.user_id',
                    'uw.work_date',
                    'uw.started_at',
                    'u.username',
                    'u.ruta',
                ])
                ->orderBy('uw.started_at', 'asc')
                ->get();
        } catch (\Throwable $e) {
            Log::debug('Error consultando user_workdays en Cumplimiento: ' . $e->getMessage());
        }

        $workdaysPorRuta = $workdaysMovilRaw->groupBy(fn ($item) => strtoupper(trim((string) ($item->ruta ?: ($item->username ?? '')))));
        unset($workdaysMovilRaw);

        // D. fact_preventas: Pedidos transaccionados intra-día en tiempo real
        $preventasRaw = collect();
        try {
            $preventasRaw = DB::connection('supervisor')->table('fact_preventas')
                ->where('fecha_norm', $fecha)
                ->select([
                    'id',
                    'nro_preventa',
                    'ruta',
                    'cliente_id',
                    'codigo_cliente',
                    'cliente',
                    'vendedor',
                    'producto_id',
                    'codigo_producto',
                    'producto',
                    'categoria',
                    'cantidad',
                    'precio_lista',
                    'descuento',
                    'monto_final',
                ])
                ->get();
        } catch (\Throwable $e) {
            Log::warning('Error consultando fact_preventas en Cumplimiento: ' . $e->getMessage());
        }

        $preventasPorRuta = $preventasRaw->groupBy(fn ($item) => strtoupper(trim((string) $item->ruta)));
        $preventasPorVendedor = $preventasRaw->groupBy(fn ($item) => $this->normalizarVendedor((string) $item->vendedor));

        // E. fact_metas: Cuota volumétrica mensual asignada por ruta del mes seleccionado en el filtro
        $metasPorRuta = collect();
        try {
            $mes = (int) $carbonFecha->month;
            $anio = (int) $carbonFecha->year;
            $patrones = $this->construirPatronesMes($anio, $mes);
            $mes2d = sprintf('%02d', $mes);

            $mesesEspCompleto = [
                1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
                5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
                9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
            ];
            $mesesEspAbr = [
                1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr', 5 => 'may', 6 => 'jun',
                7 => 'jul', 8 => 'ago', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic',
            ];
            $nom = $mesesEspCompleto[$mes] ?? '';
            $abr = $mesesEspAbr[$mes] ?? '';

            $rutasUpper = array_values(array_unique(array_filter(array_map('strtoupper', array_map('trim', $rutasFiltradas)))));

            $metasPorRuta = DB::connection('supervisor')->table('fact_metas')
                ->whereIn(DB::raw("TRIM(UPPER(ruta))"), $rutasUpper)
                ->where(function ($q) use ($patrones, $nom, $abr, $anio, $mes2d): void {
                    $q->whereIn(DB::raw("LOWER(TRIM(mes))"), $patrones)
                      ->orWhere('mes', 'like', "%{$nom}%")
                      ->orWhere('mes', 'like', "%{$anio}-{$mes2d}%")
                      ->orWhere('mes', 'like', "%{$abr}%");
                })
                ->select([
                    DB::raw("TRIM(UPPER(ruta)) as ruta_clean"),
                    DB::raw("MAX(CAST(COALESCE(objetivo_de_venta, 0.0) AS DECIMAL(14, 2))) as objetivo_de_venta"),
                ])
                ->groupBy(DB::raw("TRIM(UPPER(ruta))"))
                ->get()
                ->keyBy('ruta_clean');
        } catch (\Throwable $e) {
            Log::warning('Error consultando fact_metas en Cumplimiento: ' . $e->getMessage());
        }

        // F. fact_ventas: Facturación cerrada acumulada en el mes (para cálculo de Brecha y Cuota Diaria)
        $facturadoPrevioPorRuta = collect();
        try {
            $inicioMes = $carbonFecha->copy()->startOfMonth()->toDateString();
            $facturadoPrevioPorRuta = DB::connection('supervisor')->table('fact_ventas')
                ->whereIn('ruta', $rutasFiltradas)
                ->where('fecha_norm', '>=', $inicioMes)
                ->where('fecha_norm', '<', $fecha)
                ->where(function ($q): void {
                    $q->whereNull('revertida')
                      ->orWhere(function ($sub): void {
                          $sub->where('revertida', '!=', 'Si')
                              ->where('revertida', '!=', 'SI');
                      });
                })
                ->select('ruta', DB::raw('SUM(monto_final) as total_previo'))
                ->groupBy('ruta')
                ->pluck('total_previo', 'ruta');
        } catch (\Throwable $e) {
            Log::warning('Error consultando facturado acumulado en fact_ventas: ' . $e->getMessage());
        }

        // G. Historial de 13 semanas (91 días) para Reposición y Ampliación de Portafolio
        $compradoresIds = $preventasRaw->pluck('cliente_id')->unique()->filter()->toArray();
        $historial90DiasPorCliente = [];

        if ((self::EVALUAR_KPI6_REPOSICION || self::EVALUAR_KPI7_AMPLIACION) && !empty($compradoresIds)) {
            $diasVentana = max(7, ($semanasHistoria > 0 ? $semanasHistoria : 13) * 7);
            $fechaInicio90 = $carbonFecha->copy()->subDays($diasVentana)->toDateString();
            $fechaFin90 = $carbonFecha->copy()->subDays(1)->toDateString();

            try {
                // 1. Historial de compras desde fact_ventas (ERP real Cobertura Core)
                $histVentas = DB::connection('supervisor')->table('fact_ventas')
                    ->whereIn('cliente_id', $compradoresIds)
                    ->where('fecha_norm', '>=', $fechaInicio90)
                    ->where('fecha_norm', '<=', $fechaFin90)
                    ->where('monto_final', '>', 0)
                    ->where(function ($q): void {
                        $q->whereNull('revertida')->orWhere('revertida', '!=', 'Si');
                    })
                    ->select([
                        'cliente_id',
                        DB::raw("COALESCE(TRIM(codigo), '') as codigo_producto"),
                        DB::raw("COALESCE(TRIM(producto), '') as producto"),
                        DB::raw("COALESCE(TRIM(categoria), 'GENERAL') as categoria"),
                        DB::raw("COUNT(DISTINCT fecha_norm) as frecuencia_compra"),
                    ])
                    ->groupBy('cliente_id', DB::raw("COALESCE(TRIM(codigo), '')"), DB::raw("COALESCE(TRIM(producto), '')"), DB::raw("COALESCE(TRIM(categoria), 'GENERAL')"))
                    ->get();

                foreach ($histVentas as $hv) {
                    $cId = (int) $hv->cliente_id;
                    if (!isset($historial90DiasPorCliente[$cId])) {
                        $historial90DiasPorCliente[$cId] = [
                            'skus' => [],
                            'keys' => [],
                            'keys_map' => [],
                            'canonical_keys' => [],
                            'categorias' => [],
                            'total_lineas' => 0,
                        ];
                    }
                    $cod = trim((string) $hv->codigo_producto);
                    $prodNorm = mb_strtolower(trim((string) $hv->producto));
                    $freq = max(1, (int) ($hv->frecuencia_compra ?? 1));

                    $canonicalKey = $cod !== '' ? "cod_{$cod}" : ($prodNorm !== '' ? "nom_{$prodNorm}" : '');
                    if ($canonicalKey !== '') {
                        $historial90DiasPorCliente[$cId]['canonical_keys'][$canonicalKey] = max($freq, (int) ($historial90DiasPorCliente[$cId]['canonical_keys'][$canonicalKey] ?? 0));
                    }

                    if ($cod !== '') {
                        $historial90DiasPorCliente[$cId]['skus'][$cod] = true;
                        $historial90DiasPorCliente[$cId]['keys']["cod_{$cod}"] = true;
                        if ($canonicalKey !== '') {
                            $historial90DiasPorCliente[$cId]['keys_map']["cod_{$cod}"] = $canonicalKey;
                        }
                    }
                    if ($prodNorm !== '') {
                        $historial90DiasPorCliente[$cId]['keys']["nom_{$prodNorm}"] = true;
                        if ($canonicalKey !== '') {
                            $historial90DiasPorCliente[$cId]['keys_map']["nom_{$prodNorm}"] = $canonicalKey;
                        }
                    }
                    if (!empty($hv->categoria)) {
                        $historial90DiasPorCliente[$cId]['categorias'][trim(strtoupper((string) $hv->categoria))] = true;
                    }
                    $historial90DiasPorCliente[$cId]['total_lineas']++;
                }
                unset($histVentas);

                // 2. Complementar con compras registradas en fact_preventas (ventana seleccionada de semanas)
                $histPrev = DB::connection('supervisor')->table('fact_preventas')
                    ->whereIn('cliente_id', $compradoresIds)
                    ->where('fecha_norm', '>=', $fechaInicio90)
                    ->where('fecha_norm', '<=', $fechaFin90)
                    ->where('monto_final', '>', 0)
                    ->select([
                        'cliente_id',
                        'producto_id',
                        DB::raw("COALESCE(TRIM(codigo_producto), '') as codigo_producto"),
                        DB::raw("COALESCE(TRIM(producto), '') as producto"),
                        DB::raw("COALESCE(TRIM(categoria), 'GENERAL') as categoria"),
                        DB::raw("COUNT(DISTINCT fecha_norm) as frecuencia_compra"),
                    ])
                    ->groupBy('cliente_id', 'producto_id', DB::raw("COALESCE(TRIM(codigo_producto), '')"), DB::raw("COALESCE(TRIM(producto), '')"), DB::raw("COALESCE(TRIM(categoria), 'GENERAL')"))
                    ->get();

                foreach ($histPrev as $hp) {
                    $cId = (int) $hp->cliente_id;
                    if (!isset($historial90DiasPorCliente[$cId])) {
                        $historial90DiasPorCliente[$cId] = [
                            'skus' => [],
                            'keys' => [],
                            'keys_map' => [],
                            'canonical_keys' => [],
                            'categorias' => [],
                            'total_lineas' => 0,
                        ];
                    }
                    $cod = trim((string) $hp->codigo_producto);
                    $pid = (int) $hp->producto_id;
                    $prodNorm = mb_strtolower(trim((string) $hp->producto));
                    $freq = max(1, (int) ($hp->frecuencia_compra ?? 1));

                    $canonicalKey = $cod !== '' ? "cod_{$cod}" : ($pid > 0 ? "id_{$pid}" : ($prodNorm !== '' ? "nom_{$prodNorm}" : ''));
                    if ($canonicalKey !== '') {
                        $historial90DiasPorCliente[$cId]['canonical_keys'][$canonicalKey] = max($freq, (int) ($historial90DiasPorCliente[$cId]['canonical_keys'][$canonicalKey] ?? 0));
                    }

                    if ($cod !== '') {
                        $historial90DiasPorCliente[$cId]['skus'][$cod] = true;
                        $historial90DiasPorCliente[$cId]['keys']["cod_{$cod}"] = true;
                        if ($canonicalKey !== '') {
                            $historial90DiasPorCliente[$cId]['keys_map']["cod_{$cod}"] = $canonicalKey;
                        }
                    }
                    if ($pid > 0) {
                        $historial90DiasPorCliente[$cId]['keys']["id_{$pid}"] = true;
                        if ($canonicalKey !== '') {
                            $historial90DiasPorCliente[$cId]['keys_map']["id_{$pid}"] = $canonicalKey;
                        }
                    }
                    if ($prodNorm !== '') {
                        $historial90DiasPorCliente[$cId]['keys']["nom_{$prodNorm}"] = true;
                        if ($canonicalKey !== '') {
                            $historial90DiasPorCliente[$cId]['keys_map']["nom_{$prodNorm}"] = $canonicalKey;
                        }
                    }
                    if (!empty($hp->categoria)) {
                        $historial90DiasPorCliente[$cId]['categorias'][trim(strtoupper((string) $hp->categoria))] = true;
                    }
                    $historial90DiasPorCliente[$cId]['total_lineas']++;
                }
                unset($histPrev);
            } catch (\Throwable $e) {
                Log::warning('Error consultando historial 90 días en Cumplimiento: ' . $e->getMessage());
            }
        }

        // 4. Cálculo de Días Hábiles y Divisor en base al día seleccionado (para KPI 3)
        $inicioMes = $carbonFecha->copy()->startOfMonth()->toDateString();
        $esDiciembre2026 = ($carbonFecha->format('Y-m') === '2026-12');
        $diasTotales = 25;
        if ($esDiciembre2026) {
            // Excepción operativa Diciembre 2026: solo se trabaja hasta el 19 de diciembre (Lun-Sáb = 17 días hábiles)
            $diasTotales = 0;
            $cursorCal = $carbonFecha->copy()->startOfMonth();
            $finOperativoDic = $carbonFecha->copy()->setDay(19);
            while ($cursorCal->lte($finOperativoDic)) {
                if ($cursorCal->dayOfWeek !== Carbon::SUNDAY) {
                    $diasTotales++;
                }
                $cursorCal->addDay();
            }
            $diasTotales = max(1, $diasTotales);
        } else {
            try {
                $rowCal = DB::connection('supervisor')->table('dim_calendario_mensual')
                    ->where('year', (int) $carbonFecha->year)
                    ->where('month', (int) $carbonFecha->month)
                    ->first();
                if ($rowCal && isset($rowCal->dias_habiles)) {
                    $diasTotales = (int) $rowCal->dias_habiles;
                }
            } catch (\Throwable) {
                // Default 25
            }
        }

        $diasOperados = 1;
        try {
            $diasOperados = DB::connection('supervisor')->table('fact_preventas')
                ->where('fecha_norm', '>=', $inicioMes)
                ->where('fecha_norm', '<=', $fecha)
                ->where('monto_final', '>', 0)
                ->distinct()
                ->count('fecha_norm');
        } catch (\Throwable) {
            $diasOperados = 1;
        }

        $diasHabilesRestantes = max(1, $diasTotales - $diasOperados);
        // En Diciembre 2026 se resta 1 día (la última preventa del 19 no cuenta); resto de meses mantiene -2
        $divisorPreventa = $esDiciembre2026
            ? max(1, $diasHabilesRestantes - 1)
            : max(1, $diasHabilesRestantes - 2);

        // 4.1 Calcular objetivo acumulado a la fecha por ruta usando NEXO (Waterfilling + calendario hasta 19 dic)
        $metasRutaFloatMap = [];
        foreach ($metasPorRuta as $rKey => $mObj) {
            $rUpper = strtoupper(trim((string) $rKey));
            $valMeta = is_array($mObj) ? (float) ($mObj['objetivo_de_venta'] ?? 0.0) : (float) ($mObj->objetivo_de_venta ?? 0.0);
            if ($rUpper !== '' && $valMeta > 0.0) {
                $metasRutaFloatMap[$rUpper] = $valMeta;
            }
        }
        $objetivosAlCortePorRuta = [];
        try {
            $objetivosAlCortePorRuta = $this->avanceClientesRutaAction->calcularObjetivosAlCorteRutas(
                rutas: $rutasFiltradas,
                fechaCorte: $fecha,
                metasPorRutaMap: $metasRutaFloatMap
            );
        } catch (\Throwable $e) {
            Log::warning('Error calculando objetivos al corte NEXO en Cumplimiento: ' . $e->getMessage());
        }

        // 5. Evaluación Exhaustiva de los 8 KPIs por Ruta
        $rutasEvaluadas = [];

        foreach ($rutasFiltradas as $rutaCodigo) {
            $infoRuta = $metaRutas->get($rutaCodigo);
            $vendedor = is_array($infoRuta) ? ($infoRuta['vendedor'] ?? 'Sin Asignar') : ($infoRuta?->vendedor ?? 'Sin Asignar');
            $canal = is_array($infoRuta) ? ($infoRuta['canal'] ?? 'TDB') : ($infoRuta?->canal ?? 'TDB');

            // Colecciones locales de la ruta
            $rutaUpper = strtoupper(trim((string) $rutaCodigo));
            $carteraRuta = $carteraPorRuta->get($rutaCodigo, collect());
            $visitasWebRuta = $factVisitasPorRuta->get($rutaUpper, collect());
            $visitasMovilRuta = $visitasMovilPorRuta->get($rutaUpper, collect());
            $preventasRuta = $preventasPorRuta->get($rutaUpper, collect());

            // Preventas asignadas estrictamente al vendedor de la ruta (sin replicar en otras rutas)
            $vendedorNorm = $this->normalizarVendedor($vendedor);
            $vendedorValido = ($vendedorNorm !== '' && !in_array($vendedorNorm, ['sin vendedor', 'sin asignar', 'no asignado', 'prueba'], true));

            if ($vendedorValido) {
                // Solo las preventas realizadas por este vendedor
                $preventasVendedor = $preventasPorVendedor->get($vendedorNorm, collect());
            } else {
                // Rutas sin vendedor asignado: únicamente preventas sin vendedor identificado
                $preventasVendedor = $preventasRuta->filter(function ($p) {
                    $vP = $this->normalizarVendedor((string) ($p->vendedor ?? ''));
                    return $vP === '' || in_array($vP, ['sin vendedor', 'sin asignar', 'no asignado', 'prueba'], true);
                });
            }

            // ----------------------------------------------------
            // KPI 1: Horario de Ingreso (10 Puntos)
            // ----------------------------------------------------
            $primerCheckinWeb = null;
            $horaWeb = null;
            $segundosWeb = null;

            // Recorrer todas las visitas web de la ruta para encontrar el primer check-in válido
            foreach ($visitasWebRuta as $vw) {
                $h = $this->extraerHoraString($vw->check_in ?? null);
                if ($h && $h !== '00:00:00' && $h !== '00:00') {
                    $sec = $this->horaASegundos($h);
                    if ($sec !== null && $sec >= 18000) { // >= 05:00:00
                        if ($segundosWeb === null || $sec < $segundosWeb) {
                            $segundosWeb = $sec;
                            $horaWeb = $h;
                            $primerCheckinWeb = $h;
                        }
                    }
                }
            }

            $primerCheckinMovil = null;
            $horaMovil = null;
            $segundosMovil = null;

            // 1. Revisar inicio de jornada en la app (user_workdays)
            $workdaysRuta = $workdaysPorRuta->get($rutaUpper, collect());
            foreach ($workdaysRuta as $w) {
                $h = $this->extraerHoraString($w->started_at ?? null);
                if ($h && $h !== '00:00:00' && $h !== '00:00') {
                    $sec = $this->horaASegundos($h);
                    if ($sec !== null && $sec >= 18000) {
                        if ($segundosMovil === null || $sec < $segundosMovil) {
                            $segundosMovil = $sec;
                            $horaMovil = $h;
                            $primerCheckinMovil = $h;
                        }
                    }
                }
            }

            // 2. Recorrer todas las visitas móviles de la ruta para encontrar el primer check-in válido
            foreach ($visitasMovilRuta as $vm) {
                $h = $this->extraerHoraString($vm->visited_at ?? null);
                if ($h && $h !== '00:00:00' && $h !== '00:00') {
                    $sec = $this->horaASegundos($h);
                    if ($sec !== null && $sec >= 18000) {
                        if ($segundosMovil === null || $sec < $segundosMovil) {
                            $segundosMovil = $sec;
                            $horaMovil = $h;
                            $primerCheckinMovil = $h;
                        }
                    }
                }
            }

            $kpi1Cumple = false;
            $kpi1Puntos = 0;
            $kpi1Estado = 'Sin Marcación';
            $kpi1RetrasoMin = 0;

            if (!$validarApp) {
                // Modo Solo Web: Solo cuenta la marcación registrada en Web (fact_visitas)
                if ($segundosWeb !== null) {
                    if ($segundosWeb <= self::UMBRAL_HORARIO_SEGUNDOS) {
                        $kpi1Cumple = true;
                        $kpi1Puntos = 10;
                        $kpi1Estado = 'Puntual (Web)';
                    } else {
                        $kpi1Cumple = false;
                        $kpi1Puntos = 0;
                        $kpi1Estado = 'Atrasado';
                        $kpi1RetrasoMin = (int) round(($segundosWeb - self::UMBRAL_HORARIO_SEGUNDOS) / 60);
                    }
                } else {
                    $kpi1Cumple = false;
                    $kpi1Puntos = 0;
                    $kpi1Estado = 'Sin Marcación Web';
                }
            } else {
                // Modo Web y App: Cuenta el primer contacto válido registrado entre Web y App móvil
                $mejorSegundos = null;
                $mejorHora = null;

                if ($segundosWeb !== null && $segundosMovil !== null) {
                    if ($segundosWeb <= $segundosMovil) {
                        $mejorSegundos = $segundosWeb;
                        $mejorHora = $horaWeb;
                    } else {
                        $mejorSegundos = $segundosMovil;
                        $mejorHora = $horaMovil;
                    }
                } elseif ($segundosWeb !== null) {
                    $mejorSegundos = $segundosWeb;
                    $mejorHora = $horaWeb;
                } elseif ($segundosMovil !== null) {
                    $mejorSegundos = $segundosMovil;
                    $mejorHora = $horaMovil;
                }

                if ($mejorSegundos !== null) {
                    if ($mejorSegundos <= self::UMBRAL_HORARIO_SEGUNDOS) {
                        $kpi1Cumple = true;
                        $kpi1Puntos = 10;
                        $kpi1Estado = 'Puntual (Web+App)';
                    } else {
                        $kpi1Cumple = false;
                        $kpi1Puntos = 0;
                        $kpi1Estado = 'Atrasado';
                        $kpi1RetrasoMin = (int) round(($mejorSegundos - self::UMBRAL_HORARIO_SEGUNDOS) / 60);
                    }
                }
            }

            // ----------------------------------------------------
            // KPI 2: Clientes Visitados (5 Puntos)
            // Cartera Plan: Clientes de pan_ruteo para la ruta hoy
            // Visitados: Clientes registrados en fact_visitas cruzados por cliente
            // ----------------------------------------------------
            $carteraPlanClientes = $carteraRuta;
            $cPlanCount = $carteraPlanClientes->count();

            // Clientes del plan de hoy indexados por nombre normalizado a su cliente_id
            $planClientesKeys = [];
            foreach ($carteraRuta as $cRow) {
                $cid = (int) $cRow->cliente_id;
                $n1 = $this->normalizarTexto((string) $cRow->cliente);
                $n2 = $this->normalizarTexto((string) $cRow->cliente_norm);
                $a1 = $this->normalizarAlfanumerico((string) $cRow->cliente);
                $a2 = $this->normalizarAlfanumerico((string) $cRow->cliente_norm);
                if ($n1 !== '') $planClientesKeys[$n1] = $cid;
                if ($n2 !== '') $planClientesKeys[$n2] = $cid;
                if ($a1 !== '') $planClientesKeys[$a1] = $cid;
                if ($a2 !== '') $planClientesKeys[$a2] = $cid;
            }

            // Conteo de visitas únicas integrando Web (fact_visitas) y App Móvil (visitas)
            $visitasDetallePorCliente = [];
            $visitadosPlanUnicos = [];
            $visitadosFueraPlanUnicos = [];
            $visitadosWebUnicos = [];
            $visitadosAppUnicos = [];

            // 1. Visitas Web (fact_visitas)
            foreach ($visitasWebRuta as $vw) {
                $n1 = $this->normalizarTexto((string) $vw->cliente);
                $n2 = $this->normalizarTexto((string) $vw->cliente_norm);
                $a1 = $this->normalizarAlfanumerico((string) $vw->cliente);
                $a2 = $this->normalizarAlfanumerico((string) $vw->cliente_norm);

                $keyNom = $n1 ?: ($n2 ?: ($a1 ?: $a2));
                if ($keyNom === '') {
                    continue;
                }

                $cId = $planClientesKeys[$n1]
                    ?? $planClientesKeys[$n2]
                    ?? $planClientesKeys[$a1]
                    ?? $planClientesKeys[$a2]
                    ?? null;

                $detalleKey = $cId ?: 'fp_' . md5($keyNom);

                if (!isset($visitasDetallePorCliente[$detalleKey])) {
                    $visitasDetallePorCliente[$detalleKey] = [
                        'cliente_id' => $cId,
                        'cliente_nombre' => $vw->cliente ?? $keyNom,
                        'check_in' => $vw->check_in,
                        'check_in_web' => $vw->check_in,
                        'check_in_app' => null,
                        'hora_web' => $vw->check_in,
                        'hora_app' => null,
                        'check_out' => $vw->check_out ?? null,
                        'tiempo_pdv' => $vw->tiempo_pdv ?? null,
                        'origen' => 'WEB',
                        'fotos_count' => 0,
                    ];
                }

                if ($cId !== null) {
                    $visitadosPlanUnicos[$cId] = true;
                    $visitadosWebUnicos[$cId] = true;
                } else {
                    $visitadosFueraPlanUnicos[$keyNom] = true;
                }
            }

            // 2. Visitas App Móvil (visitas)
            foreach ($visitasMovilRuta as $vm) {
                $cId = (int) ($vm->client_id ?? 0);
                $hMovil = $this->extraerHoraString($vm->visited_at ?? null);
                $hasPhoto = !empty($vm->photo_path);

                if ($cId > 0) {
                    $enPlan = $carteraPlanClientes->contains('cliente_id', $cId);
                    $detalleKey = $cId;

                    if ($enPlan) {
                        $visitadosPlanUnicos[$cId] = true;
                        $visitadosAppUnicos[$cId] = true;
                    } else {
                        $visitadosFueraPlanUnicos["vm_{$cId}"] = true;
                    }
                } else {
                    $detalleKey = 'vm_' . $vm->id;
                    $visitadosFueraPlanUnicos[$detalleKey] = true;
                }

                if (isset($visitasDetallePorCliente[$detalleKey])) {
                    $visitasDetallePorCliente[$detalleKey]['origen'] = 'WEB+APP';
                    $visitasDetallePorCliente[$detalleKey]['check_in_app'] = $hMovil;
                    $visitasDetallePorCliente[$detalleKey]['hora_app'] = $hMovil;
                    if ($hasPhoto) {
                        $visitasDetallePorCliente[$detalleKey]['fotos_count']++;
                    }
                    if (empty($visitasDetallePorCliente[$detalleKey]['check_in']) || ($hMovil && strcmp($hMovil, $visitasDetallePorCliente[$detalleKey]['check_in']) < 0)) {
                        $visitasDetallePorCliente[$detalleKey]['check_in'] = $hMovil;
                    }
                } else {
                    $cRow = $cId > 0 ? $carteraPlanClientes->firstWhere('cliente_id', $cId) : null;
                    $visitasDetallePorCliente[$detalleKey] = [
                        'cliente_id' => $cId > 0 ? $cId : null,
                        'cliente_nombre' => $cRow ? $cRow->cliente : "Cliente #{$cId}",
                        'check_in' => $hMovil,
                        'check_in_web' => null,
                        'check_in_app' => $hMovil,
                        'hora_web' => null,
                        'hora_app' => $hMovil,
                        'check_out' => null,
                        'tiempo_pdv' => null,
                        'origen' => 'APP',
                        'fotos_count' => $hasPhoto ? 1 : 0,
                    ];
                }
            }

            $visitadosWebCount = count($visitadosWebUnicos);
            $visitadosAppCount = count($visitadosAppUnicos);

            if (!$validarApp) {
                // Modo Solo Web: Únicamente visitas Web (fact_visitas) cuentan para el score
                $vActivosCount = $visitadosWebCount;
            } else {
                // Modo Web y App: Cuentan visitas Web + App móvil unificadas
                $vActivosCount = count($visitadosPlanUnicos);
            }

            $fueraDePlanCount = count($visitadosFueraPlanUnicos);
            $visitadosTotalCount = $vActivosCount + $fueraDePlanCount;
            $inactivosVisitadosCount = 0;

            $kpi2Cumple = ($cPlanCount > 0) ? ($vActivosCount >= $cPlanCount) : ($vActivosCount > 0);
            $kpi2Puntos = $kpi2Cumple ? 5 : 0;
            $coberturaVisitasPct = ($cPlanCount > 0) ? round(($vActivosCount / $cPlanCount) * 100, 1) : 0.0;

            // ----------------------------------------------------
            // KPI 3: Cumplimiento de Objetivo Diario (10 Puntos)
            // Opción 2 unificada con NEXO: Meta del día = max(0, Objetivo a la fecha - Venta acumulada)
            // ----------------------------------------------------
            $rutaClean = trim(strtoupper((string) $rutaCodigo));
            $metaRutaObj = $metasPorRuta->get($rutaClean) ?? $metasPorRuta->get($rutaCodigo);
            $metaMensual = $metaRutaObj ? (float) (is_array($metaRutaObj) ? ($metaRutaObj['objetivo_de_venta'] ?? 0.0) : ($metaRutaObj->objetivo_de_venta ?? 0.0)) : 0.0;
            $nexoRutaInfo = $objetivosAlCortePorRuta[$rutaClean] ?? null;
            $objetivoAlDiaRuta = is_array($nexoRutaInfo) ? (float) ($nexoRutaInfo['objetivo_al_corte'] ?? 0.0) : (float) ($nexoRutaInfo ?? 0.0);
            $facturadoPrevio = is_array($nexoRutaInfo)
                ? (float) ($nexoRutaInfo['venta_acumulada'] ?? 0.0)
                : (float) ($facturadoPrevioPorRuta[$rutaCodigo] ?? $facturadoPrevioPorRuta[$rutaClean] ?? 0.0);
            $brecha = max(0.0, $metaMensual - $facturadoPrevio);
            if ($metaMensual > 0.0 && $objetivoAlDiaRuta > 0.0) {
                $cuotaDiaria = round(max(0.0, $objetivoAlDiaRuta - $facturadoPrevio), 2);
            } else {
                $cuotaDiaria = ($metaMensual > 0.0) ? round($brecha / $divisorPreventa, 2) : 0.0;
            }

            // Venta Preventa Hoy (evaluada por el vendedor asignado o fallback por ruta)
            $ventaPreventaHoy = (float) $preventasVendedor->sum('monto_final');

            $yaCumplioAlDia = ($metaMensual > 0.0 && $objetivoAlDiaRuta > 0.0 && $facturadoPrevio >= $objetivoAlDiaRuta);
            $kpi3Cumple = $yaCumplioAlDia
                ? true
                : (($cuotaDiaria > 0.0) ? ($ventaPreventaHoy >= $cuotaDiaria) : ($ventaPreventaHoy > 0.0));
            $kpi3Puntos = $kpi3Cumple ? 10 : 0;
            $alcanceObjetivoPct = $yaCumplioAlDia
                ? 100.0
                : (($cuotaDiaria > 0.0) ? round(($ventaPreventaHoy / $cuotaDiaria) * 100, 1) : ($ventaPreventaHoy > 0.0 ? 100.0 : 0.0));

            // ----------------------------------------------------
            // KPI 4: Efectividad Comercial (30 Puntos)
            // Cartera Plan: Clientes de pan_ruteo para la ruta hoy
            // Compradores: Preventas emitidas por el vendedor asignado
            // Efectividad: Compradores / Cartera Plan
            // ----------------------------------------------------
            $preventasPorCliente = $preventasVendedor->groupBy('cliente_id');
            $compradoresIdsRuta = $preventasPorCliente->keys()->map(fn ($id) => (int) $id)->toArray();
            $totalCompradores = count($compradoresIdsRuta);

            $efectividadPct = ($cPlanCount > 0) ? round(($totalCompradores / $cPlanCount) * 100, 1) : 0.0;
            $kpi4Cumple = ($efectividadPct >= self::UMBRAL_EFECTIVIDAD_PCT);
            $kpi4Puntos = $kpi4Cumple ? 30 : 0;

            // Desglose de tickets sobre/bajo 70 Bs
            $compradoresSobre70 = 0;
            $compradoresBajo70 = 0;
            $clientesAuditoriaTickets = [];

            foreach ($preventasPorCliente as $cId => $itemsCliente) {
                $montoCliente = (float) $itemsCliente->sum('monto_final');
                $clienteInfo = $carteraRuta->firstWhere('cliente_id', $cId);
                $primerItem = $itemsCliente->first();

                $conforme70 = ($montoCliente >= self::UMBRAL_COMPRA_MINIMA_BS);
                if ($conforme70) {
                    $compradoresSobre70++;
                } else {
                    $compradoresBajo70++;
                }

                $clientesAuditoriaTickets[(int) $cId] = [
                    'cliente_id' => (int) $cId,
                    'codigo_cliente' => $primerItem->codigo_cliente ?? ($clienteInfo->codigo_cliente ?? $cId),
                    'cliente' => $primerItem->cliente ?? ($clienteInfo->cliente ?? "Cliente #{$cId}"),
                    'direccion' => $clienteInfo->direccion ?? 'Sin dirección',
                    'monto_total' => round($montoCliente, 2),
                    'items_count' => $itemsCliente->count(),
                    'conforme_70' => $conforme70,
                    'deficit_70' => $conforme70 ? 0.0 : round(self::UMBRAL_COMPRA_MINIMA_BS - $montoCliente, 2),
                ];
            }

            // ----------------------------------------------------
            // KPI 5: Compra Mínima Diaria de 70 Bs (5 Puntos)
            // ----------------------------------------------------
            // Regla Estricta: La ruta debe tener compradores y el 100% debe acumular >= 70 Bs
            $kpi5Cumple = ($totalCompradores > 0 && $compradoresBajo70 === 0);
            $kpi5Puntos = $kpi5Cumple ? 5 : 0;

            // ----------------------------------------------------
            // KPI 6: Pedido de Reposición (15 Puntos · Match Ponderado f_i)
            // ----------------------------------------------------
            $totalSkusEsperadosRuta = 0;
            $totalSkusMatchRuta = 0;
            $totalSkusFueraCanastaRuta = 0;
            $totalPuntosEsperadosRuta = 0;
            $totalPuntosMatchRuta = 0;
            $tiendasEvaluadasRepo = 0;
            $tiendasNuevasRepo = 0;
            $detalleReposicionTiendas = [];

            // ----------------------------------------------------
            // KPI 6: Pedido de Reposición (15 Puntos · Criterio Binario >= 20%)
            // Evaluación con la misma lógica de Cobertura Core (GetDetalleReposicionRutaAction)
            // ----------------------------------------------------
            if (self::EVALUAR_KPI6_REPOSICION) {
                foreach ($preventasPorCliente as $cId => $itemsCliente) {
                    $cIdInt = (int) $cId;
                    $historial = $historial90DiasPorCliente[$cIdInt] ?? null;
                    $canonicalKeys = $historial['canonical_keys'] ?? []; // [$canonicalKey => $pesoFi]
                    $tieneBase = !empty($canonicalKeys);

                    $skusBaseCount = count($canonicalKeys);
                    $puntosEsperadosTienda = 0;
                    foreach ($canonicalKeys as $cKey => $pesoFi) {
                        $puntosEsperadosTienda += (int) $pesoFi;
                    }

                    $matchesCliente = 0;
                    $fueraCanastaCliente = 0;
                    $puntosMatchTienda = 0;
                    $matchedCanonicalKeys = [];

                    foreach ($itemsCliente as $it) {
                        $cod = trim((string) ($it->codigo_producto ?? ''));
                        $pid = (int) ($it->producto_id ?? 0);
                        $prodNorm = mb_strtolower(trim((string) ($it->producto ?? '')));

                        $matchedCanonicalKey = null;
                        if ($tieneBase) {
                            if ($cod !== '' && isset($historial['keys_map']["cod_{$cod}"])) {
                                $matchedCanonicalKey = $historial['keys_map']["cod_{$cod}"];
                            } elseif ($pid > 0 && isset($historial['keys_map']["id_{$pid}"])) {
                                $matchedCanonicalKey = $historial['keys_map']["id_{$pid}"];
                            } elseif ($prodNorm !== '' && isset($historial['keys_map']["nom_{$prodNorm}"])) {
                                $matchedCanonicalKey = $historial['keys_map']["nom_{$prodNorm}"];
                            }
                        }

                        if ($matchedCanonicalKey !== null && isset($canonicalKeys[$matchedCanonicalKey])) {
                            $matchesCliente++;
                            if (!isset($matchedCanonicalKeys[$matchedCanonicalKey])) {
                                $matchedCanonicalKeys[$matchedCanonicalKey] = true;
                                $puntosMatchTienda += (int) $canonicalKeys[$matchedCanonicalKey];
                            }
                        } else {
                            $fueraCanastaCliente++;
                        }
                    }

                    // Regla de Cliente Nuevo o Recuperado (Puntos Esperados Tienda = 0)
                    $esNeutro = !$tieneBase || $puntosEsperadosTienda === 0;

                    if (!$esNeutro) {
                        $pctTienda = round(($puntosMatchTienda / $puntosEsperadosTienda) * 100.0, 1);
                        $cumpleTienda = ($pctTienda >= 60.0);

                        $totalPuntosEsperadosRuta += $puntosEsperadosTienda;
                        $totalPuntosMatchRuta += $puntosMatchTienda;
                        $tiendasEvaluadasRepo++;
                    } else {
                        // Neutro (Excluido): Aporta 0 al numerador y 0 al denominador de la ruta
                        $pctTienda = null;
                        $cumpleTienda = null;
                        $tiendasNuevasRepo++;
                    }

                    $totalSkusEsperadosRuta += $skusBaseCount;
                    $totalSkusMatchRuta += $matchesCliente;
                    $totalSkusFueraCanastaRuta += $fueraCanastaCliente;

                    $primerItem = $itemsCliente->first();
                    $detalleReposicionTiendas[] = [
                        'cliente_id' => $cIdInt,
                        'codigo_cliente' => $primerItem->codigo_cliente ?? (string) $cIdInt,
                        'cliente' => $primerItem->cliente ?? "Cliente #{$cIdInt}",
                        'tiene_base_historica' => $tieneBase,
                        'es_neutro' => $esNeutro,
                        'puntos_esperados' => $puntosEsperadosTienda,
                        'puntos_match' => $puntosMatchTienda,
                        'skus_esperados' => $skusBaseCount,
                        'skus_con_match' => $matchesCliente,
                        'skus_fuera_canasta' => $fueraCanastaCliente,
                        'porcentaje_reposicion' => $pctTienda,
                        'cumple' => $cumpleTienda,
                    ];
                }

                // Paso 2: Porcentaje de Reposición del Día de la Ruta (Ponderado Global de Puntos)
                if ($totalPuntosEsperadosRuta > 0) {
                    $tasaReposicion = round(($totalPuntosMatchRuta / $totalPuntosEsperadosRuta) * 100.0, 1);
                } elseif ($totalCompradores > 0) {
                    // Caso de borde único: 100% de las tiendas son clientes nuevos sin historial
                    $tasaReposicion = 100.0;
                } else {
                    $tasaReposicion = 0.0;
                }

                // Paso 3: Asignación de Puntos (15 Puntos a partir de 20% de reposición)
                if ($totalCompradores === 0 || $tasaReposicion < self::UMBRAL_REPOSICION_PCT) {
                    $kpi6Puntos = 0.0;
                    $kpi6Cumple = false;
                } else {
                    $kpi6Puntos = 15.0;
                    $kpi6Cumple = true;
                }
            } else {
                $kpi6Cumple = false;
                $kpi6Puntos = 0.0;
                $tasaReposicion = 0.0;
                $totalPuntosEsperadosRuta = 0;
                $totalPuntosMatchRuta = 0;
                $totalSkusEsperadosRuta = 0;
                $totalSkusMatchRuta = 0;
                $totalSkusFueraCanastaRuta = 0;
                $tiendasEvaluadasRepo = 0;
                $tiendasNuevasRepo = 0;
                $detalleReposicionTiendas = [];
            }

            // ----------------------------------------------------
            // KPI 7: Ampliación de Portafolio (20 Puntos · Criterio >= 30%)
            // ----------------------------------------------------
            $totalSkusPreventaRuta = 0;
            $totalSkusAmpliacionRuta = 0;
            $cumplenAmpliacion = 0;
            $detalleAmpliacionTiendas = [];
            $tasaAmpliacion = 0.0;
            $kpi7Cumple = false;
            $kpi7Puntos = 0.0;

            if (self::EVALUAR_KPI7_AMPLIACION) {
                foreach ($preventasPorCliente as $cId => $itemsCliente) {
                    $cIdInt = (int) $cId;
                    $historial = $historial90DiasPorCliente[$cIdInt] ?? null;
                    $tieneBase = !empty($historial);

                    // Agrupar items comprados hoy por SKU único
                    $skusCompradosHoy = [];
                    foreach ($itemsCliente as $it) {
                        $cod = trim((string) ($it->codigo_producto ?? ''));
                        $pid = (int) ($it->producto_id ?? 0);
                        $prodNorm = mb_strtolower(trim((string) ($it->producto ?? '')));
                        $key = $cod !== '' ? "cod_{$cod}" : ($pid > 0 ? "id_{$pid}" : "nom_{$prodNorm}");

                        if (!isset($skusCompradosHoy[$key])) {
                            $skusCompradosHoy[$key] = [
                                'cod' => $cod,
                                'pid' => $pid,
                                'prodNorm' => $prodNorm,
                                'producto' => trim((string) ($it->producto ?? '')),
                                'cantidad' => 0,
                                'monto' => 0.0,
                            ];
                        }
                        $skusCompradosHoy[$key]['cantidad'] += (int) ($it->cantidad ?? 0);
                        $skusCompradosHoy[$key]['monto'] += (float) ($it->monto_final ?? 0.0);
                    }

                    $totalSkusCliente = count($skusCompradosHoy);
                    $skusNuevosCount = 0;
                    $skusHabitualesCount = 0;

                    foreach ($skusCompradosHoy as $skuData) {
                        $enHistorial = false;
                        if ($tieneBase) {
                            $cod = $skuData['cod'];
                            $pid = $skuData['pid'];
                            $prodNorm = $skuData['prodNorm'];

                            if ($cod !== '' && isset($historial['keys']["cod_{$cod}"])) {
                                $enHistorial = true;
                            } elseif ($pid > 0 && isset($historial['keys']["id_{$pid}"])) {
                                $enHistorial = true;
                            } elseif ($prodNorm !== '' && isset($historial['keys']["nom_{$prodNorm}"])) {
                                $enHistorial = true;
                            }
                        }

                        if ($enHistorial) {
                            $skusHabitualesCount++;
                        } else {
                            $skusNuevosCount++;
                        }
                    }

                    $pctAmpliacionCliente = $totalSkusCliente > 0
                        ? round(($skusNuevosCount / $totalSkusCliente) * 100.0, 1)
                        : 0.0;
                    $cumpleCliente = ($pctAmpliacionCliente >= self::UMBRAL_AMPLIACION_PCT);

                    if ($cumpleCliente) {
                        $cumplenAmpliacion++;
                    }

                    $totalSkusPreventaRuta += $totalSkusCliente;
                    $totalSkusAmpliacionRuta += $skusNuevosCount;

                    $primerItem = $itemsCliente->first();
                    $detalleAmpliacionTiendas[] = [
                        'cliente_id' => $cIdInt,
                        'codigo_cliente' => $primerItem->codigo_cliente ?? (string) $cIdInt,
                        'cliente' => $primerItem->cliente ?? "Cliente #{$cIdInt}",
                        'total_skus' => $totalSkusCliente,
                        'skus_ampliacion' => $skusNuevosCount,
                        'skus_habituales' => $skusHabitualesCount,
                        'porcentaje_ampliacion' => $pctAmpliacionCliente,
                        'cumple' => $cumpleCliente,
                    ];
                }

                $tasaAmpliacion = $totalSkusPreventaRuta > 0
                    ? round(($totalSkusAmpliacionRuta / $totalSkusPreventaRuta) * 100.0, 1)
                    : 0.0;

                $kpi7Cumple = ($totalCompradores > 0 && $tasaAmpliacion >= self::UMBRAL_AMPLIACION_PCT);
                $kpi7Puntos = $kpi7Cumple ? 20.0 : 0.0;
            }

            // ----------------------------------------------------
            // KPI 8: Covers (5 Puntos · Clientes con Descuento >= 50%)
            // ----------------------------------------------------
            $kpi8Cumple = false;
            $kpi8Puntos = 0.0;
            $cumplenCovers = 0;
            $cover1Count = 0;
            $cover2Count = 0;
            $cover3Count = 0;
            $detalleCoversTiendas = [];
            $tasaCovers = 0.0;

            if (self::EVALUAR_KPI8_COVERS) {
                foreach ($preventasPorCliente as $cId => $itemsCliente) {
                    $cIdInt = (int) $cId;
                    $cRes = CoversClassifier::clasificar($itemsCliente);

                    // La lógica de medición se mantiene idéntica: cualquier cliente con descuento suma a covers
                    $tieneDescuento = $cRes['tiene_descuento'];
                    $itemsConDescuentoCount = count(array_filter($cRes['items_etiquetados'], fn ($it) => !empty($it['con_descuento'])));

                    if ($tieneDescuento) {
                        $cumplenCovers++;
                    }

                    if ($cRes['tiene_cover1']) {
                        $cover1Count++;
                    }
                    if ($cRes['tiene_cover2']) {
                        $cover2Count++;
                    }
                    if ($cRes['tiene_cover3']) {
                        $cover3Count++;
                    }

                    $primerItem = $itemsCliente->first();
                    $detalleCoversTiendas[] = [
                        'cliente_id' => $cIdInt,
                        'codigo_cliente' => $primerItem->codigo_cliente ?? (string) $cIdInt,
                        'cliente' => $primerItem->cliente ?? "Cliente #{$cIdInt}",
                        'total_items' => $itemsCliente->count(),
                        'items_con_descuento' => $itemsConDescuentoCount,
                        'descuento_total' => $cRes['descuento_total'],
                        'cumple' => $tieneDescuento,
                        'covers' => $cRes['covers'],
                        'tiene_cover1' => $cRes['tiene_cover1'],
                        'tiene_cover2' => $cRes['tiene_cover2'],
                        'tiene_cover3' => $cRes['tiene_cover3'],
                    ];
                }

                $tasaCovers = $totalCompradores > 0
                    ? round(($cumplenCovers / $totalCompradores) * 100.0, 1)
                    : 0.0;

                $kpi8Cumple = ($totalCompradores > 0 && $tasaCovers >= self::UMBRAL_COVERS_PCT);
                $kpi8Puntos = $kpi8Cumple ? 5.0 : 0.0;
            }

            // ----------------------------------------------------
            // Score Total Unilever (0 a 100 Puntos)
            // ----------------------------------------------------
            $scoreTotal = $kpi1Puntos + $kpi2Puntos + $kpi3Puntos + $kpi4Puntos + $kpi5Puntos + $kpi6Puntos + $kpi7Puntos + $kpi8Puntos;

            // Construir detalle enriquecido de visitas de la ruta
            $listaClientesVisitas = [];
            foreach ($carteraRuta as $cRow) {
                $cId = (int) $cRow->cliente_id;
                $visInfo = $visitasDetallePorCliente[$cId] ?? null;
                $fueVisitado = ($visInfo !== null);
                $tipoVisita = $fueVisitado ? 'En Plan' : 'Pendiente';

                $listaClientesVisitas[] = [
                    'cliente_id' => $cId,
                    'codigo_cliente' => (string) $cId,
                    'cliente' => $cRow->cliente,
                    'direccion' => $cRow->direccion,
                    'tipo_negocio' => $cRow->tipo_negocio,
                    'estado_maestro' => $cRow->estado,
                    'visitado' => $fueVisitado,
                    'tipo_visita' => $tipoVisita,
                    'origen' => $visInfo['origen'] ?? null,
                    'hora_check_in' => $visInfo['check_in'] ?? null,
                    'hora_web' => $visInfo['hora_web'] ?? null,
                    'hora_app' => $visInfo['hora_app'] ?? null,
                    'hora_check_out' => $visInfo['check_out'] ?? null,
                    'tiempo_pdv' => $visInfo['tiempo_pdv'] ?? null,
                    'fotos_count' => $visInfo['fotos_count'] ?? 0,
                ];
            }

            // Añadir visitas fuera de plan que no estaban en cartera
            foreach ($visitasDetallePorCliente as $kKey => $vData) {
                $cId = $vData['cliente_id'];
                if (!$cId || !$carteraRuta->contains('cliente_id', $cId)) {
                    $listaClientesVisitas[] = [
                        'cliente_id' => $cId ?: $kKey,
                        'codigo_cliente' => (string) ($cId ?: $kKey),
                        'cliente' => $vData['cliente_nombre'] ?? "Cliente #{$kKey} (Fuera de Plan)",
                        'direccion' => 'Desconocida',
                        'tipo_negocio' => 'General',
                        'estado_maestro' => 'Fuera de Plan',
                        'visitado' => true,
                        'tipo_visita' => 'Fuera de Plan',
                        'origen' => $vData['origen'] ?? null,
                        'hora_check_in' => $vData['check_in'] ?? null,
                        'hora_web' => $vData['hora_web'] ?? null,
                        'hora_app' => $vData['hora_app'] ?? null,
                        'hora_check_out' => $vData['check_out'] ?? null,
                        'tiempo_pdv' => $vData['tiempo_pdv'] ?? null,
                        'fotos_count' => $vData['fotos_count'] ?? 0,
                    ];
                }
            }

            $rutasEvaluadas[] = [
                'ruta' => $rutaCodigo,
                'vendedor' => $vendedor,
                'canal' => $canal,
                'score_total' => $scoreTotal,

                // Resumen KPI 1: Horario
                'kpi1_horario' => [
                    'puntos' => $kpi1Puntos,
                    'puntos_max' => 10,
                    'cumple' => $kpi1Cumple,
                    'estado' => $kpi1Estado,
                    'hora_web' => $horaWeb,
                    'hora_movil' => $horaMovil,
                    'primer_checkin' => $validarApp ? ($primerCheckinWeb && $primerCheckinMovil ? min($primerCheckinWeb, $primerCheckinMovil) : ($primerCheckinWeb ?: $primerCheckinMovil)) : $primerCheckinWeb,
                    'retraso_minutos' => $kpi1RetrasoMin,
                    'umbral' => '08:10:00',
                    'validar_app' => $validarApp,
                    'modo_evaluacion' => $validarApp ? 'web_app' : 'solo_web',
                ],

                // Resumen KPI 2: Visitas
                'kpi2_visitas' => [
                    'puntos' => $kpi2Puntos,
                    'puntos_max' => 5,
                    'cumple' => $kpi2Cumple,
                    'cartera_plan' => $cPlanCount,
                    'visitados_activos' => $vActivosCount,
                    'visitados_web' => $visitadosWebCount,
                    'visitados_app' => $visitadosAppCount,
                    'inactivos_visitados' => $inactivosVisitadosCount,
                    'fuera_de_plan' => $fueraDePlanCount,
                    'total_visitados' => $visitadosTotalCount,
                    'cobertura_pct' => $coberturaVisitasPct,
                    'validar_app' => $validarApp,
                    'modo_evaluacion' => $validarApp ? 'web_app' : 'solo_web',
                ],

                // Resumen KPI 3: Objetivo Diario
                'kpi3_objetivo' => [
                    'puntos' => $kpi3Puntos,
                    'puntos_max' => 10,
                    'cumple' => $kpi3Cumple,
                    'meta_mensual' => $metaMensual,
                    'objetivo_al_dia' => $objetivoAlDiaRuta,
                    'facturado_previo' => $facturadoPrevio,
                    'brecha' => $brecha,
                    'dias_habiles_restantes' => $diasHabilesRestantes,
                    'divisor_preventa' => $divisorPreventa,
                    'cuota_diaria' => $cuotaDiaria,
                    'venta_hoy' => $ventaPreventaHoy,
                    'alcance_pct' => $alcanceObjetivoPct,
                ],

                // Resumen KPI 4: Efectividad
                'kpi4_efectividad' => [
                    'puntos' => $kpi4Puntos,
                    'puntos_max' => 30,
                    'cumple' => $kpi4Cumple,
                    'cartera_plan' => $cPlanCount,
                    'compradores' => $totalCompradores,
                    'efectividad_pct' => $efectividadPct,
                    'umbral_pct' => self::UMBRAL_EFECTIVIDAD_PCT,
                    'compradores_sobre_70' => $compradoresSobre70,
                    'compradores_bajo_70' => $compradoresBajo70,
                ],

                // Resumen KPI 5: Compra Mínima
                'kpi5_compra_minima' => [
                    'puntos' => $kpi5Puntos,
                    'puntos_max' => 5,
                    'cumple' => $kpi5Cumple,
                    'compradores' => $totalCompradores,
                    'compradores_bajo_70' => $compradoresBajo70,
                    'monto_minimo_estandar' => self::UMBRAL_COMPRA_MINIMA_BS,
                ],

                // Resumen KPI 6: Reposición (Match Ponderado f_i)
                'kpi6_reposicion' => [
                    'puntos' => $kpi6Puntos,
                    'puntos_max' => 15,
                    'cumple' => $kpi6Cumple,
                    'evaluado' => self::EVALUAR_KPI6_REPOSICION,
                    'compradores' => $totalCompradores,
                    'evaluables' => $tiendasEvaluadasRepo,
                    'nuevos_neutros' => $tiendasNuevasRepo,
                    'puntos_esperados' => $totalPuntosEsperadosRuta,
                    'puntos_match' => $totalPuntosMatchRuta,
                    'skus_esperados' => $totalSkusEsperadosRuta,
                    'skus_match' => $totalSkusMatchRuta,
                    'skus_fuera_canasta' => $totalSkusFueraCanastaRuta,
                    'tasa_pct' => $tasaReposicion,
                    'umbral_pct' => self::UMBRAL_REPOSICION_PCT,
                    'piso_pct' => self::PISO_REPOSICION_PCT,
                ],

                // Resumen KPI 7: Ampliación de Portafolio (Pendiente de desarrollo - solo se evalúan 7 KPIs)
                'kpi7_ampliacion' => [
                    'puntos' => $kpi7Puntos,
                    'puntos_max' => 20,
                    'cumple' => $kpi7Cumple,
                    'evaluado' => self::EVALUAR_KPI7_AMPLIACION,
                    'pendiente_desarrollo' => true,
                    'estado' => 'PENDIENTE_DESARROLLO',
                    'total_compradores' => $totalCompradores,
                    'cumplen' => $cumplenAmpliacion,
                    'total_skus' => $totalSkusPreventaRuta,
                    'skus_ampliacion' => $totalSkusAmpliacionRuta,
                    'tasa_pct' => $tasaAmpliacion,
                    'umbral_pct' => self::UMBRAL_AMPLIACION_PCT,
                ],

                // Resumen KPI 8: Covers (5 Puntos · Clientes con Descuento >= 50%)
                'kpi8_covers' => [
                    'puntos' => $kpi8Puntos,
                    'puntos_max' => 5,
                    'cumple' => $kpi8Cumple,
                    'evaluado' => self::EVALUAR_KPI8_COVERS,
                    'total_compradores' => $totalCompradores,
                    'cumplen' => $cumplenCovers,
                    'tasa_pct' => $tasaCovers,
                    'umbral_pct' => self::UMBRAL_COVERS_PCT,
                    'cover1_count' => $cover1Count,
                    'cover2_count' => $cover2Count,
                    'cover3_count' => $cover3Count,
                ],

                // Desgloses monográficos para las pestañas 1-8
                'detalle_visitas' => $listaClientesVisitas,
                'detalle_compra_minima' => array_values($clientesAuditoriaTickets),
                'detalle_reposicion' => $detalleReposicionTiendas,
                'detalle_ampliacion' => $detalleAmpliacionTiendas,
                'detalle_covers' => $detalleCoversTiendas,
            ];
        }

        // 6. Ordenamiento y Asignación de Ranking Unilever (Descendente por Score Total)
        usort($rutasEvaluadas, function ($a, $b) {
            if ($b['score_total'] !== $a['score_total']) {
                return $b['score_total'] <=> $a['score_total'];
            }
            return strcmp($a['ruta'], $b['ruta']);
        });

        foreach ($rutasEvaluadas as $idx => &$rItem) {
            $rItem['rank'] = $idx + 1;
        }
        unset($rItem);

        // 7. KPIs Consolidados Globales de la Pizarra
        $totalRutasCount = count($rutasEvaluadas);
        $sumaScores = array_sum(array_column($rutasEvaluadas, 'score_total'));
        $rutas100 = count(array_filter($rutasEvaluadas, fn ($r) => $r['score_total'] >= 100));
        $rutas80 = count(array_filter($rutasEvaluadas, fn ($r) => $r['score_total'] >= 80));
        $ventaTotalDia = (float) $preventasRaw->sum('monto_final');

        $totalCarteraGlobal = array_sum(array_map(fn ($r) => $r['kpi2_visitas']['cartera_plan'], $rutasEvaluadas));
        $totalCompradoresGlobal = array_sum(array_map(fn ($r) => $r['kpi4_efectividad']['compradores'], $rutasEvaluadas));
        $efectividadGlobal = ($totalCarteraGlobal > 0)
            ? round(($totalCompradoresGlobal / $totalCarteraGlobal) * 100, 1)
            : 0.0;

        return [
            'fecha' => $fecha,
            'dia_semana' => $diaSemana,
            'estricto_horario' => $validarApp,
            'validar_app' => $validarApp,
            'modo_evaluacion' => $validarApp ? 'web_app' : 'solo_web',
            'kpis_globales' => [
                'total_rutas' => $totalRutasCount,
                'score_promedio' => $totalRutasCount > 0 ? round($sumaScores / $totalRutasCount, 1) : 0.0,
                'rutas_100_pts' => $rutas100,
                'rutas_aprobadas_80' => $rutas80,
                'efectividad_global' => $efectividadGlobal,
                'facturacion_total_dia' => $ventaTotalDia,
                'resumen_kpis' => [
                    'kpi1_horario' => [
                        'nombre' => '1. Horario de Inicio',
                        'puntos_max' => 10,
                        'rutas_puntuales' => count(array_filter($rutasEvaluadas, fn ($r) => $r['kpi1_horario']['cumple'])),
                        'rutas_atrasadas' => count(array_filter($rutasEvaluadas, fn ($r) => !$r['kpi1_horario']['cumple'] && $r['kpi1_horario']['primer_checkin'] !== null)),
                        'rutas_sin_marcar' => count(array_filter($rutasEvaluadas, fn ($r) => $r['kpi1_horario']['primer_checkin'] === null)),
                    ],
                    'kpi2_visitas' => [
                        'nombre' => '2. Cobertura de Visitas',
                        'puntos_max' => 5,
                        'cartera_total' => $totalCarteraGlobal,
                        'visitados_activos' => array_sum(array_map(fn ($r) => $r['kpi2_visitas']['visitados_activos'], $rutasEvaluadas)),
                        'visitados_web' => array_sum(array_map(fn ($r) => $r['kpi2_visitas']['visitados_web'] ?? 0, $rutasEvaluadas)),
                        'visitados_app' => array_sum(array_map(fn ($r) => $r['kpi2_visitas']['visitados_app'] ?? 0, $rutasEvaluadas)),
                        'cobertura_promedio_pct' => $totalCarteraGlobal > 0 ? round((array_sum(array_map(fn ($r) => $r['kpi2_visitas']['visitados_activos'], $rutasEvaluadas)) / $totalCarteraGlobal) * 100, 1) : 0.0,
                    ],
                    'kpi3_objetivo' => [
                        'nombre' => '3. Objetivo Diario',
                        'puntos_max' => 10,
                        'cuota_diaria_total' => round(array_sum(array_map(fn ($r) => $r['kpi3_objetivo']['cuota_diaria'], $rutasEvaluadas)), 2),
                        'venta_total' => round(array_sum(array_map(fn ($r) => $r['kpi3_objetivo']['venta_hoy'], $rutasEvaluadas)), 2),
                        'alcance_promedio_pct' => array_sum(array_map(fn ($r) => $r['kpi3_objetivo']['cuota_diaria'], $rutasEvaluadas)) > 0
                            ? round((array_sum(array_map(fn ($r) => $r['kpi3_objetivo']['venta_hoy'], $rutasEvaluadas)) / array_sum(array_map(fn ($r) => $r['kpi3_objetivo']['cuota_diaria'], $rutasEvaluadas))) * 100, 1)
                            : 0.0,
                    ],
                    'kpi4_efectividad' => [
                        'nombre' => '4. Efectividad de Venta',
                        'puntos_max' => 30,
                        'cartera_total' => $totalCarteraGlobal,
                        'total_compradores' => $totalCompradoresGlobal,
                        'efectividad_global_pct' => $efectividadGlobal,
                    ],
                    'kpi5_compra_minima' => [
                        'nombre' => '5. Compra Mínima (Drop Size)',
                        'puntos_max' => 5,
                        'compradores_bajo_70' => array_sum(array_map(fn ($r) => $r['kpi5_compra_minima']['compradores_bajo_70'], $rutasEvaluadas)),
                        'compradores_sobre_70' => max(0, $totalCompradoresGlobal - array_sum(array_map(fn ($r) => $r['kpi5_compra_minima']['compradores_bajo_70'], $rutasEvaluadas))),
                        'monto_minimo_estandar' => 70.0,
                    ],
                    'kpi6_reposicion' => [
                        'nombre' => '6. Reposición (Canasta Habitual)',
                        'puntos_max' => 15,
                        'rutas_cumplen' => count(array_filter($rutasEvaluadas, fn ($r) => $r['kpi6_reposicion']['cumple'])),
                        'tasa_promedio_pct' => $totalRutasCount > 0 ? round(array_sum(array_map(fn ($r) => $r['kpi6_reposicion']['tasa_pct'], $rutasEvaluadas)) / $totalRutasCount, 1) : 0.0,
                    ],
                    'kpi7_ampliacion' => [
                        'nombre' => '7. Ampliación de Portafolio',
                        'puntos_max' => 20,
                        'estado' => 'PENDIENTE_DESARROLLO',
                        'pendiente_desarrollo' => true,
                    ],
                    'kpi8_covers' => [
                        'nombre' => '8. Covers / Descuentos',
                        'puntos_max' => 5,
                        'rutas_cumplen' => count(array_filter($rutasEvaluadas, fn ($r) => $r['kpi8_covers']['cumple'])),
                        'tasa_promedio_pct' => $totalRutasCount > 0 ? round(array_sum(array_map(fn ($r) => $r['kpi8_covers']['tasa_pct'], $rutasEvaluadas)) / $totalRutasCount, 1) : 0.0,
                    ],
                ],
            ],
            'rutas' => $rutasEvaluadas,
        ];
    }

    /**
     * Extrae la hora formateada HH:mm:ss a partir de una fecha/hora cruda.
     */
    private function extraerHoraString(?string $raw): ?string
    {
        if (empty($raw)) {
            return null;
        }

        $raw = trim($raw);
        if (strlen($raw) >= 19 && str_contains($raw, ' ')) {
            return substr($raw, 11, 8);
        }

        if (preg_match('/\b\d{2}:\d{2}(?::\d{2})?\b/', $raw, $m)) {
            return strlen($m[0]) === 5 ? "{$m[0]}:00" : $m[0];
        }

        return $raw;
    }

    /**
     * Convierte una cadena de hora HH:mm:ss a segundos desde medianoche.
     */
    private function horaASegundos(?string $hora): ?int
    {
        if (empty($hora)) {
            return null;
        }

        $parts = explode(':', $hora);
        if (count($parts) < 2) {
            return null;
        }

        $h = (int) $parts[0];
        $m = (int) $parts[1];
        $s = isset($parts[2]) ? (int) $parts[2] : 0;

        return ($h * 3600) + ($m * 60) + $s;
    }

    /**
     * Normaliza un texto removiendo acentos, espacios excesivos y convirtiendo a minúsculas.
     */
    private function normalizarTexto(?string $texto): string
    {
        if (empty($texto)) {
            return '';
        }

        $s = mb_strtolower(trim($texto), 'UTF-8');
        $replacements = [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ü' => 'u', 'ñ' => 'n',
            'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
        ];
        $s = strtr($s, $replacements);
        return preg_replace('/\s+/', ' ', $s) ?? $s;
    }

    /**
     * Normalización estricta alfanumérica eliminando signos de puntuación, puntos, comas, guiones.
     */
    private function normalizarAlfanumerico(?string $texto): string
    {
        if (empty($texto)) {
            return '';
        }
        $s = $this->normalizarTexto($texto);
        return preg_replace('/[^a-z0-9]/', '', $s) ?? '';
    }

    /**
     * Construye patrones de texto para filtrar el campo 'mes' en fact_metas.
     *
     * @return array<int, string>
     */
    private function construirPatronesMes(int $year, int $month): array
    {
        $mesesEspAbr = [
            1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr', 5 => 'may', 6 => 'jun',
            7 => 'jul', 8 => 'ago', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic',
        ];
        $mesesEspCompleto = [
            1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio',
            7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
        ];

        $yy = substr((string) $year, -2);
        $abr = $mesesEspAbr[$month] ?? '';
        $nom = $mesesEspCompleto[$month] ?? '';
        $mes2d = sprintf('%02d', $month);

        return array_values(array_unique(array_filter([
            "{$nom} {$year}",
            "{$nom}_{$year}",
            "{$nom}-{$year}",
            "{$year}-{$mes2d}",
            "{$year}-{$mes2d}-01",
            "{$abr}-{$yy}",
            "{$abr}.-{$yy}",
            "{$abr}_{$yy}",
            "{$abr}-{$year}",
            "{$nom} {$yy}",
            $nom,
            $abr,
            $mes2d,
            (string) $month,
        ])));
    }

    /**
     * Normaliza el nombre del vendedor para coincidencia exacta entre dim_rutas y fact_preventas.
     */
    private function normalizarVendedor(?string $vendedor): string
    {
        if (empty($vendedor)) {
            return '';
        }
        $v = trim(preg_replace('/\s+/', ' ', mb_strtolower($vendedor)));
        $v = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $v);
        $aliases = [
            'juan daniel conde quispe' => 'daniel conde quispe',
        ];
        return $aliases[$v] ?? $v;
    }
}
