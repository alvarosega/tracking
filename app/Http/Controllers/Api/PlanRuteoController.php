<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Api\Ruteo\GetPlanRuteoAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanRuteoController extends Controller
{
    /**
     * Descarga ligera de pines (cliente_id, latitud, longitud) desde pan_ruteo para el mapa en Android.
     * GET /api/plan-ruteo          -> Solo clientes del día de visita actual
     * GET /api/plan-ruteo?todos=1  -> Todos los clientes activos de la ruta
     */
    public function index(Request $request, GetPlanRuteoAction $action): JsonResponse
    {
        $user = $request->user();
        $todos = $request->boolean('todos') || $request->boolean('all');

        $planRuteo = $action->execute($user, $todos);

        return response()->json($planRuteo, 200);
    }
}
