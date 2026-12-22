<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Actions\Web\Supervisor\Avance\GetAvanceBpcCatalogoAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceBpcClientesAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceBpcSellOutAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceClienteDetalleFechasAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceClientesRutaAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceClusterCatalogoAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceClusterMatrizAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceCumplimientoDataAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceEntregasDetalleRutaAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceEntregasHistoricoAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceEntregasTableroAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceHorariosDetalleRutaAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceHorariosMatrizAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceCoversAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceCoversDetalleRutaAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceGraficosAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceHorariosTimelineAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceItinerarioSecuenciaAction;
use App\Actions\Web\Supervisor\Avance\SaveAvanceItinerarioSecuenciaAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceHistoricoPreventasAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceHistoricoPreventasDetalleRutaAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceInitDataAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceParetoAmplitudAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceParetoClienteHistorialAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceParetoDataAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceParetoFrecuenciaAction;
use App\Actions\Web\Supervisor\Avance\GetNexoMapaInfaltablesAction;
use App\Actions\Web\Supervisor\Ruteo\GetCatalogoRutasAction;
use App\Actions\Web\Supervisor\Ruteo\GetRuteoDataAction;
use App\Http\Requests\Web\Ruteo\GetRuteoDataRequest;
use Carbon\Carbon;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class SupervisorAvanceController extends Controller
{
    /**
     * Muestra la vista principal de Avance > Cumplimiento (Resumen Multi-KPI y Detalle Monográfico).
     */
    public function cumplimiento(GetAvanceInitDataAction $action): Response
    {
        $initData = $action->execute();

        return Inertia::render('Supervisor/Avance/Cumplimiento', [
            'catalogo_rutas' => $initData['catalogo_rutas'],
            'catalogo_vendedores' => $initData['catalogo_vendedores'] ?? [],
            'canales' => $initData['canales'],
            'meses' => $initData['meses'],
            'fecha_inicio_default' => $initData['fecha_inicio'],
            'fecha_corte_default' => $initData['fecha_corte'],
            'mes_default' => $initData['mes'],
            'dias_calendario' => $initData['dias_calendario'],
        ]);
    }

    /**
     * Muestra la vista NEXO > Coberturas Core.
     */
    public function nexoCoberturasCore(GetAvanceInitDataAction $action): Response
    {
        $initData = $action->execute();

        return Inertia::render('Supervisor/Nexo/CoberturasCore', [
            'catalogo_rutas' => $initData['catalogo_rutas'],
            'canales' => $initData['canales'],
            'meses' => $initData['meses'],
            'fecha_inicio_default' => $initData['fecha_inicio'],
            'fecha_corte_default' => $initData['fecha_corte'],
            'mes_default' => $initData['mes'],
            'dias_calendario' => $initData['dias_calendario'],
        ]);
    }

    /**
     * Muestra la vista NEXO > Pizarra Unilever (Pizarra Unilever MTD).
     */
    public function nexoPizarraPreventas(GetAvanceInitDataAction $action): Response
    {
        $initData = $action->execute();

        return Inertia::render('Supervisor/Nexo/PizarraPreventas', [
            'catalogo_rutas' => $initData['catalogo_rutas'],
            'canales' => $initData['canales'],
            'meses' => $initData['meses'],
            'fecha_inicio_default' => $initData['fecha_inicio'],
            'fecha_corte_default' => $initData['fecha_corte'],
            'mes_default' => $initData['mes'],
            'dias_calendario' => $initData['dias_calendario'],
        ]);
    }

    /**
     * Muestra la vista NEXO > Mapa de Padrón y Fronteras de Ruta.
     */
    public function nexoMapaPadron(GetCatalogoRutasAction $action): Response
    {
        $catalogoData = $action->execute();

        return Inertia::render('Supervisor/Nexo/MapaPadron', [
            'catalogo_rutas' => $catalogoData['catalogo'],
            'canales' => $catalogoData['canales'],
        ]);
    }

    /**
     * Muestra la vista NEXO > Mapa de Infaltables (Pareto Geográfico por Radio).
     */
    public function nexoMapaInfaltables(Request $request, GetAvanceInitDataAction $initAction, GetCatalogoRutasAction $catalogoAction): Response
    {
        $initData = $initAction->execute();
        $catalogoData = $catalogoAction->execute();

        $clienteId = $request->query('cliente_id');
        $ruta = $request->query('ruta');
        $fechaCorte = $request->query('fecha_corte');
        $radio = $request->query('radio');

        return Inertia::render('Supervisor/Nexo/MapaInfaltables', [
            'catalogo_rutas' => $catalogoData['catalogo'],
            'canales' => $catalogoData['canales'],
            'fecha_corte_default' => is_string($fechaCorte) && trim($fechaCorte) !== '' ? trim($fechaCorte) : $initData['fecha_corte'],
            'cliente_id_inicial' => is_numeric($clienteId) && (int) $clienteId > 0 ? (int) $clienteId : null,
            'ruta_inicial' => is_string($ruta) && trim($ruta) !== '' ? strtoupper(trim($ruta)) : null,
            'radio_inicial' => is_numeric($radio) && (int) $radio >= 200 ? (int) $radio : 1000,
        ]);
    }

    /**
     * Lista clientes geocodificados del padrón para el selector del Mapa de Infaltables.
     */
    public function nexoMapaInfaltablesClientes(Request $request, GetNexoMapaInfaltablesAction $action): JsonResponse
    {
        $canales = is_array($request->input('canales')) ? $request->input('canales') : [];
        $rutas = is_array($request->input('rutas')) ? $request->input('rutas') : [];
        $dias = is_array($request->input('dias')) ? $request->input('dias') : [];
        $busqueda = (string) $request->input('busqueda', '');
        $clienteIdPrioritario = is_numeric($request->input('cliente_id')) ? (int) $request->input('cliente_id') : null;

        return response()->json($action->listarClientes(
            canales: $canales,
            rutas: $rutas,
            dias: $dias,
            busqueda: $busqueda,
            clienteIdPrioritario: $clienteIdPrioritario,
            limite: 6000
        ));
    }

    /**
     * Devuelve el mapa justificativo de Infaltables por radio para un cliente específico.
     */
    public function nexoMapaInfaltablesData(Request $request, GetNexoMapaInfaltablesAction $action): JsonResponse
    {
        $validated = $request->validate([
            'cliente_id' => ['required', 'integer', 'min:1'],
            'fecha_corte' => ['nullable', 'date'],
            'radio_metros' => ['nullable', 'integer', 'min:200', 'max:5000'],
            'ruta' => ['nullable', 'string', 'max:50'],
        ]);

        return response()->json($action->analizarCliente(
            clienteId: (int) $validated['cliente_id'],
            fechaCorte: $validated['fecha_corte'] ?? null,
            radioMetros: (int) ($validated['radio_metros'] ?? 1000),
            rutaOverride: $validated['ruta'] ?? null
        ));
    }

    /**
     * Devuelve puntos del padrón de clientes y polígonos de fronteras de ruta para NEXO.
     */
    public function nexoMapaPadronData(GetRuteoDataRequest $request, GetRuteoDataAction $action): JsonResponse
    {
        $resultado = $action->execute(
            canales: $request->canales(),
            rutas: $request->rutas(),
            dias: $request->dias(),
            verFronteraRutas: $request->verFronteraRutas(),
            verFronteraDias: false,
            soloActivos: $request->soloActivos(),
            modoVista: 'original',
            estadoCliente: $request->estadoCliente()
        );

        // Adjuntar orden cronológico guardado en pan_ruteo_cronologico (si existe)
        if (!empty($resultado['clientes']) && Schema::connection('supervisor')->hasTable('pan_ruteo_cronologico')) {
            $normDia = static function (?string $dia): string {
                $d = strtoupper(trim((string) $dia));
                return strtr($d, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
            };

            $rutasPresentes = [];
            foreach ($resultado['clientes'] as $cli) {
                $r = strtoupper(trim((string) ($cli['ruta'] ?? '')));
                if ($r !== '') {
                    $rutasPresentes[$r] = true;
                }
            }

            if (!empty($rutasPresentes)) {
                $ordenRows = DB::connection('supervisor')->table('pan_ruteo_cronologico')
                    ->whereIn(DB::raw('UPPER(TRIM(ruta))'), array_keys($rutasPresentes))
                    ->select(['ruta', 'dia_norm', 'cliente_id', 'orden_visita'])
                    ->get();

                $ordenMap = [];
                foreach ($ordenRows as $or) {
                    $rKey = strtoupper(trim((string) $or->ruta));
                    $dKey = $normDia((string) $or->dia_norm);
                    $cid = (int) $or->cliente_id;
                    $ord = (int) $or->orden_visita;
                    if ($cid > 0 && $ord > 0) {
                        $ordenMap["{$rKey}|{$dKey}|{$cid}"] = $ord;
                    }
                }

                foreach ($resultado['clientes'] as &$cli) {
                    $rKey = strtoupper(trim((string) ($cli['ruta'] ?? '')));
                    $dKey = $normDia((string) ($cli['dia_norm'] ?? ''));
                    $cid = (int) ($cli['cliente_id'] ?? 0);
                    $cli['orden_visita'] = $ordenMap["{$rKey}|{$dKey}|{$cid}"] ?? null;
                }
                unset($cli);
            }
        }

        return response()->json($resultado);
    }

    /**
     * Devuelve la matriz de datos de cumplimiento (Resumen Multi-KPI o Detalle Monográfico por KPI).
     */
    public function cumplimientoData(Request $request, GetAvanceCumplimientoDataAction $action): JsonResponse
    {
        $vista = (string) $request->input('vista', 'resumen');
        $kpi = (string) $request->input('kpi', 'vol_general');
        $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;
        $canales = (array) $request->input('canales', []);
        $rutas = (array) $request->input('rutas', []);
        $vendedores = (array) $request->input('vendedores', []);
        $modoTemporal = (string) $request->input('modo_temporal', 'acumulado');
        $omitirUnitarios = filter_var($request->input('omitir_unitarios_3m', false), FILTER_VALIDATE_BOOLEAN);
        $mesesHistorico = max(1, min(8, (int) $request->input('meses_historico', 3)));
        $frecuenciaMinima = max(1, (int) $request->input('frecuencia_minima', 1));
        $cantidadMinima = $request->has('cantidad_minima')
            ? max(1, (int) $request->input('cantidad_minima'))
            : ($kpi === 'cob_core' ? 4 : ($omitirUnitarios ? 2 : 1));
        $validarApp = filter_var($request->input('validar_app', false), FILTER_VALIDATE_BOOLEAN)
            || filter_var($request->input('estricto_horario', false), FILTER_VALIDATE_BOOLEAN);
        $evaluarPorVendedor = filter_var($request->input('evaluar_por_vendedor', false), FILTER_VALIDATE_BOOLEAN);

        $data = $action->execute(
            vista: $vista,
            kpiClave: $kpi,
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte,
            canales: $canales,
            rutas: $rutas,
            modoTemporal: $modoTemporal,
            omitirUnitarios3m: $omitirUnitarios,
            mesesHistorico: $mesesHistorico,
            frecuenciaMinima: $frecuenciaMinima,
            cantidadMinima: $cantidadMinima,
            validarApp: $validarApp,
            evaluarPorVendedor: $evaluarPorVendedor,
            vendedores: $vendedores
        );

        return response()->json($data);
    }

    /**
     * Devuelve los clientes individuales y ventas diarias acumuladas de una ruta o vendedor para el acordeón.
     */
    public function clientesRuta(Request $request, GetAvanceClientesRutaAction $action): JsonResponse
    {
        $ruta = (string) $request->input('ruta', '');
        $vendedor = $request->input('vendedor') ? (string) $request->input('vendedor') : null;
        $modoAgrupacion = (string) $request->input('modo_agrupacion', 'ruta');
        $kpi = (string) $request->input('kpi', 'vol_general');
        $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;
        $omitirUnitarios = filter_var($request->input('omitir_unitarios_3m', false), FILTER_VALIDATE_BOOLEAN);
        $mesesHistorico = max(1, min(8, (int) $request->input('meses_historico', 3)));
        $frecuenciaMinima = max(1, (int) $request->input('frecuencia_minima', 1));
        $cantidadMinima = $request->has('cantidad_minima')
            ? max(1, (int) $request->input('cantidad_minima'))
            : ($kpi === 'cob_core' ? 4 : ($omitirUnitarios ? 2 : 1));

        $data = $action->execute(
            ruta: $ruta,
            kpiClave: $kpi,
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte,
            omitirUnitarios3m: $omitirUnitarios,
            mesesHistorico: $mesesHistorico,
            frecuenciaMinima: $frecuenciaMinima,
            cantidadMinima: $cantidadMinima,
            vendedor: $vendedor,
            modoAgrupacion: $modoAgrupacion
        );

        return response()->json($data);
    }

    /**
     * Devuelve el historial de compras y facturas de un cliente para el modal de auditoría.
     */
    public function clienteDetalleFechas(Request $request, GetAvanceClienteDetalleFechasAction $action): JsonResponse
    {
        $clienteId = (int) $request->input('cliente_id');
        $ruta = (string) $request->input('ruta');
        $kpi = (string) $request->input('kpi', 'vol_general');
        $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;
        $omitirUnitarios = filter_var($request->input('omitir_unitarios_3m', false), FILTER_VALIDATE_BOOLEAN);
        $mesesHistorico = max(1, min(8, (int) $request->input('meses_historico', 3)));
        $frecuenciaMinima = max(1, (int) $request->input('frecuencia_minima', 1));
        $cantidadMinima = $request->has('cantidad_minima')
            ? max(1, (int) $request->input('cantidad_minima'))
            : ($kpi === 'cob_core' ? 4 : ($omitirUnitarios ? 2 : 1));
        $cuotaObjetivo = $request->has('cuota_objetivo') ? (float) $request->input('cuota_objetivo') : null;
        $diaVisita = $request->input('dia_visita') ? (string) $request->input('dia_visita') : null;

        $data = $action->execute(
            clienteId: $clienteId,
            ruta: $ruta,
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte,
            kpiClave: $kpi,
            omitirUnitarios3m: $omitirUnitarios,
            mesesHistorico: $mesesHistorico,
            frecuenciaMinima: $frecuenciaMinima,
            cantidadMinima: $cantidadMinima,
            cuotaObjetivo: $cuotaObjetivo,
            diaVisita: $diaVisita
        );

        return response()->json($data);
    }

    /**
     * Devuelve el historial fotográfico de visitas del cliente desde la base de datos de visitas.
     */
    public function fotosCliente(int $clienteId, \App\Actions\Web\Supervisor\Visitas\GetFotosClienteAction $action): JsonResponse
    {
        $fotos = $action->execute($clienteId);

        return response()->json([
            'success' => true,
            'cliente_id' => $clienteId,
            'fotos' => $fotos,
        ]);
    }

    /**
     * Devuelve el cálculo de días hábiles transcurridos y restantes para el período seleccionado.
     */
    public function diasHabiles(Request $request, GetAvanceInitDataAction $action): JsonResponse
    {
        $mes = (string) ($request->input('mes') ?: date('Y-m'));
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;

        $data = $action->calcularDiasHabiles($mes, $fechaCorte);

        return response()->json($data);
    }

    /**
     * Muestra la vista principal de Avance > Preventas Históricas por Rango de Fechas.
     */
    public function historicoPreventas(GetAvanceInitDataAction $action): Response
    {
        $initData = $action->execute();

        // Para histórico de preventas, el rango por defecto óptimo es los últimos 7 días hasta la fecha de corte
        $corte = Carbon::parse($initData['fecha_corte']);
        $ini7Dias = $corte->copy()->subDays(6)->format('Y-m-d');

        return Inertia::render('Supervisor/Avance/HistoricoPreventas', [
            'catalogo_rutas' => $initData['catalogo_rutas'],
            'canales' => $initData['canales'],
            'meses' => $initData['meses'],
            'fecha_inicio_default' => $ini7Dias,
            'fecha_corte_default' => $initData['fecha_corte'],
            'mes_default' => $initData['mes'],
            'dias_calendario' => $initData['dias_calendario'],
        ]);
    }

    /**
     * Devuelve la matriz consolidada de preventas por ruta y días hábiles.
     */
    public function historicoPreventasData(Request $request, GetAvanceHistoricoPreventasAction $action): JsonResponse
    {
        $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;
        $canales = (array) $request->input('canales', []);
        $rutas = (array) $request->input('rutas', []);

        $data = $action->execute(
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte,
            canales: $canales,
            rutas: $rutas
        );

        return response()->json($data);
    }

    /**
     * Devuelve el desglose detallado de clientes que compraron en la ruta para el acordeón.
     */
    public function historicoPreventasDetalleRuta(Request $request, GetAvanceHistoricoPreventasDetalleRutaAction $action): JsonResponse
    {
        $ruta = (string) $request->input('ruta');
        $fechaInicio = (string) $request->input('fecha_inicio');
        $fechaCorte = (string) $request->input('fecha_corte');

        $data = $action->execute(
            ruta: $ruta,
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte
        );

        return response()->json($data);
    }

    /**
     * Muestra la vista principal de Avance > Cluster vs LY (Análisis multianual comparativo).
     */
    public function cluster(GetAvanceClusterCatalogoAction $catalogoAction): Response
    {
        $catalogo = $catalogoAction->execute();

        return Inertia::render('Supervisor/Avance/Cluster', [
            'catalogo' => $catalogo,
        ]);
    }

    /**
     * Devuelve la matriz mensual de Sell Out vs LY para el rango seleccionado.
     */
    public function clusterMatriz(Request $request, GetAvanceClusterMatrizAction $action): JsonResponse
    {
        $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;
        $clusters = (array) $request->input('clusters', []);
        $jerarquia1 = (array) $request->input('jerarquia1', []);
        $jerarquia2 = (array) $request->input('jerarquia2', []);
        $jerarquia3 = (array) $request->input('jerarquia3', []);

        $data = $action->execute(
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte,
            clusters: $clusters,
            jerarquia1: $jerarquia1,
            jerarquia2: $jerarquia2,
            jerarquia3: $jerarquia3,
        );

        return response()->json($data);
    }

    /**
     * Devuelve el desglose mensual TY vs LY por cliente para una ruta y cluster específicos.
     */
    public function clusterClientes(Request $request, GetAvanceClusterMatrizAction $action): JsonResponse
    {
        $cluster = (string) $request->input('cluster', '');
        $ruta = (string) $request->input('ruta', '');
        $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;
        $jerarquia1 = (array) $request->input('jerarquia1', []);
        $jerarquia2 = (array) $request->input('jerarquia2', []);
        $jerarquia3 = (array) $request->input('jerarquia3', []);

        $data = $action->executeClientesRuta(
            cluster: $cluster,
            ruta: $ruta,
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte,
            jerarquia1: $jerarquia1,
            jerarquia2: $jerarquia2,
            jerarquia3: $jerarquia3,
        );

        return response()->json($data);
    }

    /**
     * Devuelve el catálogo de filtros disponible para Cluster vs LY.
     */
    public function clusterCatalogo(GetAvanceClusterCatalogoAction $action): JsonResponse
    {
        return response()->json($action->execute());
    }

    /**
     * Muestra la vista principal de Avance > Paretos & Scoring Multicriterio.
     */
    public function paretos(GetAvanceInitDataAction $action): Response
    {
        $initData = $action->execute();

        return Inertia::render('Supervisor/Avance/Paretos', [
            'catalogo_rutas' => $initData['catalogo_rutas'],
            'canales' => $initData['canales'],
            'meses' => $initData['meses'],
            'fecha_inicio_default' => $initData['fecha_inicio'],
            'fecha_corte_default' => $initData['fecha_corte'],
            'mes_default' => $initData['mes'],
            'dias_calendario' => $initData['dias_calendario'],
        ]);
    }

    /**
     * Devuelve el análisis Pareto consolidado y métricas de clientes.
     */
    public function paretosData(Request $request, GetAvanceParetoDataAction $action): JsonResponse
    {
        $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;

        $data = $action->execute(
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte
        );

        return response()->json($data);
    }

    /**
     * Devuelve el desglose de SKUs y marcas compradas por un cliente para el modal de amplitud.
     */
    public function paretoDetalleAmplitud(Request $request, GetAvanceParetoAmplitudAction $action): JsonResponse
    {
        $clienteId = (int) $request->input('cliente_id');
        $fechaInicio = (string) $request->input('fecha_inicio');
        $fechaCorte = (string) $request->input('fecha_corte');

        $items = $action->execute(
            clienteId: $clienteId,
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte
        );

        return response()->json(['items' => $items]);
    }

    /**
     * Devuelve el historial de facturas efectivas del cliente para el modal de frecuencia.
     */
    public function paretoDetalleFrecuencia(Request $request, GetAvanceParetoFrecuenciaAction $action): JsonResponse
    {
        $clienteId = (int) $request->input('cliente_id');
        $fechaInicio = (string) $request->input('fecha_inicio');
        $fechaCorte = (string) $request->input('fecha_corte');

        $compras = $action->execute(
            clienteId: $clienteId,
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte
        );

        return response()->json(['compras' => $compras]);
    }

    /**
     * Devuelve el comportamiento mensual de los últimos 6 meses para un cliente específico.
     */
    public function paretoClienteHistorial(Request $request, GetAvanceParetoClienteHistorialAction $action): JsonResponse
    {
        $clienteId = (int) $request->input('cliente_id');
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;

        $data = $action->execute(
            clienteId: $clienteId,
            fechaCorte: $fechaCorte
        );

        return response()->json($data);
    }

    /**
     * Muestra la vista principal de Avance > Avance de Entregas (Cruce Preventa vs Facturación).
     */
    public function entregas(GetAvanceInitDataAction $action): Response
    {
        $initData = $action->execute();

        return Inertia::render('Supervisor/Avance/Entregas', [
            'catalogo_rutas' => $initData['catalogo_rutas'],
            'canales' => $initData['canales'],
            'meses' => $initData['meses'],
            'fecha_inicio_default' => $initData['fecha_inicio'],
            'fecha_corte_default' => $initData['fecha_corte'],
            'mes_default' => $initData['mes'],
            'dias_calendario' => $initData['dias_calendario'],
        ]);
    }

    /**
     * Devuelve el cruce diario D-1 de preventas vs ventas facturadas por ruta.
     */
    public function entregasTablero(Request $request, GetAvanceEntregasTableroAction $action): JsonResponse
    {
        try {
            $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;
            $canal = $request->input('canal') ? (string) $request->input('canal') : null;
            $ruta = $request->input('ruta') ? (string) $request->input('ruta') : null;

            $data = $action->execute(
                fechaCorte: $fechaCorte,
                canal: $canal,
                ruta: $ruta
            );

            return response()->json($data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en entregasTablero: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'message' => 'Error al consultar entregas: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Devuelve el consolidado histórico de entregas por ruta en un rango de fechas.
     */
    public function entregasHistorico(Request $request, GetAvanceEntregasHistoricoAction $action): JsonResponse
    {
        try {
            $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
            $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;

            $data = $action->execute(
                fechaInicio: $fechaInicio,
                fechaCorte: $fechaCorte
            );

            return response()->json($data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en entregasHistorico: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'message' => 'Error al consultar histórico de entregas: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Devuelve el detalle completo de pedidos e ítems de una ruta específica en el histórico.
     */
    public function entregasHistoricoDetalleRuta(Request $request, GetAvanceEntregasDetalleRutaAction $action): JsonResponse
    {
        try {
            $ruta = (string) $request->input('ruta');
            $fechaInicio = (string) $request->input('fecha_inicio');
            $fechaCorte = (string) $request->input('fecha_corte');

            $data = $action->execute(
                ruta: $ruta,
                fechaInicio: $fechaInicio,
                fechaCorte: $fechaCorte
            );

            return response()->json($data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en entregasHistoricoDetalleRuta: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'message' => 'Error al consultar detalle de ruta: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Muestra la vista principal de Avance > Sell Out y BPC.
     */
    public function bpc(GetAvanceInitDataAction $action, GetAvanceBpcCatalogoAction $catalogoAction): Response
    {
        $initData = $action->execute();
        $bpcCat = $catalogoAction->execute();

        $mesesFallback = array_values(array_filter(array_map(
            fn ($m) => is_array($m) ? (string) ($m['valor'] ?? '') : (string) $m,
            $initData['meses'] ?? []
        )));

        return Inertia::render('Supervisor/Avance/Bpc', [
            'catalogo_rutas' => $bpcCat['rutas'] ?: $initData['catalogo_rutas'],
            'canales' => $bpcCat['canales'] ?: $initData['canales'],
            'clusters' => $bpcCat['clusters'],
            'meses' => !empty($bpcCat['meses']) ? $bpcCat['meses'] : $mesesFallback,
            'mes_default' => $bpcCat['mes_evaluado_defecto'] ?: $initData['mes'],
            'fecha_corte_default' => $bpcCat['fecha_corte_defecto'] ?: $initData['fecha_corte'],
            'fecha_inicio_default' => $initData['fecha_inicio'],
            'dias_calendario' => $initData['dias_calendario'],
        ]);
    }

    /**
     * Devuelve las dos tablas paralelas de Clientes Activos Totales y Paretos BPC.
     */
    public function bpcClientes(Request $request, GetAvanceBpcClientesAction $action): JsonResponse
    {
        try {
            $mesEvaluado = $request->input('mes_evaluado') ? (string) $request->input('mes_evaluado') : null;
            $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;
            $canales = (array) $request->input('canales', []);
            $rutas = (array) $request->input('rutas', []);
            $clusters = (array) $request->input('clusters', []);

            $data = $action->execute(
                mesEvaluado: $mesEvaluado,
                fechaCorte: $fechaCorte,
                canales: $canales,
                rutas: $rutas,
                clusters: $clusters
            );

            return response()->json($data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en bpcClientes: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'message' => 'Error al consultar clientes BPC: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Devuelve las dos tablas paralelas de Sell Out Totales y Paretos BPC en Bs.
     */
    public function bpcSellOut(Request $request, GetAvanceBpcSellOutAction $action): JsonResponse
    {
        try {
            $mesEvaluado = $request->input('mes_evaluado') ? (string) $request->input('mes_evaluado') : null;
            $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;
            $canales = (array) $request->input('canales', []);
            $rutas = (array) $request->input('rutas', []);
            $clusters = (array) $request->input('clusters', []);

            $data = $action->execute(
                mesEvaluado: $mesEvaluado,
                fechaCorte: $fechaCorte,
                canales: $canales,
                rutas: $rutas,
                clusters: $clusters
            );

            return response()->json($data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en bpcSellOut: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'message' => 'Error al consultar Sell Out BPC: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Muestra la vista principal de Avance > Horarios e Itinerario.
     */
    public function horarios(GetAvanceInitDataAction $action): Response
    {
        $initData = $action->execute();

        return Inertia::render('Supervisor/Avance/Horarios', [
            'catalogo_rutas' => $initData['catalogo_rutas'],
            'canales' => $initData['canales'],
            'meses' => $initData['meses'],
            'fecha_corte_default' => $initData['fecha_corte'],
            'fecha_inicio_default' => Carbon::parse($initData['fecha_corte'])->subDays(6)->format('Y-m-d'),
            'mes_default' => $initData['mes'],
            'dias_calendario' => $initData['dias_calendario'],
        ]);
    }

    /**
     * Devuelve la matriz comparativa de horarios (Sistema Web vs Móvil).
     */
    public function horariosMatriz(Request $request, GetAvanceHorariosMatrizAction $action): JsonResponse
    {
        try {
            $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
            $fechaFin = $request->input('fecha_fin') ? (string) $request->input('fecha_fin') : null;
            $canal = $request->input('canales') ?: $request->input('canal');
            $rutas = $request->input('rutas');
            $busqueda = $request->input('busqueda');

            $data = $action->execute(
                fechaInicio: $fechaInicio,
                fechaFin: $fechaFin,
                canal: $canal,
                rutas: $rutas,
                busqueda: $busqueda ? (string) $busqueda : null
            );

            return response()->json($data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en horariosMatriz: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'message' => 'Error al consultar matriz de horarios: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Devuelve el desglose cronológico e histórico completo de una ruta en el rango seleccionado.
     */
    public function horariosDetalleRuta(Request $request, GetAvanceHorariosDetalleRutaAction $action): JsonResponse
    {
        try {
            $ruta = (string) $request->input('ruta');
            $fechaInicio = (string) $request->input('fecha_inicio');
            $fechaFin = (string) ($request->input('fecha_fin') ?: $request->input('fecha_corte'));

            if (!$ruta || !$fechaInicio || !$fechaFin) {
                return response()->json([
                    'message' => 'Se requiere ruta, fecha de inicio y fecha de fin'
                ], 422);
            }

            $data = $action->execute(
                ruta: $ruta,
                fechaInicio: $fechaInicio,
                fechaFin: $fechaFin
            );

            return response()->json($data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en horariosDetalleRuta: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'message' => 'Error al consultar desglose histórico de la ruta: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Devuelve el timeline cronológico detallado de una jornada para una ruta y fecha.
     */
    public function horariosTimeline(Request $request, GetAvanceHorariosTimelineAction $action): JsonResponse
    {
        try {
            $fecha = (string) $request->input('fecha');
            $ruta = (string) $request->input('ruta');

            if (!$fecha || !$ruta) {
                return response()->json([
                    'message' => 'Se requiere fecha y ruta'
                ], 422);
            }

            $data = $action->execute(fecha: $fecha, ruta: $ruta);

            return response()->json($data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en horariosTimeline: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'message' => 'Error al consultar timeline de horarios: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Devuelve la secuencia 1..N de clientes y coordenadas para el mapa del itinerario.
     */
    public function itinerarioSecuencia(Request $request, GetAvanceItinerarioSecuenciaAction $action): JsonResponse
    {
        try {
            $ruta = (string) $request->input('ruta');
            $dia = $request->input('dia') ? (string) $request->input('dia') : null;

            if (!$ruta) {
                return response()->json([
                    'message' => 'Se requiere la ruta'
                ], 422);
            }

            $data = $action->execute(ruta: $ruta, diaNorm: $dia);

            return response()->json($data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en itinerarioSecuencia: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'message' => 'Error al consultar secuencia de itinerario: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Guarda el nuevo orden secuencial 1..N de clientes para una ruta y día.
     */
    public function itinerarioGuardar(Request $request, SaveAvanceItinerarioSecuenciaAction $action): JsonResponse
    {
        try {
            $ruta = (string) $request->input('ruta');
            $dia = (string) $request->input('dia');
            $secuencia = (array) $request->input('secuencia', []);

            if (!$ruta || !$dia) {
                return response()->json([
                    'message' => 'Se requiere ruta y día'
                ], 422);
            }

            $afectados = $action->execute(ruta: $ruta, diaNorm: $dia, secuencia: $secuencia);

            return response()->json([
                'status' => 'success',
                'message' => 'Secuencia guardada exitosamente',
                'total_guardados' => $afectados,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en itinerarioGuardar: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'message' => 'Error al guardar secuencia de itinerario: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Muestra la vista principal de Avance > Acumulado Covers.
     */
    public function covers(GetAvanceInitDataAction $action): Response
    {
        $initData = $action->execute();

        return Inertia::render('Supervisor/Avance/Covers', [
            'catalogo_rutas' => $initData['catalogo_rutas'],
            'canales' => $initData['canales'],
            'meses' => $initData['meses'],
            'fecha_inicio_default' => $initData['fecha_inicio'],
            'fecha_corte_default' => $initData['fecha_corte'],
            'mes_default' => $initData['mes'],
            'dias_calendario' => $initData['dias_calendario'],
        ]);
    }

    /**
     * Devuelve la matriz consolidada de covers por ruta para el rango seleccionado.
     */
    public function coversData(Request $request, GetAvanceCoversAction $action): JsonResponse
    {
        $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;
        $canales = (array) $request->input('canales', []);
        $rutas = (array) $request->input('rutas', []);

        $data = $action->execute(
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte,
            canales: $canales,
            rutas: $rutas
        );

        return response()->json($data);
    }

    /**
     * Devuelve el detalle monográfico de clientes y evolución cronológica día a día de una ruta.
     */
    public function coversDetalleRuta(Request $request, GetAvanceCoversDetalleRutaAction $action): JsonResponse
    {
        $ruta = (string) $request->input('ruta');
        $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;

        if (!$ruta) {
            return response()->json(['message' => 'Ruta no especificada'], 422);
        }

        $data = $action->execute(
            ruta: $ruta,
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte
        );

        return response()->json($data);
    }

    /**
     * Muestra la vista principal de Avance > Gráficos de Avance.
     */
    public function graficos(GetAvanceInitDataAction $action): Response
    {
        $initData = $action->execute();

        return Inertia::render('Supervisor/Avance/Graficos', [
            'catalogo_rutas' => $initData['catalogo_rutas'],
            'canales' => $initData['canales'],
            'meses' => $initData['meses'],
            'fecha_inicio_default' => $initData['fecha_inicio'],
            'fecha_corte_default' => $initData['fecha_corte'],
            'mes_default' => $initData['mes'],
            'dias_calendario' => $initData['dias_calendario'],
        ]);
    }

    /**
     * Devuelve las series cronológicas y acumuladas de volumen y cobertura para el gráfico de líneas.
     */
    public function graficosData(Request $request, GetAvanceGraficosAction $action): JsonResponse
    {
        $fechaInicio = $request->input('fecha_inicio') ? (string) $request->input('fecha_inicio') : null;
        $fechaCorte = $request->input('fecha_corte') ? (string) $request->input('fecha_corte') : null;
        $canales = (array) $request->input('canales', []);
        $rutas = (array) $request->input('rutas', []);

        $data = $action->execute(
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte,
            canales: $canales,
            rutas: $rutas
        );

        return response()->json($data);
    }
}

