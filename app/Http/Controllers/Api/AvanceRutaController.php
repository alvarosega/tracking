<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Api\AvanceRuta\GetAvanceClienteAction;
use App\Actions\Api\AvanceRuta\GetAvanceRutaAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AvanceRutaController extends Controller
{
    /**
     * Resumen de avance mensual a nivel de ruta (objetivo mensual, objetivo al día, acumulado y % avance).
     * GET/POST /api/avance/mensual (y alias /api/ruta/avance, /api/visitas/ruta/avance)
     */
    public function index(Request $request, GetAvanceRutaAction $action): JsonResponse
    {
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
            Log::error('AvanceRutaController@index error: ' . $e->getMessage(), ['exception' => $e]);

            return response()->json(['error' => 'Error al calcular avance de la ruta.'], 500);
        }
    }

    /**
     * Objetivo al día y venta acumulada mensual de un cliente específico.
     * GET/POST /api/avance/mensual/clientes/{clienteId} (y alias /api/visitas/clientes/{clienteId}/avance)
     */
    public function cliente(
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
            Log::error("AvanceRutaController@cliente error para cliente {$cid}: " . $e->getMessage(), ['exception' => $e]);

            return response()->json(['error' => 'Error al calcular avance del cliente.'], 500);
        }
    }
}
