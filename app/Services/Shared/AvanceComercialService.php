<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Actions\Web\Supervisor\Avance\GetAvanceClienteDetalleFechasAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceClientesRutaAction;

/**
 * Servicio compartido neutral que expone cálculos comerciales de avance de ruta
 * y detalle de compras por cliente, desacoplando los módulos API del panel Web.
 */
class AvanceComercialService
{
    public function __construct(
        protected GetAvanceClientesRutaAction $avanceClientesRutaAction,
        protected GetAvanceClienteDetalleFechasAction $avanceClienteDetalleFechasAction
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getAvanceClientesRuta(
        string $ruta,
        string $kpiClave = 'cob_core',
        ?string $fechaInicio = null,
        ?string $fechaCorte = null,
        bool $omitirUnitarios3m = false,
        int $mesesHistorico = 3,
        int $frecuenciaMinima = 1,
        int $cantidadMinima = 1
    ): array {
        return $this->avanceClientesRutaAction->execute(
            ruta: $ruta,
            kpiClave: $kpiClave,
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte,
            omitirUnitarios3m: $omitirUnitarios3m,
            mesesHistorico: $mesesHistorico,
            frecuenciaMinima: $frecuenciaMinima,
            cantidadMinima: $cantidadMinima
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getAvanceClienteDetalleFechas(
        int $clienteId,
        string $ruta,
        ?string $fechaInicio = null,
        ?string $fechaCorte = null,
        string $kpiClave = 'cob_core',
        bool $omitirUnitarios3m = false,
        int $mesesHistorico = 3,
        int $frecuenciaMinima = 1,
        int $cantidadMinima = 1,
        ?float $cuotaObjetivo = null,
        ?string $diaVisita = null
    ): array {
        return $this->avanceClienteDetalleFechasAction->execute(
            clienteId: $clienteId,
            ruta: $ruta,
            fechaInicio: $fechaInicio,
            fechaCorte: $fechaCorte,
            kpiClave: $kpiClave,
            omitirUnitarios3m: $omitirUnitarios3m,
            mesesHistorico: $mesesHistorico,
            frecuenciaMinima: $frecuenciaMinima,
            cantidadMinima: $cantidadMinima,
            cuotaObjetivo: $cuotaObjetivo,
            diaVisita: $diaVisita
        );
    }
}
