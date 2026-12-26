<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Actions\Web\Supervisor\Preventas\GetCumplimientoDataAction;

/**
 * Servicio compartido neutral que expone la evaluación de cumplimiento de preventas
 * y KPIs diarios, desacoplando los módulos API del panel Web.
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
        return $this->cumplimientoDataAction->execute(
            fecha: $fecha,
            canales: $canales,
            rutas: $rutas,
            estrictoHorario: $estrictoHorario,
            semanasHistoria: $semanasHistoria,
            validarApp: $validarApp
        );
    }
}
