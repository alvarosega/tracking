<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Api\Sugerido\GetSugeridoClienteAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SugeridoController extends Controller
{
    /**
     * Compra sugerida y detalle de productos (con precios unificados) para un cliente específico.
     * GET/POST /api/sugerido/clientes/{clienteId}
     */
    public function cliente(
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
            Log::error("SugeridoController error para cliente {$cid}: " . $e->getMessage(), ['exception' => $e]);

            return response()->json(['error' => 'Error al calcular sugerido de compra.'], 500);
        }
    }
}
