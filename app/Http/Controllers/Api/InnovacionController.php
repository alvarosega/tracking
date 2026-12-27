<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Api\Innovaciones\GetInnovacionesApiAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class InnovacionController extends Controller
{
    /**
     * Listado de innovaciones activas y vigentes (con imagen y/o modelo 3D .glb).
     * GET /api/innovaciones
     */
    public function index(Request $request, GetInnovacionesApiAction $action): JsonResponse
    {
        try {
            $mes = $request->query('mes');
            $result = $action->execute(is_string($mes) ? $mes : null);

            return response()->json($result, 200);
        } catch (\Throwable $e) {
            Log::error('InnovacionController@index error: ' . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'status' => 'error',
                'message' => 'Error al consultar innovaciones.',
                'data' => [],
            ], 500);
        }
    }
}
