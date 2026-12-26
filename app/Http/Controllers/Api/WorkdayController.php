<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WorkdayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkdayController extends Controller
{
    public function __construct(
        protected WorkdayService $workdayService
    ) {}

    /**
     * Consulta el estado operativo automático del vendedor según el horario configurado para su ruta.
     * GET /api/workday/status
     */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $payload = $this->workdayService->getScheduleStatus($user);

        return response()->json($payload, 200);
    }
}
