<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Api\Visitas\GetAvanceClienteAction;
use App\Actions\Api\Visitas\GetAvanceRutaAction;
use App\Actions\Api\Visitas\GetSugeridoClienteAction;
use App\Actions\Api\Visitas\GetUltimasVisitasClienteAction;
use App\Actions\Api\Visitas\GetVisitasClientesAction;
use App\Actions\Api\Visitas\StoreVisitaAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Visitas\StoreVisitaRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class VisitaController extends Controller
{
    /**
     * Listado ligero de clientes de la ruta para el submódulo de Visitas en Android.
     * GET /api/visitas/clientes
     */
    public function clientes(Request $request, GetVisitasClientesAction $action): JsonResponse
    {
        $diaParam = $request->query('dia');

        $clientes = $action->execute(
            user: $request->user(),
            diaParam: is_string($diaParam) ? $diaParam : null
        );

        return response()->json($clientes, 200);
    }

    /**
     * Registra una visita en campo con sus evidencias fotográficas (1:N).
     * POST /api/visitas (y /api/visitas/store)
     */
    public function store(StoreVisitaRequest $request, StoreVisitaAction $action): JsonResponse
    {
        $validated = $request->validated();
        $evidenceFiles = $request->file('evidences', []);
        $evidencesInput = [];

        foreach ($validated['evidences'] as $index => $evMeta) {
            $evidencesInput[] = [
                'photo' => $evidenceFiles[$index]['photo'],
                'activity_type' => (string) $evMeta['activity_type'],
                'captured_at' => $evMeta['captured_at'] ?? null,
            ];
        }

        $result = $action->execute(
            user: $request->user(),
            data: $validated,
            evidencesInput: $evidencesInput
        );

        return response()->json([
            'message' => $result['message'],
            'id' => $result['id'],
            'uuid' => $result['uuid'],
            'evidences' => $result['evidences'],
        ], $result['status_code']);
    }

    /**
     * Compra sugerida y detalle de productos (con precios unificados) para un cliente.
     * GET/POST /api/visitas/clientes/{clienteId}/sugerido
     */
    public function sugeridoCliente(
        Request $request,
        int|string $clienteId,
        GetSugeridoClienteAction $action
    ): JsonResponse {
        $cid = (int) $clienteId;
        if ($cid <= 0) {
            return response()->json(['error' => 'ID de cliente inválido'], 400);
        }

        try {
            $result = $action->execute($request->user(), $cid, $request->all());
            return response()->json($result, 200);
        } catch (\Throwable $e) {
            Log::error("sugeridoCliente error para cliente {$cid}: " . $e->getMessage(), ['exception' => $e]);
            return response()->json(['error' => 'Error al calcular sugerido de compra.'], 500);
        }
    }

    /**
     * Objetivo al día y venta acumulada de un cliente específico.
     * GET/POST /api/visitas/clientes/{clienteId}/avance
     */
    public function avanceCliente(
        Request $request,
        int|string $clienteId,
        GetAvanceClienteAction $action
    ): JsonResponse {
        $cid = (int) $clienteId;
        if ($cid <= 0) {
            return response()->json(['error' => 'ID de cliente inválido'], 400);
        }

        try {
            $rutaReq = $request->input('ruta');
            $fechaCorte = $request->input('fecha_corte');
            $result = $action->execute(
                user: $request->user(),
                clienteId: $cid,
                rutaReq: is_string($rutaReq) ? $rutaReq : null,
                fechaCorteParam: is_string($fechaCorte) ? $fechaCorte : null
            );

            return response()->json($result, 200);
        } catch (\Throwable $e) {
            Log::error("avanceCliente error para cliente {$cid}: " . $e->getMessage(), ['exception' => $e]);
            return response()->json(['error' => 'Error al calcular avance del cliente.'], 500);
        }
    }

    /**
     * Resumen de avance a nivel de ruta (objetivo mensual, al día, acumulado y % avance).
     * GET/POST /api/visitas/ruta/avance
     */
    public function avanceRuta(
        Request $request,
        GetAvanceRutaAction $action
    ): JsonResponse {
        try {
            $rutaReq = $request->input('ruta');
            $fechaCorte = $request->input('fecha_corte');
            $result = $action->execute(
                user: $request->user(),
                rutaReq: is_string($rutaReq) ? $rutaReq : null,
                fechaCorteParam: is_string($fechaCorte) ? $fechaCorte : null
            );

            return response()->json($result, 200);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            Log::error('avanceRuta error: ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(['error' => 'Error al calcular avance de la ruta.'], 500);
        }
    }

    /**
     * Estado de las últimas visitas de un cliente (combinado App + ERP, por defecto 4).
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
            $result = $action->execute(clienteId: $cid, limit: $limit);
            return response()->json($result, 200);
        } catch (\Throwable $e) {
            Log::error("ultimasVisitasCliente error para cliente {$cid}: " . $e->getMessage(), ['exception' => $e]);
            return response()->json(['error' => 'Error al consultar últimas visitas del cliente.'], 500);
        }
    }
}
