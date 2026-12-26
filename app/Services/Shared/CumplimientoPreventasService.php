<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Actions\Web\Supervisor\Preventas\GetCumplimientoDataAction;
use Illuminate\Support\Facades\Cache;

/**
 * Servicio compartido neutral que expone la evaluación de cumplimiento de preventas
 * y KPIs diarios con caché corto en servidor (invalidado en cada Ingesta).
 */
class CumplimientoPreventasService
{
    public function __construct(
        protected GetCumplimientoDataAction $cumplimientoDataAction
    ) {}

    /**
     * @param array<int, string> $canales
     * @param array<int, string> $rutas
     * @return array<string, mixed>
     */
    public function getCumplimiento(
        string $fecha,
        array $canales = [],
        array $rutas = [],
        bool $estrictoHorario = false,
        int $semanasHistoria = 13,
        bool $validarApp = true
    ): array {
        $version = AvanceComercialService::getErpCacheVersion();
        $cacheKey = 'api_cumplimiento_diario:v' . $version . ':' . md5(json_encode([
            $fecha,
            $canales,
            $rutas,
            $estrictoHorario,
            $semanasHistoria,
            $validarApp,
        ]));

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use (
            $fecha,
            $canales,
            $rutas,
            $estrictoHorario,
            $semanasHistoria,
            $validarApp
        ): array {
            return $this->cumplimientoDataAction->execute(
                fecha: $fecha,
                canales: $canales,
                rutas: $rutas,
                estrictoHorario: $estrictoHorario,
                semanasHistoria: $semanasHistoria,
                validarApp: $validarApp
            );
        });
    }
}
