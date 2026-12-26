<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Api\Pizarra\GetPizarraResumenAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PizarraController extends Controller
{
    /**
     * Retorna la información resumida de la Pizarra Modelo Unilever para el vendedor en tiempo real.
     * GET/POST /api/pizarra y /api/pizarra/resumen
     */
    public function resumen(Request $request, GetPizarraResumenAction $action): JsonResponse
    {
        try {
            $result = $action->execute($request->user(), $request->all());
            return response()->json($result, 200);
        } catch (\Throwable $e) {
            Log::error('PizarraController error: ' . $e->getMessage(), [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'status' => 'error',
                'error' => 'Error al obtener datos de la Pizarra Unilever.',
            ], 500);
        }
    }
}
