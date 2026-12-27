<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Api\Ediciones\GetClientesEdicionAction;
use App\Actions\Api\Ediciones\GetDetalleClienteEdicionAction;
use App\Actions\Api\Ediciones\GetHistorialEdicionesAction;
use App\Actions\Api\Ediciones\StoreEdicionAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Ediciones\StoreEdicionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class EdicionController extends Controller
{
    /**
     * Nivel 1 (pantalla principal): contadores livianos para el badge de alertas de edición.
     * GET /api/ediciones/resumen
     */
    public function resumen(Request $request, GetClientesEdicionAction $action): JsonResponse
    {
        return response()->json($action->resumen($request->user()), 200);
    }

    /**
     * Nivel 2 (mapa/lista): clientes con datos incorrectos o ya editados (excluye sanos por defecto).
     * GET /api/ediciones/clientes
     */
    public function clientes(Request $request, GetClientesEdicionAction $action): JsonResponse
    {
        $diaParam = $request->query('dia');
        $incluirTodos = $request->boolean('todos') || $request->boolean('all');

        $clientes = $action->execute(
            user: $request->user(),
            diaParam: is_string($diaParam) ? $diaParam : null,
            incluirTodos: $incluirTodos
        );

        return response()->json($clientes, 200);
    }

    /**
     * Retorna el detalle desglosado de un cliente para la pantalla de Edición en Android.
     * GET /api/ediciones/cliente/{clienteId}
     */
    public function showCliente(
        int|string $clienteId,
        GetDetalleClienteEdicionAction $action
    ): JsonResponse {
        $id = is_numeric($clienteId) ? (int) $clienteId : 0;
        if ($id <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Identificador de cliente inválido.',
            ], 400);
        }

        $cliente = $action->execute($id);
        if (!$cliente) {
            return response()->json([
                'success' => false,
                'message' => "Cliente #{$id} no encontrado en el padrón.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $cliente,
        ], 200);
    }

    /**
     * Consulta el historial de ediciones registradas por el vendedor autenticado.
     * GET /api/ediciones/historial (y alias /api/ediciones)
     */
    public function historial(Request $request, GetHistorialEdicionesAction $action): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Usuario no autenticado.',
                'data' => [],
            ], 401);
        }

        try {
            $fechaDesde = $request->input('fecha_desde', $request->input('desde', $request->input('start_date')));
            $fechaHasta = $request->input('fecha_hasta', $request->input('hasta', $request->input('end_date')));
            $dias = $request->input('dias', $request->input('days'));
            $estado = $request->input('estado_revision', $request->input('estado', $request->input('status')));
            $search = $request->input('search', $request->input('q'));

            $result = $action->execute(
                user: $user,
                fechaDesdeParam: is_string($fechaDesde) && $fechaDesde !== 'null' && $fechaDesde !== '' ? $fechaDesde : null,
                fechaHastaParam: is_string($fechaHasta) && $fechaHasta !== 'null' && $fechaHasta !== '' ? $fechaHasta : null,
                diasParam: is_numeric($dias) ? (int) $dias : null,
                estadoParam: is_string($estado) && $estado !== 'null' && $estado !== '' ? $estado : null,
                searchParam: is_string($search) && $search !== 'null' && $search !== '' ? $search : null
            );

            return response()->json([
                'success' => true,
                'total' => $result['total'],
                'filtros' => $result['filtros'],
                'data' => $result['data'],
            ], 200);
        } catch (\Throwable $e) {
            Log::error('Error consultando historial de ediciones en API: ' . $e->getMessage(), [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al consultar historial de ediciones.',
                'data' => [],
            ], 500);
        }
    }

    /**
     * Registra una edición de cliente en campo (con protección anti-duplicados).
     * POST /api/ediciones y /api/ediciones/store
     */
    public function store(
        StoreEdicionRequest $request,
        StoreEdicionAction $action
    ): JsonResponse {
        $user = $request->user();
        $result = $action->execute(
            user: $user,
            validated: $request->validated(),
            photo: $request->file('photo')
        );

        $isIdempotent = !empty($result['idempotent']);

        Log::info("Edición API: {$result['tipo_registro']} #{$result['id']} procesada con éxito", [
            'user_id' => $user?->id,
            'cliente_id' => $request->input('cliente_id'),
            'route' => $request->input('route'),
            'idempotent' => $isIdempotent,
        ]);

        return response()->json([
            'message' => $isIdempotent
                ? 'Edición de cliente previamente registrada.'
                : 'Edición de cliente procesada correctamente.',
            'id' => $result['id'],
            'tipo_registro' => $result['tipo_registro'],
            'zona' => $result['zona'],
            'photo_url' => $result['photo_url'],
        ], $isIdempotent ? 200 : 201);
    }
}
