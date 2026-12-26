<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Actions\Web\Supervisor\Avance\GetAvanceClienteDetalleFechasAction;
use App\Actions\Web\Supervisor\Avance\GetAvanceClientesRutaAction;
use Illuminate\Support\Facades\Cache;

/**
 * Servicio compartido neutral que expone cálculos comerciales de avance de ruta
 * y detalle de compras por cliente con caché corto en servidor (invalidado en cada Ingesta).
 */
class AvanceComercialService
{
    public const ERP_CACHE_VERSION_KEY = 'supervisor_erp_cache_version';

    public function __construct(
        protected GetAvanceClientesRutaAction $avanceClientesRutaAction,
        protected GetAvanceClienteDetalleFechasAction $avanceClienteDetalleFechasAction
    ) {}

    public static function getErpCacheVersion(): int
    {
        return (int) Cache::get(self::ERP_CACHE_VERSION_KEY, 1);
    }

    public static function bumpErpCacheVersion(): void
    {
        $next = self::getErpCacheVersion() + 1;
        Cache::forever(self::ERP_CACHE_VERSION_KEY, $next);
    }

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
        $version = self::getErpCacheVersion();
        $cacheKey = 'api_avance_ruta:v' . $version . ':' . md5(json_encode([
            strtoupper(trim($ruta)),
            $kpiClave,
            $fechaInicio,
            $fechaCorte,
            $omitirUnitarios3m,
            $mesesHistorico,
            $frecuenciaMinima,
            $cantidadMinima,
        ]));

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use (
            $ruta,
            $kpiClave,
            $fechaInicio,
            $fechaCorte,
            $omitirUnitarios3m,
            $mesesHistorico,
            $frecuenciaMinima,
            $cantidadMinima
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
        });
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
        $version = self::getErpCacheVersion();
        $cacheKey = 'api_avance_cliente_det:v' . $version . ':' . md5(json_encode([
            $clienteId,
            strtoupper(trim($ruta)),
            $fechaInicio,
            $fechaCorte,
            $kpiClave,
            $omitirUnitarios3m,
            $mesesHistorico,
            $frecuenciaMinima,
            $cantidadMinima,
            $cuotaObjetivo,
            $diaVisita,
        ]));

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use (
            $clienteId,
            $ruta,
            $fechaInicio,
            $fechaCorte,
            $kpiClave,
            $omitirUnitarios3m,
            $mesesHistorico,
            $frecuenciaMinima,
            $cantidadMinima,
            $cuotaObjetivo,
            $diaVisita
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
        });
    }
}
