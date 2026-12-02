<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Actions\Web\Supervisor\Ruteo\GetCatalogoRutasAction;
use App\Actions\Web\Supervisor\Ruteo\GetCercanosInitDataAction;
use App\Actions\Web\Supervisor\Ruteo\GetClientesCercanosAction;
use App\Actions\Web\Supervisor\Ruteo\GetKpisVentasClienteAction;
use App\Actions\Web\Supervisor\Ruteo\GetRuteoDataAction;
use App\Actions\Web\Supervisor\Ruteo\GetVentasClienteAction;
use App\Actions\Web\Supervisor\Ruteo\GetVisitasClienteAction;
use App\Actions\Web\Supervisor\Ruteo\ResolveMapsUrlAction;
use App\Actions\Web\Supervisor\Saneamiento\AuditarCalidadAction;
use App\Actions\Web\Supervisor\Saneamiento\AuditarDiasDesalineadosAction;
use App\Actions\Web\Supervisor\Saneamiento\AuditarDuplicadosAction;
use App\Actions\Web\Supervisor\Saneamiento\AuditarSaneamientoBdAction;
use App\Actions\Web\Supervisor\Saneamiento\AutoOrdenarRuteoCronologicoAction;
use App\Actions\Web\Supervisor\Saneamiento\ChangeDiaPropuestaAction;
use App\Actions\Web\Supervisor\Saneamiento\ChangeEstadoPropuestaAction;
use App\Actions\Web\Supervisor\Saneamiento\GetClientesFronterasAction;
use App\Actions\Web\Supervisor\Saneamiento\GetRuteoCronologicoDataAction;
use App\Actions\Web\Supervisor\Saneamiento\GetSaneamientoCatalogoAction;
use App\Actions\Web\Supervisor\Saneamiento\GetSaneamientoFronterasAction;
use App\Actions\Web\Supervisor\Saneamiento\ListPropuestasAction;
use App\Actions\Web\Supervisor\Saneamiento\RevertPropuestaAction;
use App\Actions\Web\Supervisor\Saneamiento\SaveFronteraDiaAction;
use App\Actions\Web\Supervisor\Saneamiento\SaveFronteraRutaAction;
use App\Actions\Web\Supervisor\Saneamiento\SavePropuestaAction;
use App\Actions\Web\Supervisor\Saneamiento\SaveRuteoCronologicoAction;
use App\Actions\Web\Supervisor\Saneamiento\SearchClientesSaneamientoAction;
use App\Actions\Web\Supervisor\Visitas\GetFotosClienteAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Ruteo\GetCercanosDataRequest;
use App\Http\Requests\Web\Ruteo\GetRuteoDataRequest;
use App\Http\Requests\Web\Ruteo\GetVentasClienteRequest;
use App\Models\Supervisor\PanRuteo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SupervisorSaneamientoController extends Controller
{
    /**
     * Vista 1: Visor y Fronteras GIS (Mosaico Territorial y Puntos).
     */
    public function visor(GetCatalogoRutasAction $action): Response
    {
        $catalogoData = $action->execute();

        return Inertia::render('Supervisor/Saneamiento/Visor', [
            'catalogo_rutas' => $catalogoData['catalogo'],
            'canales' => $catalogoData['canales'],
            'submoduloActivo' => 'visor',
        ]);
    }

    /**
     * Datos espaciales de clientes y polígonos para Visor y Fronteras.
     */
    public function getVisorData(GetRuteoDataRequest $request, GetRuteoDataAction $action): JsonResponse
    {
        $resultado = $action->execute(
            canales: $request->canales(),
            rutas: $request->rutas(),
            dias: $request->dias(),
            verFronteraRutas: $request->verFronteraRutas(),
            verFronteraDias: $request->verFronteraDias(),
            soloActivos: $request->soloActivos(),
            modoVista: $request->modoVista(),
            estadoCliente: $request->estadoCliente()
        );

        return response()->json($resultado);
    }

    /**
     * KPIs de ventas (monto acumulado y frecuencia de compra del mes actual y mes anterior) desde fact_ventas.
     */
    public function getKpisVentasCliente(int|string $clienteId, GetKpisVentasClienteAction $action): JsonResponse
    {
        try {
            return response()->json($action->execute($clienteId));
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Ajusta y propone modificaciones RTM para uno o múltiples clientes (Ruta y/o Día de visita).
     * NOTA: La tabla pan_ruteo nunca se modifica directamente; se registra en auditoria_saneamiento_propuestas.
     */
    public function ajustarRtm(Request $request, SavePropuestaAction $propuestaAction): JsonResponse
    {
        $request->validate([
            'cliente_id' => ['nullable'],
            'cliente_ids' => ['nullable', 'array'],
            'ruta_propuesta' => ['required', 'string'],
            'dia_propuesto' => ['nullable', 'string'],
            'observaciones' => ['nullable', 'string'],
        ]);

        $ids = [];
        if ($request->filled('cliente_id')) {
            $ids[] = (int) $request->input('cliente_id');
        }
        if ($request->filled('cliente_ids')) {
            foreach ((array) $request->input('cliente_ids') as $cid) {
                if ((int) $cid > 0) {
                    $ids[] = (int) $cid;
                }
            }
        }
        $ids = array_values(array_unique($ids));

        if (empty($ids)) {
            return response()->json([
                'success' => false,
                'message' => 'No se especificaron clientes para realizar el ajuste RTM.',
            ], 422);
        }

        $rutaPropuesta = strtoupper(trim((string) $request->input('ruta_propuesta')));
        $diaPropuesto = strtoupper(trim((string) $request->input('dia_propuesto', '')));
        $observaciones = (string) ($request->input('observaciones') ?: 'Ajuste dinámico RTM desde Visor y Fronteras');
        $activarCliente = $request->boolean('activar_cliente');

        $clientes = PanRuteo::query()->whereIn('cliente_id', $ids)->get();
        if ($clientes->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Los clientes indicados no fueron encontrados en el padrón.',
            ], 404);
        }

        // Si se solicitó activación simultánea, actualizar estado en pan_ruteo
        if ($activarCliente) {
            PanRuteo::query()->whereIn('cliente_id', $ids)->update(['estado' => 'Activo']);
        }

        $cleanDia = function (?string $dia): string {
            if (!$dia) return '';
            $clean = str_replace(
                ['á', 'é', 'í', 'ó', 'ú', 'Á', 'É', 'Í', 'Ó', 'Ú'],
                ['a', 'e', 'i', 'o', 'u', 'A', 'E', 'I', 'O', 'U'],
                $dia
            );
            return strtoupper(trim($clean));
        };

        $conn = DB::connection('supervisor');
        $propuestasRegistradas = [];
        $propuestasDescartadas = [];

        foreach ($clientes as $cliente) {
            $cid = (int) $cliente->cliente_id;
            $rutaActual = strtoupper(trim((string) ($cliente->ruta ?? '')));
            $diaActual = (string) ($cliente->dia_norm ?? 'SIN DIA');
            $diaDestino = $diaPropuesto ?: $diaActual;

            $esMismaRuta = ($rutaPropuesta === $rutaActual);
            $esMismoDia = ($cleanDia($diaDestino) === $cleanDia($diaActual));

            if ($esMismaRuta && $esMismoDia) {
                // El cliente vuelve a su ruta y día originales de pan_ruteo:
                // Descartar propuestas pendientes o aplicadas previas para este cliente
                $afectadas = $conn->table('auditoria_saneamiento_propuestas')
                    ->where('cliente_id_origen', $cid)
                    ->whereIn('estado', ['PENDIENTE', 'APLICADO'])
                    ->update([
                        'estado' => 'DESCARTADO',
                        'observaciones' => DB::raw("CONCAT(COALESCE(observaciones, ''), ' [Descartado automáticamente al volver al estado original]')"),
                    ]);

                $propuestasDescartadas[] = [
                    'cliente_id' => $cid,
                    'ruta_original' => $rutaActual,
                    'dia_original' => $diaActual,
                    'descartado' => true,
                    'propuestas_afectadas' => $afectadas,
                    'activado' => $activarCliente,
                ];
            } else {
                $propId = $propuestaAction->execute([
                    'tipo_hallazgo' => $activarCliente ? 'ACTIVACION_Y_AJUSTE_RTM' : 'AJUSTE_RTM',
                    'cliente_id_origen' => $cid,
                    'cliente_nombre' => $cliente->cliente,
                    'ruta_actual' => $rutaActual,
                    'dia_actual' => $diaActual,
                    'ruta_propuesta' => $rutaPropuesta,
                    'dia_propuesto' => $diaDestino,
                    'accion_propuesta' => $activarCliente ? 'REASIGNAR_Y_ACTIVAR' : 'REASIGNAR_RTM',
                    'observaciones' => $observaciones . ($activarCliente ? ' [Reactivado a Activo]' : ''),
                    'estado' => 'PENDIENTE',
                ]);

                $propuestasRegistradas[] = [
                    'cliente_id' => $cid,
                    'propuesta_id' => $propId,
                    'ruta_anterior' => $rutaActual,
                    'ruta_nueva' => $rutaPropuesta,
                    'dia_anterior' => $diaActual,
                    'dia_nuevo' => $diaDestino,
                    'activado' => $activarCliente,
                ];
            }
        }

        $totalAfectados = count($propuestasRegistradas) + count($propuestasDescartadas);

        if (count($propuestasDescartadas) > 0 && count($propuestasRegistradas) === 0) {
            $msg = count($propuestasDescartadas) === 1
                ? "El cliente {$ids[0]} volvió a su ruta y día originales ({$clientes[0]->ruta} - {$clientes[0]->dia_norm}). Se descartó la propuesta de ajuste" . ($activarCliente ? " y se reactivó a estado Activo." : ".")
                : "Se descartaron las propuestas para " . count($propuestasDescartadas) . " cliente(s) al volver a su configuración original" . ($activarCliente ? " y se reactivaron a estado Activo." : ".");
        } elseif (count($propuestasRegistradas) > 0 && count($propuestasDescartadas) === 0) {
            $msg = count($propuestasRegistradas) === 1
                ? "Propuesta RTM registrada para el cliente {$ids[0]}: Ruta {$rutaPropuesta}" . ($diaPropuesto ? " ({$diaPropuesto})" : "") . ($activarCliente ? " y reactivado a estado Activo." : ".")
                : "Se registraron " . count($propuestasRegistradas) . " propuestas RTM para la Ruta {$rutaPropuesta}" . ($activarCliente ? " y reactivados a estado Activo." : ".");
        } else {
            $msg = "Se procesaron {$totalAfectados} clientes: " . count($propuestasRegistradas) . " propuesta(s) registrada(s) y " . count($propuestasDescartadas) . " propuesta(s) descartada(s) al volver al estado original.";
        }

        return response()->json([
            'success' => true,
            'message' => $msg,
            'total_afectados' => $totalAfectados,
            'propuestas' => $propuestasRegistradas,
            'descartadas' => $propuestasDescartadas,
            'revertido_a_original' => (count($propuestasRegistradas) === 0 && count($propuestasDescartadas) > 0),
        ]);
    }

    /**
     * Reactiva uno o múltiples clientes marcándolos como 'Activo' y registrando la auditoría correspondiente.
     */
    public function activarCliente(Request $request, SavePropuestaAction $propuestaAction): JsonResponse
    {
        $request->validate([
            'cliente_id' => ['nullable'],
            'cliente_ids' => ['nullable', 'array'],
            'observaciones' => ['nullable', 'string'],
        ]);

        $ids = [];
        if ($request->filled('cliente_id')) {
            $ids[] = (int) $request->input('cliente_id');
        }
        if ($request->filled('cliente_ids')) {
            foreach ((array) $request->input('cliente_ids') as $cid) {
                if ((int) $cid > 0) {
                    $ids[] = (int) $cid;
                }
            }
        }
        $ids = array_values(array_unique($ids));

        if (empty($ids)) {
            return response()->json([
                'success' => false,
                'message' => 'No se especificaron clientes para activar.',
            ], 422);
        }

        $observaciones = (string) ($request->input('observaciones') ?: 'Activación directa de cliente desde Visor territorial');

        $clientes = PanRuteo::query()->whereIn('cliente_id', $ids)->get();
        if ($clientes->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Los clientes indicados no fueron encontrados en el padrón.',
            ], 404);
        }

        // 1. Actualizar estado a 'Activo' en pan_ruteo
        PanRuteo::query()->whereIn('cliente_id', $ids)->update(['estado' => 'Activo']);

        // 2. Registrar auditoría de activación
        foreach ($clientes as $cliente) {
            $cid = (int) $cliente->cliente_id;
            $rutaActual = (string) ($cliente->ruta ?? '');
            $diaActual = (string) ($cliente->dia_norm ?? 'SIN DIA');

            $propuestaAction->execute([
                'tipo_hallazgo' => 'ACTIVACION_CLIENTE',
                'cliente_id_origen' => $cid,
                'cliente_nombre' => $cliente->cliente,
                'ruta_actual' => $rutaActual,
                'dia_actual' => $diaActual,
                'ruta_propuesta' => $rutaActual,
                'dia_propuesto' => $diaActual,
                'accion_propuesta' => 'ACTIVAR_CLIENTE',
                'observaciones' => $observaciones,
                'estado' => 'APLICADO',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => count($ids) === 1
                ? "Cliente {$ids[0]} reactivado a estado Activo exitosamente."
                : count($ids) . " clientes reactivados a estado Activo exitosamente.",
            'total_activados' => count($ids),
            'cliente_ids' => $ids,
        ]);
    }

    /**
     * Vista 2: Clientes Cercanos (Radar Geográfico Espacial).
     */
    public function cercanos(GetCercanosInitDataAction $action): Response
    {
        $initData = $action->execute();

        return Inertia::render('Supervisor/Saneamiento/Cercanos', [
            'catalogo_rutas' => $initData['catalogo_rutas'] ?? [],
            'canales' => $initData['canales'] ?? [],
            'anios_disponibles' => $initData['anios_disponibles'] ?? [2026],
            'anio_default' => $initData['anio_default'] ?? 2026,
            'meses_default' => $initData['meses_default'] ?? [1, 2, 3],
            'fronteras_rutas' => $initData['fronteras_rutas'] ?? [],
            'fronteras_dias' => $initData['fronteras_dias'] ?? [],
            'submoduloActivo' => 'cercanos',
        ]);
    }

    /**
     * Clientes en radio de búsqueda para Clientes Cercanos.
     */
    public function getCercanosData(GetCercanosDataRequest $request, GetClientesCercanosAction $action): JsonResponse
    {
        $data = $action->execute(
            lat: $request->latitud(),
            lng: $request->longitud(),
            radio: $request->radio(),
            canales: $request->canales(),
            rutas: $request->rutas(),
            meses: $request->meses(),
            anio: $request->anio(),
            soloActivos: $request->soloActivos()
        );

        return response()->json($data);
    }

    /**
     * Resuelve URLs cortas de Google Maps a coordenadas WGS84.
     */
    public function resolverEnlaceMaps(Request $request, ResolveMapsUrlAction $action): JsonResponse
    {
        $input = (string) ($request->input('url') ?? $request->input('input', ''));
        $coords = $action->execute($input);

        return response()->json($coords);
    }

    /**
     * Historial de ventas del cliente para el panel de cercanos.
     */
    public function getVentasCliente(GetVentasClienteRequest $request, string|int $clienteId, GetVentasClienteAction $action): JsonResponse
    {
        $resultado = $action->execute(
            clienteId: $clienteId,
            anio: $request->anio(),
            meses: $request->meses()
        );

        return response()->json($resultado);
    }

    /**
     * Historial de visitas y fotos del cliente para el panel de cercanos.
     */
    public function getVisitasCliente(string|int $clienteId, GetVisitasClienteAction $action): JsonResponse
    {
        $visitas = $action->execute($clienteId);
        return response()->json($visitas);
    }

    /**
     * Alias de compatibilidad: Fronteras e Intrusos Territoriales.
     */
    public function intrusos(GetCatalogoRutasAction $action): Response
    {
        return $this->visor($action);
    }

    /**
     * Vista 2: Detección y Resolución de Clientes Duplicados.
     */
    public function duplicados(GetSaneamientoCatalogoAction $catalogoAction): Response
    {
        $catalogo = $catalogoAction->execute();

        return Inertia::render('Supervisor/Saneamiento/Duplicados', [
            'catalogo' => $catalogo,
            'submoduloActivo' => 'duplicados',
        ]);
    }

    /**
     * Vista 3: Días Desalineados y Reasignación de Días.
     */
    public function dias(): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route('supervisor.saneamiento.visor', ['filtro' => 'multidia']);
    }

    /**
     * Vista 4: Auditoría de Calidad de Datos del Padrón (Redirigido a Matriz Saneamiento BD).
     */
    public function calidad(): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route('supervisor.saneamiento.bd');
    }

    /**
     * Vista 5: Matriz y Auditoría Global Saneamiento BD.
     */
    public function bd(GetSaneamientoCatalogoAction $catalogoAction): Response
    {
        $catalogo = $catalogoAction->execute();

        return Inertia::render('Supervisor/Saneamiento/Bd', [
            'catalogo' => $catalogo,
            'submoduloActivo' => 'bd',
        ]);
    }

    /**
     * Vista 6: Historial y Gestión de Propuestas de Saneamiento.
     */
    public function propuestas(GetSaneamientoCatalogoAction $catalogoAction): Response
    {
        $catalogo = $catalogoAction->execute();

        return Inertia::render('Supervisor/Saneamiento/Propuestas', [
            'catalogo' => $catalogo,
            'submoduloActivo' => 'propuestas',
        ]);
    }

    // ── API: Catálogo ──────────────────────────────────────────────────────────

    public function catalogo(GetSaneamientoCatalogoAction $action): JsonResponse
    {
        return response()->json($action->execute());
    }

    // ── API: Fronteras e Intrusos Multi-Ruta ───────────────────────────────────

    public function fronterasTodas(Request $request, GetSaneamientoFronterasAction $action): JsonResponse
    {
        $canal = $request->query('canal');
        return response()->json($action->execute($canal));
    }

    public function clientesActivos(Request $request, GetClientesFronterasAction $action): JsonResponse
    {
        $rutas = (array) $request->input('rutas', []);
        return response()->json($action->execute($rutas));
    }

    public function propuestasPendientesFronteras(Request $request, ListPropuestasAction $action): JsonResponse
    {
        $rutas = $request->input('rutas');
        if (is_string($rutas)) {
            $rutas = explode(',', $rutas);
        }

        $propuestas = $action->execute(
            tipoHallazgo: 'INTRUSO_FRONTERA',
            rutas: is_array($rutas) ? $rutas : null,
            estado: 'PENDIENTE'
        );

        return response()->json($propuestas);
    }

    public function crearPropuestaIntruso(Request $request, SavePropuestaAction $action): JsonResponse
    {
        $payload = $request->all();
        $payload['tipo_hallazgo'] = 'INTRUSO_FRONTERA';
        $payload['accion_propuesta'] = 'REASIGNAR_RUTA';

        $propuestaId = $action->execute($payload);

        return response()->json([
            'status' => 'success',
            'propuesta_id' => $propuestaId,
            'mensaje' => 'Propuesta registrada en estado PENDIENTE.',
        ]);
    }

    public function cambiarEstadoPropuestaIntruso(Request $request, ChangeEstadoPropuestaAction $action): JsonResponse
    {
        $propuestaId = (int) $request->input('propuesta_id', 0);
        $nuevoEstado = (string) $request->input('estado', 'APLICADO');

        $action->execute($propuestaId, $nuevoEstado);

        return response()->json([
            'status' => 'success',
            'propuesta_id' => $propuestaId,
            'nuevo_estado' => strtoupper(trim($nuevoEstado)),
        ]);
    }

    public function cambiarDiaPropuestaIntruso(Request $request, ChangeDiaPropuestaAction $action): JsonResponse
    {
        $propuestaId = (int) $request->input('propuesta_id', 0);
        $nuevoDia = (string) $request->input('dia_propuesto', '');

        $action->execute($propuestaId, $nuevoDia);

        return response()->json([
            'status' => 'success',
            'propuesta_id' => $propuestaId,
            'dia_propuesto' => strtoupper(trim($nuevoDia)),
        ]);
    }

    public function revertirPropuestaIntruso(Request $request, RevertPropuestaAction $action): JsonResponse
    {
        $propuestaId = (int) $request->input('propuesta_id', 0);
        $exito = $action->execute($propuestaId, 'INTRUSO_FRONTERA');

        return response()->json([
            'status' => $exito ? 'success' : 'not_found',
            'revertido' => $exito,
            'propuesta_id' => $propuestaId,
        ]);
    }

    public function guardarFronteraRuta(Request $request, SaveFronteraRutaAction $action): JsonResponse
    {
        $ruta = (string) $request->input('ruta', '');
        $coords = (array) $request->input('coordenadas', []);

        $id = $action->execute($ruta, $coords, 'MANUAL_SUPERVISOR');

        return response()->json([
            'status' => 'ok',
            'frontera_id' => $id,
        ]);
    }

    // ── API: Duplicados ────────────────────────────────────────────────────────

    public function auditarDuplicados(Request $request, AuditarDuplicadosAction $action): JsonResponse
    {
        $rutas = $request->input('rutas');
        $canales = $request->input('canales');
        $radio = (float) $request->input('radio_metros', 20.0);
        $tipoGrupo = $request->input('tipo_grupo');
        $periodo = $request->input('periodo');

        if (is_string($rutas) && trim($rutas) !== '') {
            $rutas = array_filter(array_map('trim', explode(',', $rutas)));
        }
        if (is_string($canales) && trim($canales) !== '') {
            $canales = array_filter(array_map('trim', explode(',', $canales)));
        }

        return response()->json($action->execute(
            rutas: !empty($rutas) ? (array) $rutas : null,
            radioMetros: $radio,
            tipoGrupo: is_string($tipoGrupo) ? $tipoGrupo : null,
            canales: !empty($canales) ? (array) $canales : null,
            periodo: is_string($periodo) && trim($periodo) !== '' ? trim($periodo) : null
        ));
    }

    public function propuestasPendientesDuplicados(Request $request, ListPropuestasAction $action): JsonResponse
    {
        $rutas = $request->input('rutas');
        if (is_string($rutas)) {
            $rutas = explode(',', $rutas);
        }

        return response()->json($action->execute(
            tipoHallazgo: 'DUPLICADO',
            rutas: is_array($rutas) ? $rutas : null,
            estado: 'PENDIENTE'
        ));
    }

    public function crearPropuestaDuplicado(Request $request, SavePropuestaAction $action): JsonResponse
    {
        $payload = $request->all();
        $payload['tipo_hallazgo'] = 'DUPLICADO';

        $propuestaId = $action->execute($payload);

        return response()->json([
            'status' => 'success',
            'propuesta_id' => $propuestaId,
            'mensaje' => 'Propuesta de duplicado registrada.',
        ]);
    }

    public function cambiarEstadoPropuestaDuplicado(Request $request, ChangeEstadoPropuestaAction $action): JsonResponse
    {
        $propuestaId = (int) $request->input('propuesta_id', 0);
        $nuevoEstado = (string) $request->input('estado', 'APLICADO');

        $action->execute($propuestaId, $nuevoEstado);

        return response()->json([
            'status' => 'success',
            'propuesta_id' => $propuestaId,
            'nuevo_estado' => strtoupper(trim($nuevoEstado)),
        ]);
    }

    public function revertirPropuestaDuplicado(Request $request, RevertPropuestaAction $action): JsonResponse
    {
        $propuestaId = (int) $request->input('propuesta_id', 0);
        $exito = $action->execute($propuestaId, 'DUPLICADO');

        return response()->json([
            'status' => $exito ? 'success' : 'not_found',
            'revertido' => $exito,
            'propuesta_id' => $propuestaId,
        ]);
    }

    public function cambiosClienteDuplicados(int|string $clienteId): JsonResponse
    {
        $conn = DB::connection('supervisor');
        $cambios = $conn->table('auditoria_ruteo_cambios as a')
            ->where('a.cliente_id', (int) $clienteId)
            ->select([
                'a.id',
                'a.cliente_id',
                'a.archivo_origen',
                'a.tipo_evento',
                'a.campo_afectado',
                DB::raw("COALESCE(a.valor_anterior, '-') AS valor_anterior"),
                DB::raw("COALESCE(a.valor_nuevo, '-') AS valor_nuevo"),
                'a.fecha_auditoria',
                DB::raw("DATE_FORMAT(a.fecha_auditoria, '%Y-%m-%d %H:%i') AS fecha_auditoria_fmt"),
                'a.estado_auditoria',
                DB::raw("COALESCE(a.observaciones, '') AS observaciones"),
                DB::raw("COALESCE(a.auditado_por, '') AS auditado_por"),
                DB::raw("DATE_FORMAT(a.fecha_resolucion, '%Y-%m-%d %H:%i') AS fecha_resolucion"),
            ])
            ->orderByRaw("COALESCE(a.fecha_resolucion, a.fecha_auditoria) DESC")
            ->orderByDesc('a.id')
            ->get();

        return response()->json([
            'cliente_id' => (int) $clienteId,
            'cambios' => $cambios,
            'total' => $cambios->count(),
        ]);
    }

    // ── API: Días Desalineados ─────────────────────────────────────────────────

    public function auditarDias(Request $request, AuditarDiasDesalineadosAction $action): JsonResponse
    {
        $ruta = (string) $request->query('ruta', '');
        $buffer = (float) $request->query('buffer', 35.0);

        return response()->json($action->execute($ruta, $buffer));
    }

    public function propuestasPendientesDias(Request $request, ListPropuestasAction $action): JsonResponse
    {
        $ruta = (string) $request->query('ruta', '');
        return response()->json($action->execute(
            tipoHallazgo: 'DIA_DESALINEADO',
            rutas: $ruta !== '' ? [$ruta] : null,
            estado: 'PENDIENTE'
        ));
    }

    public function cambiarDia(
        Request $request,
        SavePropuestaAction $saveAction,
        AuditarDiasDesalineadosAction $diasAction
    ): JsonResponse {
        $payload = $request->all();
        $payload['tipo_hallazgo'] = 'DIA_DESALINEADO';
        $payload['accion_propuesta'] = 'CAMBIO_DIA';

        $propuestaId = $saveAction->execute($payload);

        $ruta = (string) ($payload['ruta'] ?? '');
        $buffer = (float) ($payload['buffer_metros'] ?? 35.0);

        $distribucionActualizada = $ruta !== '' ? $diasAction->execute($ruta, $buffer) : null;

        return response()->json([
            'status' => 'success',
            'propuesta_id' => $propuestaId,
            'mensaje' => 'Cambio de día propuesto registrado.',
            'distribucion_actualizada' => $distribucionActualizada,
        ]);
    }

    public function cambiarEstadoDia(Request $request, ChangeEstadoPropuestaAction $action): JsonResponse
    {
        $propuestaId = (int) $request->input('propuesta_id', 0);
        $nuevoEstado = (string) $request->input('estado', 'APLICADO');

        $action->execute($propuestaId, $nuevoEstado);

        return response()->json([
            'status' => 'success',
            'propuesta_id' => $propuestaId,
            'nuevo_estado' => strtoupper(trim($nuevoEstado)),
        ]);
    }

    public function revertirDia(
        Request $request,
        RevertPropuestaAction $revertAction,
        AuditarDiasDesalineadosAction $diasAction
    ): JsonResponse {
        $propuestaId = (int) $request->input('propuesta_id', 0);
        $ruta = (string) $request->input('ruta', '');

        $exito = $revertAction->execute($propuestaId, 'DIA_DESALINEADO');

        $distribucionActualizada = ($ruta !== '') ? $diasAction->execute($ruta) : null;

        return response()->json([
            'status' => $exito ? 'success' : 'not_found',
            'revertido' => $exito,
            'distribucion_actualizada' => $distribucionActualizada,
        ]);
    }

    public function guardarFronteraDia(Request $request, SaveFronteraDiaAction $action): JsonResponse
    {
        $ruta = (string) $request->input('ruta', '');
        $dia = (string) $request->input('dia', '');
        $coords = (array) $request->input('coordenadas', []);

        $id = $action->execute($ruta, $dia, $coords, 'MANUAL_SUPERVISOR');

        return response()->json([
            'status' => 'success',
            'frontera_dia_id' => $id,
        ]);
    }

    // ── API: Matriz BD ────────────────────────────────────────────────────────

    public function matrizBd(Request $request, AuditarSaneamientoBdAction $action): JsonResponse
    {
        $canal = $request->input('canal');
        $rutas = $request->input('rutas');
        $dia = $request->input('dia');
        $tipoError = $request->input('tipo_error');
        $busqueda = $request->input('busqueda');

        return response()->json($action->execute(
            canal: $canal ? (string) $canal : null,
            rutas: is_array($rutas) ? $rutas : null,
            dia: $dia ? (string) $dia : null,
            tipoError: $tipoError ? (string) $tipoError : null,
            busqueda: $busqueda ? (string) $busqueda : null
        ));
    }

    // ── API: Propuestas y Resumen Global ───────────────────────────────────────

    public function historialPropuestas(Request $request, ListPropuestasAction $action): JsonResponse
    {
        $tipo = $request->input('tipo') ?: $request->query('tipo');
        $estado = $request->input('estado') ?: $request->query('estado', 'TODOS');
        $ruta = $request->input('ruta') ?: $request->query('ruta');
        $rutasRaw = $request->input('rutas') ?: $request->query('rutas');

        $rutas = null;
        if (!empty($rutasRaw)) {
            $rutas = is_array($rutasRaw) ? $rutasRaw : explode(',', (string) $rutasRaw);
        } elseif (!empty($ruta) && strtoupper($ruta) !== 'TODOS') {
            $rutas = [$ruta];
        }

        $busqueda = $request->input('busqueda') ?: $request->query('busqueda') ?: $request->input('q') ?: $request->query('q');
        $limit = (int) ($request->input('limit') ?: $request->query('limit', 500));

        return response()->json($action->execute(
            tipoHallazgo: $tipo ? (string) $tipo : null,
            rutas: $rutas,
            estado: $estado ? (string) $estado : 'TODOS',
            soloUltimasPorCliente: false,
            limit: $limit > 0 ? $limit : 500,
            busqueda: $busqueda ? (string) $busqueda : null
        ));
    }

    public function actualizarEstadoPropuesta(Request $request, ChangeEstadoPropuestaAction $action): JsonResponse
    {
        $propuestaId = (int) $request->input('propuesta_id', 0);
        $nuevoEstado = (string) $request->input('estado', 'APLICADO');

        $action->execute($propuestaId, $nuevoEstado);

        return response()->json([
            'status' => 'ok',
            'propuesta_id' => $propuestaId,
            'nuevo_estado' => strtoupper(trim($nuevoEstado)),
        ]);
    }

    public function actualizarEstadoMasivo(Request $request, ChangeEstadoPropuestaAction $action): JsonResponse
    {
        $ids = (array) $request->input('ids', []);
        $nuevoEstado = (string) $request->input('estado', 'APLICADO');

        $count = $action->execute($ids, $nuevoEstado);

        return response()->json([
            'status' => 'ok',
            'actualizados' => $count,
            'nuevo_estado' => strtoupper(trim($nuevoEstado)),
        ]);
    }

    /**
     * Vista 7: Ruteo Cronológico (Ordenamiento de Visitas por Ruta y Día).
     */
    public function cronologico(GetCatalogoRutasAction $action): Response
    {
        $catalogoData = $action->execute();

        return Inertia::render('Supervisor/Saneamiento/RuteoCronologico', [
            'catalogo_rutas' => $catalogoData['catalogo'],
            'canales' => $catalogoData['canales'],
            'submoduloActivo' => 'cronologico',
        ]);
    }

    /**
     * Obtiene clientes de una ruta y día junto con su orden de visita guardado.
     */
    public function getCronologicoData(Request $request, GetRuteoCronologicoDataAction $action): JsonResponse
    {
        $request->validate([
            'ruta' => ['required', 'string'],
            'dia' => ['required', 'string'],
        ]);

        return response()->json($action->execute(
            ruta: (string) $request->input('ruta'),
            dia: (string) $request->input('dia')
        ));
    }

    /**
     * Guarda la secuencia cronológica de clientes para una ruta y día en pan_ruteo_cronologico.
     */
    public function saveCronologico(Request $request, SaveRuteoCronologicoAction $action): JsonResponse
    {
        $request->validate([
            'ruta' => ['required', 'string'],
            'dia' => ['required', 'string'],
            'secuencia' => ['present', 'array'],
            'secuencia.*.cliente_id' => ['required', 'integer'],
            'secuencia.*.orden' => ['required', 'integer', 'min:1'],
        ]);

        $resultado = $action->execute(
            ruta: (string) $request->input('ruta'),
            dia: (string) $request->input('dia'),
            secuencia: (array) $request->input('secuencia', [])
        );

        return response()->json([
            'success' => true,
            'message' => $resultado['guardados'] > 0
                ? "Secuencia cronológica guardada ({$resultado['guardados']} clientes ordenados)."
                : "Orden cronológico limpiado para {$resultado['ruta']} ({$resultado['dia']}).",
            'resultado' => $resultado,
        ]);
    }

    /**
     * Lista las últimas jornadas con visitas registradas (fact_visitas + alva.visitas)
     * del mismo día de semana para la ruta seleccionada.
     */
    public function getCronologicoFechasVisitas(Request $request, AutoOrdenarRuteoCronologicoAction $action): JsonResponse
    {
        $request->validate([
            'ruta' => ['required', 'string'],
            'dia' => ['required', 'string'],
        ]);

        return response()->json($action->getFechasDisponibles(
            ruta: (string) $request->input('ruta'),
            dia: (string) $request->input('dia'),
            limite: (int) $request->input('limite', 10)
        ));
    }

    /**
     * Calcula el orden cronológico sugerido promediando la hora de check-in de las fechas seleccionadas
     * e insertando clientes no visitados por cercanía GPS.
     */
    public function autoOrdenarCronologicoVisitas(Request $request, AutoOrdenarRuteoCronologicoAction $action): JsonResponse
    {
        $request->validate([
            'ruta' => ['required', 'string'],
            'dia' => ['required', 'string'],
            'fechas' => ['required', 'array', 'min:1'],
            'fechas.*' => ['required', 'string'],
        ]);

        return response()->json($action->calcularOrden(
            ruta: (string) $request->input('ruta'),
            dia: (string) $request->input('dia'),
            fechas: (array) $request->input('fechas', [])
        ));
    }

    // ── Clientes y Fotografías ─────────────────────────────────────────────────

    public function buscarCliente(Request $request, SearchClientesSaneamientoAction $action): JsonResponse
    {
        $q = (string) $request->query('q', '');
        $resultados = $action->execute($q, 10);

        return response()->json(['resultados' => $resultados]);
    }

    public function fotosCliente(Request $request, GetFotosClienteAction $action): JsonResponse
    {
        $clienteId = (int) ($request->input('cliente_id') ?: $request->query('cliente_id', 0));
        $fotos = $action->execute($clienteId);

        return response()->json([
            'cliente_id' => $clienteId,
            'fotos' => $fotos,
        ]);
    }
}

