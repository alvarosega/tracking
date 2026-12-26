<?php

declare(strict_types=1);

namespace App\Actions\Api\AvanceRuta;

use App\Models\User;
use App\Services\Shared\AvanceComercialService;
use Carbon\Carbon;

class GetAvanceRutaAction
{
    public function __construct(
        protected AvanceComercialService $avanceComercialService
    ) {}

    /**
     * Devuelve objetivo mensual, objetivo al día, venta acumulada y % avance de una ruta.
     *
     * @return array<string, mixed>
     */
    public function execute(?User $user, ?string $rutaReq = null, ?string $fechaCorteParam = null): array
    {
        $rutaUsuario = $user ? trim((string) ($user->ruta ?: $user->username)) : '';
        $rutaClean = strtoupper(trim((string) (!empty($rutaReq) ? $rutaReq : $rutaUsuario)));

        if ($rutaClean === '') {
            throw new \InvalidArgumentException('Ruta no definida para el usuario autenticado');
        }

        $fechaCorte = !empty($fechaCorteParam)
            ? $fechaCorteParam
            : Carbon::now('America/La_Paz')->toDateString();

        $rutaData = $this->avanceComercialService->getAvanceClientesRuta(
            ruta: $rutaClean,
            kpiClave: 'cob_core',
            fechaInicio: null,
            fechaCorte: $fechaCorte
        );

        $totales = $rutaData['totales'] ?? [];
        $objetivoMensual = round((float) ($totales['objetivo_mes'] ?? 0.0), 2);
        $objetivoAlDia = round((float) ($totales['objetivo_al_corte'] ?? 0.0), 2);
        $ventaAcumulada = round((float) ($totales['venta_acumulada'] ?? 0.0), 2);
        $pctAvance = $objetivoAlDia > 0.0
            ? round(($ventaAcumulada / $objetivoAlDia) * 100.0, 1)
            : 0.0;

        return [
            'status' => 'success',
            'ruta' => $rutaClean,
            'fecha_corte' => $fechaCorte,
            'objetivo_mensual' => $objetivoMensual,
            'objetivo_al_dia' => $objetivoAlDia,
            'venta_acumulada' => $ventaAcumulada,
            'pct_avance' => $pctAvance,
        ];
    }
}
