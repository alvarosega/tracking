<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Api\Productos\GetProductosPreciosApiAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ProductoPrecioController extends Controller
{
    /**
     * Consulta los precios unificados (precio_lista y precio_marcaje) de productos activos.
     * GET/POST /api/productos/precios
     */
    public function index(Request $request, GetProductosPreciosApiAction $action): JsonResponse
    {
        $search = $request->input('q')
            ?? $request->input('search')
            ?? $request->input('producto');

        $categoria = $request->input('categoria');
        $soloConPrecio = filter_var($request->input('solo_con_precio', false), FILTER_VALIDATE_BOOLEAN);
        $limitRaw = $request->input('limit');
        $limit = ($limitRaw !== null && is_numeric($limitRaw) && (int) $limitRaw > 0) ? (int) $limitRaw : null;

        try {
            $result = $action->execute(
                search: is_string($search) ? $search : null,
                categoria: is_string($categoria) ? $categoria : null,
                soloConPrecio: $soloConPrecio,
                limit: $limit
            );

            return response()->json($result, 200);
        } catch (\Throwable $e) {
            Log::error('ProductoPrecioController error: ' . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'error' => 'Error al consultar precios de productos.',
            ], 500);
        }
    }
}
